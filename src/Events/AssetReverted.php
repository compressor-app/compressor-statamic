<?php

declare(strict_types=1);

namespace Compressor\Statamic\Events;

use Statamic\Assets\Asset;
use Statamic\Contracts\Git\ProvidesCommitMessage;
use Statamic\Events\Event;

/**
 * An asset was put back to the file it was before compression.
 */
final class AssetReverted extends Event implements ProvidesCommitMessage
{
    public function __construct(public readonly Asset $asset) {}

    public function commitMessage(): string
    {
        return 'Asset reverted to its original';
    }
}
