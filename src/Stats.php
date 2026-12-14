<?php

declare(strict_types=1);

namespace Compressor\Statamic;

use Illuminate\Support\Facades\Cache;
use Statamic\Assets\Asset;
use Statamic\Facades\AssetContainer;

/**
 * How many assets were compressed and how many bytes that saved.
 *
 * The totals are kept in the cache. When the cache was cleared they are
 * counted again from the assets, which carry the result of their compression.
 */
class Stats
{
    protected const KEY = 'compressor-statamic:stats';

    /**
     * @return array{assets: int, saved: int}
     */
    public function totals(): array
    {
        $totals = Cache::get(self::KEY);

        if (! is_array($totals)) {
            Cache::forever(self::KEY, $totals = $this->count());
        }

        return ['assets' => (int) ($totals['assets'] ?? 0), 'saved' => (int) ($totals['saved'] ?? 0)];
    }

    /**
     * Adds a compressed asset to the totals.
     */
    public function record(int $savedBytes, bool $firstTime): void
    {
        $totals = Cache::get(self::KEY);

        // Not counted yet: the next read counts everything, this asset included.
        if (! is_array($totals)) {
            return;
        }

        Cache::forever(self::KEY, [
            'assets' => (int) ($totals['assets'] ?? 0) + ($firstTime ? 1 : 0),
            'saved' => (int) ($totals['saved'] ?? 0) + max(0, $savedBytes),
        ]);
    }

    /**
     * Counts the totals from the assets.
     *
     * @return array{assets: int, saved: int}
     */
    protected function count(): array
    {
        $assets = $saved = 0;

        foreach (AssetContainer::all() as $container) {
            foreach ($container->assets('/', true) as $asset) {
                /** @var Asset $asset */
                $marker = $asset->get(AssetCompressor::MARKER);

                if (is_array($marker)) {
                    $assets++;
                    $saved += max(0, (int) ($marker['saved'] ?? 0));
                }
            }
        }

        return ['assets' => $assets, 'saved' => $saved];
    }
}
