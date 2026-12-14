<?php

declare(strict_types=1);

namespace Compressor\Statamic\Tests;

use Compressor\Laravel\Facades\Compressor;
use Compressor\Statamic\Jobs\CompressAsset;
use Compressor\Statamic\Library;
use Compressor\Statamic\Presenter;
use Compressor\Statamic\Settings;
use Compressor\Statamic\Stats;
use Compressor\Statamic\Tests\Fixtures\AccountFake;
use Compressor\Statamic\Widgets\Compressor as CompressorWidget;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Statamic\Facades\Addon;
use Statamic\Facades\Role;
use Statamic\Facades\User;
use Statamic\Facades\Utility;

class ControlPanelTest extends TestCase
{
    protected function tearDown(): void
    {
        File::delete(resource_path('addons/compressor-statamic.yaml'));

        parent::tearDown();
    }

    public function test_the_addon_has_a_settings_page_that_starts_from_the_configuration_file(): void
    {
        config([
            'statamic.compressor.on_upload' => false,
            'statamic.compressor.containers.only' => ['main'],
            'statamic.compressor.min_size' => 20_000,
            'statamic.compressor.max_size' => 64_000_000,
            'statamic.compressor.options' => ['image' => ['compression' => 'ultra']],
        ]);

        $addon = Addon::get(Settings::ADDON);

        $this->assertTrue($addon->hasSettingsBlueprint());
        $this->assertNotNull($addon->settingsUrl());

        $defaults = $addon->settingsBlueprint()->fields()->all()->map->defaultValue();

        $this->assertFalse($defaults['on_upload']);
        $this->assertSame(['main'], $defaults['containers_only']);
        $this->assertSame(20, $defaults['min_size']);
        $this->assertSame(64, $defaults['max_size']);
        $this->assertSame('ultra', $defaults['image_compression']);
        $this->assertNull($defaults['video_compression']);
    }

    public function test_what_is_saved_on_the_settings_page_wins_over_the_configuration_file(): void
    {
        config([
            'statamic.compressor.on_upload' => true,
            'statamic.compressor.containers.only' => ['main'],
            'statamic.compressor.max_size' => 64_000_000,
            'statamic.compressor.options' => [
                'image' => ['compression' => 'ultra', 'resize' => ['width' => 2000]],
                'video' => ['compression' => 'medium'],
            ],
        ]);

        $settings = app(Settings::class);

        $this->assertSame(['main'], $settings->onlyContainers());
        $this->assertSame(64_000_000, $settings->maxSize());

        $this->saveSettings([
            'on_upload' => false,
            'containers_only' => [],
            'containers_except' => ['documents'],
            'skip_extensions' => ['.GIF'],
            'skip_mime_types' => ['Video/*'],
            'min_size' => 5,
            'max_size' => null,
            'image_compression' => 'high',
            'video_compression' => null,
            'audio_compression' => 'medium',
            'document_compression' => null,
        ]);

        $this->assertFalse($settings->onUpload());
        $this->assertSame([], $settings->onlyContainers());
        $this->assertSame(['documents'], $settings->exceptContainers());
        $this->assertSame(['gif'], $settings->skippedExtensions());
        $this->assertSame(['video/*'], $settings->skippedMimeTypes());
        $this->assertSame(5000, $settings->minSize());
        $this->assertNull($settings->maxSize());
        $this->assertSame([
            'image' => ['resize' => ['width' => 2000], 'compression' => 'high'],
            'audio' => ['compression' => 'medium'],
        ], $settings->options());
    }

    public function test_a_switch_added_after_the_page_was_saved_keeps_its_default(): void
    {
        $this->assertTrue(app(Settings::class)->keepsOriginals());

        Addon::get(Settings::ADDON)->settings()->set(['on_upload' => false])->save();

        $this->assertFalse(app(Settings::class)->onUpload());
        $this->assertTrue(app(Settings::class)->keepsOriginals());
        $this->assertFalse(app(Settings::class)->compressesGlide());

        Addon::get(Settings::ADDON)->settings()->set(['keep_originals' => false, 'glide' => true])->save();

        $this->assertFalse(app(Settings::class)->keepsOriginals());
        $this->assertTrue(app(Settings::class)->compressesGlide());
    }

    public function test_saved_settings_decide_what_is_compressed_on_upload(): void
    {
        Queue::fake();

        $this->saveSettings(['on_upload' => true, 'containers_except' => ['documents'], 'skip_extensions' => ['gif']]);

        $this->upload('a.jpg');
        $this->upload('b.gif');
        $this->upload('c.pdf', container: 'documents');

        $this->assertSame(['a.jpg'], Queue::pushed(CompressAsset::class)->map->path->all());
    }

    public function test_the_totals_follow_the_compressed_assets(): void
    {
        $stats = app(Stats::class);

        $this->assertSame(['assets' => 0, 'before' => 0, 'saved' => 0], $stats->totals());

        Compressor::fake([['contents' => 'small'], ['contents' => 'tiny']]);

        $this->upload('a.jpg', str_repeat('a', 1000));
        $this->upload('b.jpg', str_repeat('b', 1000));

        $totals = $stats->totals();

        $this->assertSame(['assets' => 2, 'before' => 2000, 'saved' => 1991], $totals);

        // Counted again from the assets when the cache was cleared.
        Cache::flush();

        $this->assertSame($totals, $stats->totals());
    }

