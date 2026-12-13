<?php

declare(strict_types=1);

namespace Compressor\Statamic\Listeners;

use Compressor\Statamic\AssetCompressor;
use Compressor\Statamic\Settings;
use Statamic\Events\AssetReuploaded;
use Statamic\Events\AssetUploaded;

/**
 * Queues the compression of an asset that was uploaded or reuploaded.
 */
class CompressUploadedAsset
{
    public function __construct(
        protected Settings $settings,
        protected AssetCompressor $compressor,
    ) {}

    public function handle(AssetUploaded|AssetReuploaded $event): void
    {
        if (! $this->settings->compressesOnUpload()) {
            return;
        }

        // Whatever goes wrong here, the upload itself has to succeed.
        try {
            if ($this->settings->allows($event->asset)) {
                $this->compressor->queue($event->asset);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
