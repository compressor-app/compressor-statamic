<?php

declare(strict_types=1);

namespace Compressor\Statamic\Jobs;

use Compressor\Exception\ApiException;
use Compressor\Exception\ConnectionException;
use Compressor\Statamic\AssetCompressor;
use Compressor\Statamic\Events\AssetCompressionFailed;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Log;
use Statamic\Facades\AssetContainer;

/**
 * Compresses an asset in the background. Dispatched when an asset is
 * uploaded, by the control panel action and by the compressor:assets command.
 */
class CompressAsset implements ShouldQueue
{
    use Queueable;

    /** Attempts in total. Only failures that can pass are tried again. */
    public int $tries = 3;

    /** Seconds the job may run: the API can take 10 minutes for one file. */
    public int $timeout = 960;

    /**
     * @param  string  $container  The handle of the asset container.
     * @param  string  $path  The path of the asset in the container.
     */
    public function __construct(
        public string $container,
        public string $path,
    ) {
        $this->onConnection(config('compressor.queue.connection') ?: null);
        $this->onQueue(config('compressor.queue.name') ?: null);
    }

    public function handle(AssetCompressor $compressor): void
    {
        $asset = AssetContainer::find($this->container)?->asset($this->path);

        // Deleted or moved since the job was queued.
        if ($asset === null) {
            $compressor->finished($this->container, $this->path);

            return;
        }

        try {
            $compressor->compress($asset);
        } catch (\Throwable $e) {
            // Without a queue job there is nothing to mark as failed.
            if ($this->job === null || $this->canPassLater($e)) {
                throw $e;
            }

            $this->fail($e);

            return;
        }

        $compressor->finished($this->container, $this->path);
    }

    /**
     * Seconds to wait before each further attempt.
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function failed(?\Throwable $exception): void
    {
        app(AssetCompressor::class)->finished($this->container, $this->path);

        Log::warning(sprintf(
            'Compressor could not compress the asset "%s::%s": %s',
            $this->container,
            $this->path,
            $exception?->getMessage() ?? 'unknown error',
        ));

        event(new AssetCompressionFailed($this->container, $this->path, $exception));
    }

    /**
     * A server error, a timeout or a rate limit can pass; a file the API
     * refused will be refused again. On the sync queue nothing is tried
     * again, because the exception would reach the request that uploaded
     * the asset.
     */
    protected function canPassLater(\Throwable $e): bool
    {
        if ($this->job instanceof SyncJob) {
            return false;
        }

        if ($e instanceof ApiException) {
            return $e->status >= 500 || in_array($e->status, [408, 409, 429], true);
        }

        return $e instanceof ConnectionException;
    }
}
