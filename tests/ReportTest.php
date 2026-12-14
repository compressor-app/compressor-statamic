<?php

declare(strict_types=1);

namespace Compressor\Statamic\Tests;

use Compressor\Laravel\Facades\Compressor;
use Compressor\Statamic\AssetCompressor;
use Compressor\Statamic\Presenter;
use Compressor\Statamic\Report;
use Compressor\Statamic\Tests\Fixtures\AccountFake;
use Illuminate\Support\Facades\Storage;
use Statamic\Facades\Role;
use Statamic\Facades\User;

class ReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Compressor::fake([['contents' => str_repeat('s', 400)], ['contents' => str_repeat('s', 100)], ['contents' => str_repeat('s', 750)]]);

        $this->upload('a.jpg', str_repeat('a', 1000));
        $this->upload('b.jpg', str_repeat('b', 1000));
        $this->upload('report.pdf', str_repeat('c', 1000), 'documents');

        config(['statamic.compressor.on_upload' => false]);
        $this->upload('later.jpg');
    }

    public function test_the_report_counts_the_savings_of_every_container(): void
    {
        $report = app(Report::class);

        $this->assertSame(['assets' => 3, 'before' => 3000, 'after' => 1250, 'saved' => 1750, 'percent' => 58], $report->totals());

        $main = collect($report->containers())->keyBy('handle')['main'];

        $this->assertSame([3, 2, 1, 67], [$main['assets'], $main['compressed'], $main['waiting'], $main['progress']]);
        $this->assertSame([2000, 500, 1500, 75], [$main['before'], $main['after'], $main['saved'], $main['percent']]);
    }

    public function test_the_report_counts_the_savings_of_every_kind_of_file(): void
    {
        $kinds = app(Report::class)->kinds();

        $this->assertSame(['Images', 'Documents'], array_column($kinds, 'label'));
        $this->assertSame([2, 1], array_column($kinds, 'assets'));
        $this->assertSame([75, 25], array_column($kinds, 'percent'));
    }

    public function test_the_report_lists_the_latest_compressions_and_the_largest_savings(): void
    {
        $report = app(Report::class);

        $this->assertEqualsCanonicalizing(['a.jpg', 'b.jpg', 'report.pdf'], array_column($report->recent(), 'name'));
        $this->assertSame(['b.jpg', 'a.jpg', 'report.pdf'], array_column($report->largest(), 'name'));
        $this->assertSame(['b.jpg'], array_column($report->largest(1), 'name'));
    }

    public function test_a_reverted_asset_leaves_the_report(): void
    {
        app(AssetCompressor::class)->revert($this->asset('b.jpg'));

        $report = app(Report::class);

        $this->assertSame(850, $report->totals()['saved']);
        $this->assertEqualsCanonicalizing(['a.jpg', 'report.pdf'], array_column($report->recent(), 'name'));
    }

    public function test_the_figures_show_how_much_smaller_and_how_many_assets_are_compressed(): void
    {
        AccountFake::install(['limit' => 200_000_000, 'used' => 50_000_000, 'remaining' => 150_000_000, 'period' => 'month', 'resets_at' => null]);

        $figures = app(Presenter::class)->figures(['compressed' => 3, 'eligible' => 4]);

        $this->assertSame(['1.8 KB', '75%', '25%', '150 MB'], array_column($figures, 'value'));
        $this->assertSame('58% smaller, in 3 compressed assets', $figures[0]['description']);
        $this->assertSame('3 of 4 assets', $figures[1]['description']);
        $this->assertSame([null, 75, 25, null], array_column($figures, 'progress'));
    }

    public function test_the_utility_page_shows_the_report(): void
    {
        AccountFake::install(null);

        $this->actingAs($this->superUser())
            ->get(cp_route('utilities.compressor'))
            ->assertOk()
            ->assertSee('By file type')
            ->assertSee('Latest compressions')
            ->assertSee('3 originals kept, 3 KB')
            ->assertSee('Export CSV')
            ->assertSee('Compress 1 asset');
    }

    public function test_the_report_can_be_printed(): void
    {
        $this->actingAs($this->superUser())
            ->get(cp_route('utilities.compressor.report'))
            ->assertOk()
            ->assertSee('Compression report')
            ->assertSee('Largest savings')
            ->assertSee('58%')
            ->assertSee('report.pdf');
    }

    public function test_the_report_can_be_exported_as_csv(): void
    {
        $response = $this->actingAs($this->superUser())->get(cp_route('utilities.compressor.csv'))->assertOk();

        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('compressor-savings-', (string) $response->headers->get('Content-Disposition'));

        $rows = array_map(fn (string $line): array => str_getcsv($line, ',', '"', ''), explode("\n", trim($response->streamedContent())));

        $this->assertSame(['container', 'path', 'type', 'original_bytes', 'compressed_bytes', 'saved_bytes', 'saved_percent', 'compressed_at', 'job'], $rows[0]);
        $this->assertCount(4, $rows);
        $this->assertContains(['main', 'b.jpg', 'image', '1000', '100', '900', '90'], array_map(fn (array $row): array => array_slice($row, 0, 7), $rows));
        $this->assertContains(['documents', 'report.pdf', 'document', '1000', '750', '250', '25'], array_map(fn (array $row): array => array_slice($row, 0, 7), $rows));
    }

    public function test_the_originals_can_be_deleted_after_a_confirmation(): void
    {
        $this->actingAs($this->superUser())
            ->get(cp_route('utilities.compressor').'?discard=1')
            ->assertOk()
            ->assertSee('Yes, delete 3 originals');

        $this->actingAs($this->superUser())
            ->post(cp_route('utilities.compressor.originals.discard'))
            ->assertRedirect(cp_route('utilities.compressor'))
            ->assertSessionHas('success', '3 originals deleted.');

        $this->assertSame([], Storage::disk('originals')->allFiles());
        $this->assertFalse(app(AssetCompressor::class)->canRevert($this->asset('a.jpg')));
        $this->assertTrue(app(AssetCompressor::class)->isCompressed($this->asset('a.jpg')));
    }

    public function test_the_report_and_the_originals_need_the_permission_of_the_utility(): void
    {
        Role::make('editor')->permissions(['access cp'])->save();

        $editor = User::make()->id('editor')->email('editor@example.com')->assignRole('editor');
        $editor->save();

        $this->actingAs($editor)->get(cp_route('utilities.compressor.csv'))->assertRedirect();
        $this->actingAs($editor)->get(cp_route('utilities.compressor.report'))->assertRedirect();
        $this->actingAs($editor)->post(cp_route('utilities.compressor.originals.discard'));

        $this->assertCount(3, Storage::disk('originals')->allFiles());
    }
}
