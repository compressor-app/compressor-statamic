<?php

declare(strict_types=1);

namespace Compressor\Statamic\Tests;

use Compressor\Laravel\Facades\Compressor;
use Compressor\Statamic\Actions\Compress;
use Compressor\Statamic\Actions\CompressAgain;
use Compressor\Statamic\Jobs\CompressAsset;
use Illuminate\Support\Facades\Queue;

class CompressActionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Compressor::fake([['contents' => 'small']]);
        $this->upload('done.jpg', str_repeat('a', 1000));

        config(['statamic.compressor.on_upload' => false]);
        $this->upload('new.jpg');
    }

    public function test_compress_is_offered_only_on_assets_that_are_not_compressed(): void
    {
        $this->assertTrue((new Compress)->visibleTo($this->asset('new.jpg')));
        $this->assertFalse((new Compress)->visibleTo($this->asset('done.jpg')));

        $this->assertFalse((new CompressAgain)->visibleTo($this->asset('new.jpg')));
        $this->assertTrue((new CompressAgain)->visibleTo($this->asset('done.jpg')));
    }

    public function test_a_mixed_selection_gets_compress_with_the_choice_to_compress_again(): void
    {
        $mixed = collect([$this->asset('new.jpg'), $this->asset('done.jpg')]);

        $this->assertTrue((new Compress)->visibleToBulk($mixed));
        $this->assertFalse((new CompressAgain)->visibleToBulk($mixed));
        $this->assertSame(['again'], array_column((new Compress)->items($mixed)->toArray()['fields'], 'handle'));

        $new = collect([$this->asset('new.jpg')]);

        $this->assertSame([], (new Compress)->items($new)->toArray()['fields']);
        $this->assertFalse((new Compress)->visibleToBulk(collect([$this->asset('done.jpg')])));
    }

    public function test_compress_again_queues_the_asset(): void
    {
        Queue::fake();

        $message = (new CompressAgain)->run(collect([$this->asset('done.jpg')]), []);

        $this->assertSame('1 asset queued for compression.', $message);
        Queue::assertPushed(fn (CompressAsset $job): bool => $job->path === 'done.jpg');
    }
}
