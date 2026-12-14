<?php

declare(strict_types=1);

namespace Compressor\Statamic\Tests;

use Compressor\Laravel\Facades\Compressor;
use Compressor\Statamic\Actions\Compress;
use Compressor\Statamic\Actions\Revert;
use Compressor\Statamic\AssetCompressor;
use Compressor\Statamic\Events\AssetReverted;
use Compressor\Statamic\Jobs\CompressAsset;
use Compressor\Statamic\Stats;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Statamic\Assets\ReplacementFile;
use Statamic\Facades\User;

class OriginalsTest extends TestCase
{
    private const ORIGINAL = 'compressor/originals/main/me.jpg';

    public function test_the_original_is_kept_when_an_asset_is_compressed(): void
    {
        Compressor::fake([['contents' => 'small']]);

        $this->upload('me.jpg', str_repeat('a', 1000));

        $this->assertSame('small', Storage::disk('assets')->get('me.jpg'));
        $this->assertSame(str_repeat('a', 1000), Storage::disk('originals')->get(self::ORIGINAL));

        $marker = app(AssetCompressor::class)->marker($this->asset('me.jpg'));

        $this->assertSame([1000, 5, 995, true], [$marker['original_size'], $marker['size'], $marker['saved'], $marker['original']]);
        $this->assertTrue(app(AssetCompressor::class)->canRevert($this->asset('me.jpg')));
    }

    public function test_an_asset_is_reverted_to_its_original(): void
    {
        Event::fake([AssetReverted::class]);
        Compressor::fake([['contents' => 'small']]);

        $this->upload('me.jpg', str_repeat('a', 1000));

        $this->assertTrue(app(AssetCompressor::class)->revert($this->asset('me.jpg')));

        $asset = $this->asset('me.jpg');

        $this->assertSame(str_repeat('a', 1000), Storage::disk('assets')->get('me.jpg'));
        $this->assertSame(1000, $asset->size());
        $this->assertNull(app(AssetCompressor::class)->marker($asset));
        $this->assertFalse(app(AssetCompressor::class)->isCompressed($asset));
        $this->assertFalse(Storage::disk('originals')->exists(self::ORIGINAL));
        $this->assertSame(['assets' => 0, 'before' => 0, 'saved' => 0], app(Stats::class)->totals());

        Event::assertDispatched(fn (AssetReverted $event): bool => $event->asset->path() === 'me.jpg');

        // Nothing to go back to any more.
        $this->assertFalse(app(AssetCompressor::class)->revert($asset));
    }

    public function test_compressing_again_starts_from_the_original(): void
    {
        $fake = Compressor::fake([['contents' => 'small'], ['contents' => 'tiny']]);

        $this->upload('me.jpg', str_repeat('a', 1000));

        app(AssetCompressor::class)->compress($this->asset('me.jpg'));

        // Both times the original was sent, not the result of the first compression.
        $fake->assertUploaded(fn (string $name, array $options, string $contents): bool => $contents === str_repeat('a', 1000), 2);

        $this->assertSame('tiny', Storage::disk('assets')->get('me.jpg'));
        $this->assertSame(str_repeat('a', 1000), Storage::disk('originals')->get(self::ORIGINAL));
        $this->assertSame(['assets' => 1, 'before' => 1000, 'saved' => 996], app(Stats::class)->totals());
    }

    public function test_originals_are_not_kept_when_that_is_turned_off(): void
    {
        config(['statamic.compressor.keep_originals' => false]);

        $fake = Compressor::fake([['contents' => 'small'], ['contents' => 'tiny']]);

        $this->upload('me.jpg', str_repeat('a', 1000));

        $this->assertSame([], Storage::disk('originals')->allFiles());
        $this->assertFalse(app(AssetCompressor::class)->canRevert($this->asset('me.jpg')));
        $this->assertFalse(app(AssetCompressor::class)->revert($this->asset('me.jpg')));

        // Compressed again, the saving still counts from the size the file had at first.
        app(AssetCompressor::class)->compress($this->asset('me.jpg'));

        $fake->assertUploaded(fn (string $name, array $options, string $contents): bool => $contents === 'small', 1);

        $this->assertSame(['assets' => 1, 'before' => 1000, 'saved' => 996], app(Stats::class)->totals());
    }

    public function test_no_original_is_kept_of_a_file_that_did_not_get_smaller(): void
    {
        Compressor::fake([['contents' => str_repeat('x', 500)]]);

        $this->upload('me.jpg', 'tiny');

        $this->assertSame([], Storage::disk('originals')->allFiles());
        $this->assertFalse(app(AssetCompressor::class)->canRevert($this->asset('me.jpg')));
    }

