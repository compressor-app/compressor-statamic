<?php

declare(strict_types=1);

namespace Compressor\Statamic\Events;

/**
 * The compression of an asset failed for good. The asset is as it was.
 */
final class AssetCompressionFailed
{
    /**
     * @param  string  $container  The handle of the asset container.
     * @param  string  $path  The path of the asset in the container.
     */
    public function __construct(
        public readonly string $container,
        public readonly string $path,
        public readonly ?\Throwable $exception,
    ) {}
}
