<?php

declare(strict_types=1);

namespace Compressor\Statamic\Jobs;

use Compressor\Statamic\AssetCompressor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Compresses an image that Glide generated. The image is served as Glide
 * made it until the job has run, and stays that way when the job fails.
 */
class CompressGlideImage implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 300;

    /**
     * @param  string  $path  The path of the image in the cache of Glide.
     */
    public function __construct(public string $path)
    {
        $this->onConnection(config('compressor.queue.connection') ?: null);
        $this->onQueue(config('compressor.queue.name') ?: null);
    }

    public function handle(AssetCompressor $compressor): void
    {
        $compressor->compressGlideImage($this->path);
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [30];
    }

    public function failed(?\Throwable $exception): void
    {
        Log::warning(sprintf(
            'Compressor could not compress the Glide image "%s": %s',
            $this->path,
            $exception?->getMessage() ?? 'unknown error',
        ));
    }
}
