<?php

declare(strict_types=1);

namespace Compressor\Statamic\Tests;

use Compressor\Laravel\Facades\Compressor;
use Compressor\Statamic\AssetCompressor;
use Compressor\Statamic\Jobs\CompressGlideImage;
use Compressor\Statamic\Stats;
use Illuminate\Support\Facades\Queue;
use Statamic\Events\GlideImageGenerated;
use Statamic\Facades\Glide;

class GlideTest extends TestCase
{
    private const PATH = 'containers/main/me.jpg/compressor-test.jpg';

    protected function tearDown(): void
    {
        Glide::cacheDisk()->deleteDirectory('containers/main/me.jpg');

        parent::tearDown();
    }

    public function test_a_generated_image_is_left_alone_unless_glide_compression_is_on(): void
    {
        Queue::fake();

        GlideImageGenerated::dispatch(self::PATH, []);

        Queue::assertNothingPushed();
    }

    public function test_a_generated_image_is_queued_for_compression(): void
    {
        config(['statamic.compressor.glide' => true, 'queue.default' => 'database']);

        Queue::fake();

        GlideImageGenerated::dispatch(self::PATH, []);

        Queue::assertPushed(fn (CompressGlideImage $job): bool => $job->path === self::PATH);
    }

    public function test_nothing_is_queued_without_an_api_key(): void
    {
        config(['statamic.compressor.glide' => true, 'queue.default' => 'database', 'compressor.key' => null]);

        Queue::fake();

        GlideImageGenerated::dispatch(self::PATH, []);

        Queue::assertNothingPushed();
    }

    public function test_the_image_is_replaced_in_the_cache_of_glide_and_counted(): void
    {
        $fake = Compressor::fake([['contents' => 'small']]);

        Glide::cacheDisk()->put(self::PATH, str_repeat('g', 1000));

        (new CompressGlideImage(self::PATH))->handle(app(AssetCompressor::class));

        $fake->assertUploaded(fn (string $name): bool => $name === 'compressor-test.jpg');

        $this->assertSame('small', Glide::cacheDisk()->get(self::PATH));
        $this->assertSame(['images' => 1, 'saved' => 995], app(Stats::class)->glide());
    }

    public function test_an_image_that_does_not_get_smaller_or_is_gone_is_left_alone(): void
    {
        $fake = Compressor::fake([['contents' => str_repeat('x', 500)]]);

        Glide::cacheDisk()->put(self::PATH, 'tiny');

        $this->assertSame(0, app(AssetCompressor::class)->compressGlideImage(self::PATH));
        $this->assertSame('tiny', Glide::cacheDisk()->get(self::PATH));

        $this->assertNull(app(AssetCompressor::class)->compressGlideImage('containers/main/me.jpg/missing.jpg'));

        $fake->assertSentCount(1);
    }
}
