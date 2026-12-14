<?php

declare(strict_types=1);

namespace Compressor\Statamic;

use Statamic\Assets\Asset;
use Statamic\Contracts\Assets\AssetContainer as Container;
use Statamic\Facades\AssetContainer;

/**
 * The assets that are already stored: which of them are compressed, which
 * are waiting, and queueing those that are.
 */
class Library
{
    public function __construct(
        protected Settings $settings,
        protected AssetCompressor $compressor,
    ) {}

    /**
     * Counts the assets of every container.
     *
     * @return array<int, array{handle: string, title: string, included: bool, assets: int, compressed: int, queued: int, waiting: int, skipped: int}>
     */
    public function overview(): array
    {
        $rows = [];

        foreach (AssetContainer::all() as $container) {
            $row = [
                'handle' => (string) $container->handle(),
                'title' => (string) $container->title(),
                'included' => $this->settings->allowsContainer((string) $container->handle()),
                'assets' => 0,
                'compressed' => 0,
                'queued' => 0,
                'waiting' => 0,
                'skipped' => 0,
            ];

            foreach ($this->assets($container) as $asset) {
                $row['assets']++;
                $row[$this->state($asset)]++;
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Queues the compression of the assets that are waiting, in one
     * container or in all of them.
     *
     * @param  bool  $force  Also the assets that were compressed before.
     * @param  bool  $dryRun  Count without queueing.
     * @return array{queued: int, compressed: int, in_queue: int, skipped: int}|null Null when there is no such container.
     */
    public function queue(?string $container = null, bool $force = false, bool $dryRun = false): ?array
    {
        if ($container === null) {
            $containers = AssetContainer::all();
        } elseif (($found = AssetContainer::find($container)) !== null) {
            $containers = [$found];
        } else {
            return null;
        }

        // Refused here, before anything is queued.
        $this->settings->options();

        $result = ['queued' => 0, 'compressed' => 0, 'in_queue' => 0, 'skipped' => 0];

        foreach ($containers as $each) {
            foreach ($this->assets($each) as $asset) {
                $state = $this->state($asset);

                if ($state === 'skipped') {
                    $result['skipped']++;
                } elseif ($state === 'compressed' && ! $force) {
                    $result['compressed']++;
                } elseif ($state === 'queued') {
                    $result['in_queue']++;
                } else {
                    $result['queued']++;

                    if (! $dryRun) {
                        $this->compressor->queue($asset);
                    }
                }
            }
        }

        return $result;
    }

    /**
     * @return 'compressed'|'queued'|'waiting'|'skipped'
     */
    protected function state(Asset $asset): string
    {
        return match (true) {
            ! $this->settings->allows($asset) => 'skipped',
            $this->compressor->isQueued($asset) => 'queued',
            $this->compressor->isCompressed($asset) => 'compressed',
            default => 'waiting',
        };
    }

    /**
     * @return iterable<int, Asset>
     */
    protected function assets(Container $container): iterable
    {
        return $container->assets('/', true);
    }
}