    public function test_a_reuploaded_file_replaces_the_kept_original(): void
    {
        Compressor::fake([['contents' => 'small'], ['contents' => 'tiny']]);

        $asset = $this->upload('me.jpg', str_repeat('a', 1000));

        Storage::disk('local')->put('statamic/file-uploads/new.jpg', 'a new and much larger file');
        $asset->reupload(new ReplacementFile('statamic/file-uploads/new.jpg'));

        $this->assertSame('tiny', Storage::disk('assets')->get('me.jpg'));
        $this->assertSame('a new and much larger file', Storage::disk('originals')->get(self::ORIGINAL));
        $this->assertSame(['assets' => 1, 'before' => 26, 'saved' => 22], app(Stats::class)->totals());
    }

    public function test_a_file_replaced_outside_statamic_is_not_overwritten_by_a_revert(): void
    {
        Compressor::fake([['contents' => 'small']]);

        $this->upload('me.jpg', str_repeat('a', 1000));

        Storage::disk('assets')->put('me.jpg', 'put there by something else');

        $this->assertFalse(app(AssetCompressor::class)->revert($this->asset('me.jpg')));
        $this->assertSame('put there by something else', Storage::disk('assets')->get('me.jpg'));
    }

    public function test_the_original_follows_an_asset_that_is_moved(): void
    {
        Compressor::fake([['contents' => 'small']]);

        $this->upload('me.jpg', str_repeat('a', 1000));

        $this->asset('me.jpg')->move('people');

        $this->assertFalse(Storage::disk('originals')->exists(self::ORIGINAL));
        $this->assertTrue(Storage::disk('originals')->exists('compressor/originals/main/people/me.jpg'));

        $this->assertTrue(app(AssetCompressor::class)->revert($this->asset('people/me.jpg')));
        $this->assertSame(str_repeat('a', 1000), Storage::disk('assets')->get('people/me.jpg'));
    }

    public function test_a_deleted_asset_takes_its_original_and_its_savings_with_it(): void
    {
        Compressor::fake([['contents' => 'small']]);

        $this->upload('me.jpg', str_repeat('a', 1000))->delete();

        $this->assertSame([], Storage::disk('originals')->allFiles());
        $this->assertSame(['assets' => 0, 'before' => 0, 'saved' => 0], app(Stats::class)->totals());
    }

    public function test_the_revert_action_is_offered_for_assets_with_an_original(): void
    {
        Compressor::fake([['contents' => 'small']]);

        $compressed = $this->upload('me.jpg', str_repeat('a', 1000));

        config(['statamic.compressor.on_upload' => false]);
        $plain = $this->upload('plain.jpg');

        $this->assertContains(Revert::class, app('statamic.actions')->all());
        $this->assertTrue((new Revert)->visibleTo($this->asset('me.jpg')));
        $this->assertFalse((new Revert)->visibleTo($plain));
        $this->assertTrue((new Revert)->authorize(User::make()->id('super')->email('super@example.com')->makeSuper(), $compressed));

        $message = (new Revert)->run(collect([$this->asset('me.jpg'), $plain]), []);

        $this->assertSame('1 asset reverted to its original.', $message);
        $this->assertSame(str_repeat('a', 1000), Storage::disk('assets')->get('me.jpg'));
    }

    public function test_the_compress_action_skips_compressed_assets_unless_asked_to_compress_again(): void
    {
        Compressor::fake([['contents' => 'small']]);

        $this->upload('me.jpg', str_repeat('a', 1000));

        config(['statamic.compressor.on_upload' => false]);
        $this->upload('plain.jpg');

        $assets = fn () => collect([$this->asset('me.jpg'), $this->asset('plain.jpg')]);

        Queue::fake();

        $this->assertSame('1 asset queued for compression. 1 is compressed already.', (new Compress)->run($assets(), []));
        $this->assertSame(['plain.jpg'], Queue::pushed(CompressAsset::class)->map->path->all());

        // The one that is in the queue is queued again all the same: the user asked for it.
        $this->assertSame('2 assets queued for compression.', (new Compress)->run($assets(), ['again' => true]));
    }

    public function test_the_command_reverts_the_assets_of_a_container(): void
    {
        Compressor::fake([['contents' => 'small'], ['contents' => 'tiny']]);

        $this->upload('me.jpg', str_repeat('a', 1000));
        $this->upload('report.pdf', str_repeat('b', 1000), 'documents');

        $this->artisan('compressor:revert', ['--dry-run' => true])->expectsOutputToContain('2 assets can be reverted.')->assertSuccessful();
        $this->artisan('compressor:revert', ['container' => 'documents'])->expectsOutputToContain('1 asset reverted.')->assertSuccessful();
        $this->artisan('compressor:revert', ['container' => 'nope'])->assertFailed();

        $this->assertSame('small', Storage::disk('assets')->get('me.jpg'));
        $this->assertSame(str_repeat('b', 1000), Storage::disk('documents')->get('report.pdf'));
    }
}
