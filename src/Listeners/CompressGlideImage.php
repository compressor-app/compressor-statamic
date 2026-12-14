<?php

declare(strict_types=1);

namespace Compressor\Statamic\Listeners;

use Compressor\Statamic\Jobs\CompressGlideImage as CompressGlideImageJob;
use Compressor\Statamic\Settings;
use Statamic\Events\GlideImageGenerated;

/**
 * Queues the compression of an image that Glide just generated.
 */
class CompressGlideImage
{
    public function __construct(protected Settings $settings) {}

    public function handle(GlideImageGenerated $event): void
    {
        if (! $this->settings->compressesGlide() || ! is_string($event->path) || $event->path === '') {
            return;
        }

        // Whatever goes wrong here, the image itself has to be served.
        try {
            $job = CompressGlideImageJob::dispatch($event->path);

            // Without a queue worker the visitor who asked for the image does not wait for it.
            if ((config('compressor.queue.connection') ?: config('queue.default')) === 'sync') {
                $job->afterResponse();
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
