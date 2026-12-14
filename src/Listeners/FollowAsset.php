<?php

declare(strict_types=1);

namespace Compressor\Statamic\Listeners;

use Compressor\Statamic\AssetCompressor;
use Statamic\Assets\Asset;
use Statamic\Events\AssetDeleted;
use Statamic\Events\AssetSaving;

/**
 * Keeps what the addon stores about an asset in step with it: the kept
 * original follows an asset that is moved or renamed, and goes when the
 * asset is deleted.
 */
class FollowAsset
{
    public function __construct(protected AssetCompressor $compressor) {}

    public function handle(AssetSaving|AssetDeleted $event): void
    {
        $asset = $event->asset;

        if (! $asset instanceof Asset) {
            return;
        }

        // Whatever goes wrong here, the asset itself has to be saved or deleted.
        try {
            if ($event instanceof AssetDeleted) {
                $this->compressor->forget($asset);

                return;
            }

            $from = $asset->getOriginal('path');

            if (is_string($from) && $from !== '' && $from !== $asset->path()) {
                $this->compressor->moved($asset, $from);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