    public function test_the_figures_show_the_savings_and_the_quota(): void
    {
        AccountFake::install(['limit' => 200_000_000, 'used' => 50_000_000, 'remaining' => 150_000_000, 'period' => 'once', 'resets_at' => null]);

        $figures = app(Presenter::class)->figures();

        $this->assertSame(['0 B', '25%', '150 MB'], array_column($figures, 'value'));
        $this->assertSame('50 MB of 200 MB', $figures[1]['description']);
        $this->assertSame('One-time quota', $figures[2]['description']);
    }

    public function test_the_figures_say_when_the_key_is_missing_or_the_api_is_down(): void
    {
        AccountFake::install(new \RuntimeException('down'));

        $this->assertSame('Unavailable', app(Presenter::class)->figures()[1]['value']);

        config(['compressor.key' => null]);

        $this->assertSame('API key not set', app(Presenter::class)->figures()[1]['value']);
    }

    public function test_sizes_are_written_in_decimal_units(): void
    {
        $this->assertSame('0 B', Presenter::size(0));
        $this->assertSame('999 B', Presenter::size(999));
        $this->assertSame('1.5 KB', Presenter::size(1500));
        $this->assertSame('200 MB', Presenter::size(200_000_000));
        $this->assertSame('15 GB', Presenter::size(15_000_000_000));
    }

    public function test_the_dashboard_widget_renders(): void
    {
        AccountFake::install(null);

        $widget = new CompressorWidget;
        $widget->setConfig(['type' => 'compressor']);

        $html = (string) $widget->html();

        $this->assertStringContainsString('<ui-widget title="Compressor"', $html);
        $this->assertStringContainsString('Billed by usage', $html);
    }

    public function test_the_overview_counts_the_assets_of_every_container(): void
    {
        Compressor::fake([['contents' => 'small']]);
        $this->upload('done.jpg');

        config(['statamic.compressor.on_upload' => false, 'statamic.compressor.skip.extensions' => ['gif']]);
        $this->upload('new.jpg');
        $this->upload('skipped.gif');
        $this->upload('report.pdf', container: 'documents');

        $overview = collect(app(Library::class)->overview())->keyBy('handle');

        $this->assertSame(
            ['assets' => 3, 'compressed' => 1, 'queued' => 0, 'waiting' => 1, 'skipped' => 1],
            collect($overview['main'])->only(['assets', 'compressed', 'queued', 'waiting', 'skipped'])->all(),
        );
        $this->assertSame(1, $overview['documents']['waiting']);
    }

    public function test_the_utility_page_shows_the_overview_and_queues_what_is_not_compressed(): void
    {
        AccountFake::install(['limit' => 1000, 'used' => 0, 'remaining' => 1000, 'period' => 'month', 'resets_at' => null]);

        config(['statamic.compressor.on_upload' => false]);
        $this->upload('a.jpg');
        $this->upload('report.pdf', container: 'documents');

        $this->assertNotNull(Utility::find('compressor'));

        $this->actingAs($this->superUser())
            ->get(cp_route('utilities.compressor'))
            ->assertOk()
            ->assertSee('Asset containers');

        Queue::fake();

        $this->actingAs($this->superUser())
            ->from(cp_route('utilities.compressor'))
            ->post(cp_route('utilities.compressor.compress'), ['container' => 'main'])
            ->assertRedirect(cp_route('utilities.compressor'))
            ->assertSessionHas('success', '1 asset queued for compression.');

        $this->assertSame(['a.jpg'], Queue::pushed(CompressAsset::class)->map->path->all());

        // What is in the queue is not queued again.
        $this->actingAs($this->superUser())
            ->from(cp_route('utilities.compressor'))
            ->post(cp_route('utilities.compressor.compress'))
            ->assertSessionHas('success', '1 asset queued for compression.');

        $this->assertSame(['a.jpg', 'report.pdf'], Queue::pushed(CompressAsset::class)->map->path->all());
        $this->assertSame(1, collect(app(Library::class)->overview())->keyBy('handle')['main']['queued']);
    }

    public function test_the_utility_page_needs_its_permission(): void
    {
        Role::make('editor')->permissions(['access cp'])->save();

        $editor = User::make()->id('editor')->email('editor@example.com')->assignRole('editor');
        $editor->save();

        config(['statamic.compressor.on_upload' => false]);
        $this->upload('a.jpg');

        Queue::fake();

        $this->actingAs($editor)->post(cp_route('utilities.compressor.compress'));

        Queue::assertNothingPushed();
    }

    public function test_a_finished_job_takes_the_asset_out_of_the_queue(): void
    {
        config(['statamic.compressor.on_upload' => false]);
        $asset = $this->upload('a.jpg');

        Compressor::fake([['contents' => 'small']]);

        app(Library::class)->queue();

        $row = collect(app(Library::class)->overview())->keyBy('handle')['main'];

        $this->assertSame(0, $row['queued']);
        $this->assertSame(1, $row['compressed']);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function saveSettings(array $values): void
    {
        Addon::get(Settings::ADDON)->settings()->set($values)->save();
    }
}
