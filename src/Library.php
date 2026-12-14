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
        if (($containers = $this->containers($container)) === null) {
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
     * Puts the compressed assets back to their originals, in one container
     * or in all of them.
     *
     * @param  bool  $dryRun  Count without reverting.
     * @return int|null How many assets were reverted, or null when there is no such container.
     */
    public function revert(?string $container = null, bool $dryRun = false): ?int
    {
        if (($containers = $this->containers($container)) === null) {
            return null;
        }

        $reverted = 0;

        foreach ($containers as $each) {
            foreach ($this->assets($each) as $asset) {
                if ($this->compressor->canRevert($asset) && ($dryRun || $this->compressor->revert($asset))) {
                    $reverted++;
                }
            }
        }

        return $reverted;
    }

    /**
     * Records on the assets that their originals are gone, so that "Revert
     * to original" is no longer offered for them.
     */
    public function forgetOriginals(): void
    {
        foreach (AssetContainer::all() as $container) {
            foreach ($this->assets($container) as $asset) {
                $marker = $this->compressor->marker($asset);

                if (! empty($marker['original'])) {
                    $asset->set(AssetCompressor::MARKER, [...$marker, 'original' => false]);
                    $asset->saveQuietly();
                }
            }
        }
    }

    /**
     * Every compressed asset with what its compression saved, for the report.
     *
     * @return \Generator<int, array{container: string, path: string, kind: string, original_size: int, size: int, saved: int, at: int, job: string}>
     */
    public function compressed(): \Generator
    {
        foreach (AssetContainer::all() as $container) {
            foreach ($this->assets($container) as $asset) {
                if (($marker = $this->compressor->marker($asset)) === null) {
                    continue;
                }

                yield [
                    'container' => (string) $container->handle(),
                    'path' => (string) $asset->path(),
                    'kind' => Stats::kind($asset),
                    'original_size' => (int) ($marker['original_size'] ?? 0),
                    'size' => (int) ($marker['size'] ?? 0),
                    'saved' => (int) ($marker['saved'] ?? 0),
                    'at' => (int) ($marker['at'] ?? 0),
                    'job' => (string) ($marker['job'] ?? ''),
                ];
            }
        }
    }

    /**
     * @return iterable<int, Container>|null
     */
    protected function containers(?string $container): ?iterable
    {
        if ($container === null) {
            return AssetContainer::all();
        }

        return ($found = AssetContainer::find($container)) !== null ? [$found] : null;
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
