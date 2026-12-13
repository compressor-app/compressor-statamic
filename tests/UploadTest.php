<?php

declare(strict_types=1);

namespace Compressor\Statamic\Tests;

use Compressor\Exception\ApiException;
use Compressor\Laravel\Facades\Compressor;
use Compressor\Statamic\AssetCompressor;
use Compressor\Statamic\Events\AssetCompressed;
use Compressor\Statamic\Events\AssetCompressionFailed;
use Compressor\Statamic\Exceptions\FormatConversionNotSupported;
use Compressor\Statamic\Jobs\CompressAsset;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Statamic\Assets\ReplacementFile;

class UploadTest extends TestCase
{
    public function test_an_uploaded_asset_is_queued_for_compression(): void
    {
        Queue::fake();
        Compressor::fake();

        $this->upload('photos/me.jpg');

        Queue::assertPushed(fn (CompressAsset $job): bool => $job->container === 'main' && $job->path === 'photos/me.jpg');
    }

    public function test_the_asset_is_replaced_by_the_smaller_file_and_its_meta_follows(): void
    {
        Compressor::fake([['contents' => 'small']]);

        $this->upload('photos/me.jpg');

        $asset = $this->asset('photos/me.jpg');

        $this->assertSame('small', Storage::disk('assets')->get('photos/me.jpg'));
        $this->assertSame(5, $asset->size());
        $this->assertSame(5, $asset->get(AssetCompressor::MARKER)['size']);
        $this->assertGreaterThan(0, $asset->get(AssetCompressor::MARKER)['saved']);
        $this->assertTrue(app(AssetCompressor::class)->isCompressed($asset));

        Compressor::assertCompressed('photos/me.jpg', 'assets');
    }

    public function test_the_configured_options_are_sent(): void
    {
        config(['statamic.compressor.options' => ['image' => ['compression' => 'high']]]);

        $fake = Compressor::fake();

        $this->upload('me.jpg');

        $fake->assertUploaded(fn (string $name, array $options): bool => $options['image'] === ['compression' => 'high']);
    }

    public function test_a_result_that_is_not_smaller_keeps_the_file_and_marks_the_asset(): void
    {
        Compressor::fake([['contents' => str_repeat('x', 500)]]);

        $this->upload('me.jpg', 'tiny');

        $this->assertSame('tiny', Storage::disk('assets')->get('me.jpg'));
        $this->assertTrue(app(AssetCompressor::class)->isCompressed($this->asset('me.jpg')));
    }

    public function test_an_event_tells_that_the_asset_was_compressed(): void
    {
        Event::fake([AssetCompressed::class]);
        Compressor::fake([['contents' => 'small']]);

        $this->upload('me.jpg');

        Event::assertDispatched(fn (AssetCompressed $event): bool => $event->asset->path() === 'me.jpg' && $event->file->written);
    }

    public function test_a_reuploaded_asset_is_compressed_again(): void
    {
        Compressor::fake([['contents' => 'small'], ['contents' => 'tiny']]);

        $asset = $this->upload('me.jpg');

        Storage::disk('local')->put('statamic/file-uploads/new.jpg', 'a new and much larger file');
        $asset->reupload(new ReplacementFile('statamic/file-uploads/new.jpg'));

        $this->assertSame('tiny', Storage::disk('assets')->get('me.jpg'));
        $this->assertSame(4, $this->asset('me.jpg')->size());
    }

    public function test_compression_does_not_start_another_compression(): void
    {
        $fake = Compressor::fake([['contents' => 'small']]);

        $this->upload('me.jpg');

        $fake->assertSentCount(1);
    }

    public function test_nothing_is_sent_without_an_api_key(): void
    {
        config(['compressor.key' => null]);
        Queue::fake();

        $this->upload('me.jpg');

        Queue::assertNotPushed(CompressAsset::class);
    }

    public function test_nothing_is_sent_when_compression_on_upload_is_off(): void
    {
        config(['statamic.compressor.on_upload' => false]);
        Queue::fake();

        $this->upload('me.jpg');

        Queue::assertNotPushed(CompressAsset::class);
    }

    public function test_containers_can_be_limited(): void
    {
        Queue::fake();

        config(['statamic.compressor.containers.only' => ['documents']]);
        $this->upload('a.jpg');
        $this->upload('a.pdf', container: 'documents');

        config(['statamic.compressor.containers' => ['only' => [], 'except' => ['documents']]]);
        $this->upload('b.jpg');
        $this->upload('b.pdf', container: 'documents');

        $this->assertSame(
            ['documents::a.pdf', 'main::b.jpg'],
            Queue::pushed(CompressAsset::class)->map(fn (CompressAsset $job): string => $job->container.'::'.$job->path)->all(),
        );
    }

    public function test_extensions_mime_types_and_sizes_can_be_left_out(): void
    {
        Queue::fake();

        config([
            'statamic.compressor.skip' => ['extensions' => ['GIF'], 'mime_types' => ['text/*']],
            'statamic.compressor.min_size' => 10,
            'statamic.compressor.max_size' => 100,
        ]);

        $this->upload('a.gif');
        $this->upload('notes.txt');
        $this->upload('small.jpg', 'tiny');
        $this->upload('large.jpg', str_repeat('x', 101));
        $this->upload('right.jpg');

        $this->assertSame(['right.jpg'], Queue::pushed(CompressAsset::class)->map->path->all());
    }

    public function test_options_that_convert_the_format_do_not_break_the_upload(): void
    {
        Exceptions::fake();
        Queue::fake();
        config(['statamic.compressor.options' => ['image' => ['output' => ['format' => 'webp']]]]);

        $asset = $this->upload('me.jpg');

        $this->assertTrue($asset->exists());
        Queue::assertNotPushed(CompressAsset::class);
        Exceptions::assertReported(fn (FormatConversionNotSupported $e): bool => str_contains($e->getMessage(), 'image.output.format'));
    }

    public function test_a_failed_compression_keeps_the_asset_and_is_announced(): void
    {
        Event::fake([AssetCompressionFailed::class]);
        Compressor::fake([new ApiException('The file is not supported.', 422)]);

        $asset = $this->upload('me.jpg', 'the original');

        $this->assertTrue($asset->exists());
        $this->assertSame('the original', Storage::disk('assets')->get('me.jpg'));
        $this->assertFalse(app(AssetCompressor::class)->isCompressed($this->asset('me.jpg')));

        Event::assertDispatched(fn (AssetCompressionFailed $event): bool => $event->container === 'main' && $event->path === 'me.jpg');
    }

    public function test_an_asset_that_was_deleted_in_the_meantime_is_ignored(): void
    {
        $fake = Compressor::fake();

        (new CompressAsset('main', 'gone.jpg'))->handle(app(AssetCompressor::class));

        $fake->assertNothingSent();
    }
}
