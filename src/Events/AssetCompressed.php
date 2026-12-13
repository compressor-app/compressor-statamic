<?php

declare(strict_types=1);

namespace Compressor\Statamic\Events;

use Compressor\Laravel\CompressedFile;
use Statamic\Assets\Asset;
use Statamic\Contracts\Git\ProvidesCommitMessage;
use Statamic\Events\Event;

/**
 * An asset went through compression and its meta data is up to date.
 *
 * The file was replaced when $file->written is true; otherwise the result
 * was not smaller and the asset was left as it is.
 */
final class AssetCompressed extends Event implements ProvidesCommitMessage
{
    public function __construct(
        public readonly Asset $asset,
        public readonly CompressedFile $file,
    ) {}

    public function commitMessage(): string
    {
        return 'Asset compressed';
    }
}
