<?php

declare(strict_types=1);

namespace Compressor\Statamic;

use Illuminate\Support\Facades\Cache;
use Statamic\Assets\Asset;
use Statamic\Facades\AssetContainer;

/**
 * What compression saved: by asset container and by kind of file, the most
 * recent compressions, and the images of Glide.
 *
 * The figures of the assets are kept in the cache. When the cache was
 * cleared they are counted again from the assets, which carry the result of
 * their compression. The figures of Glide are only counted as they happen.
 */
class Stats
{
    protected const KEY = 'compressor-statamic:stats:v2';

    protected const GLIDE_KEY = 'compressor-statamic:stats:glide';

    /** How many recent compressions are remembered. */
    protected const RECENT = 10;

    /**
     * @return array{assets: int, before: int, saved: int}
     */
    public function totals(): array
    {
        return $this->sum($this->groups());
    }

    /**
     * The figures of every asset container that has compressed assets, by handle.
     *
     * @return array<string, array{assets: int, before: int, saved: int}>
     */
    public function byContainer(): array
    {
        return $this->groupedBy(0);
    }

    /**
     * The figures by kind of file: image, video, audio, document, other.
     *
     * @return array<string, array{assets: int, before: int, saved: int}>
     */
    public function byKind(): array
    {
        return $this->groupedBy(1);
    }

    /**
     * The most recent compressions, newest first.
     *
     * @return array<int, array{container: string, path: string, before: int, saved: int, at: int}>
     */
    public function recent(): array
    {
        return $this->all()['recent'];
    }

    /**
     * The images of Glide that were compressed.
     *
     * @return array{images: int, saved: int}
     */
    public function glide(): array
    {
        $glide = Cache::get(self::GLIDE_KEY);

        return ['images' => (int) ($glide['images'] ?? 0), 'saved' => (int) ($glide['saved'] ?? 0)];
    }

    public function recordGlide(int $savedBytes): void
    {
        $glide = $this->glide();

        Cache::forever(self::GLIDE_KEY, [
            'images' => $glide['images'] + 1,
            'saved' => $glide['saved'] + max(0, $savedBytes),
        ]);
    }

    /**
     * Takes a compressed asset into the figures.
     *
     * @param  array<string, mixed>|null  $previous  What the asset recorded before, when it was compressed before.
     * @param  array<string, mixed>  $marker  What the asset records now.
     */
    public function record(Asset $asset, ?array $previous, array $marker): void
    {
        $all = Cache::get(self::KEY);

        // Not counted yet: the next read counts everything, this asset included.
        if (! is_array($all)) {
            return;
        }

        $key = $asset->containerHandle().'|'.self::kind($asset);
        $group = $all['groups'][$key] ?? ['assets' => 0, 'before' => 0, 'saved' => 0];

        if ($previous !== null) {
            $group = $this->without($group, $previous);
        }

        $all['groups'][$key] = [
            'assets' => $group['assets'] + 1,
            'before' => $group['before'] + (int) ($marker['original_size'] ?? 0),
            'saved' => $group['saved'] + (int) ($marker['saved'] ?? 0),
        ];

        array_unshift($all['recent'], $this->entry($asset, $marker));
        $all['recent'] = array_slice($all['recent'], 0, self::RECENT);

        Cache::forever(self::KEY, $all);
    }

    /**
     * Takes an asset out of the figures: it was reverted or deleted.
     *
     * @param  array<string, mixed>  $marker  What the asset recorded.
     */
    public function remove(Asset $asset, array $marker): void
    {
        $all = Cache::get(self::KEY);

        if (! is_array($all)) {
            return;
        }

        $key = $asset->containerHandle().'|'.self::kind($asset);

        if (isset($all['groups'][$key])) {
            $all['groups'][$key] = $this->without($all['groups'][$key], $marker);
        }

        $all['recent'] = array_values(array_filter(
            $all['recent'],
            fn (array $entry): bool => ! ($entry['container'] === $asset->containerHandle() && $entry['path'] === $asset->path()),
        ));

        Cache::forever(self::KEY, $all);
    }

    /**
     * Has the figures counted again from the assets the next time they are read.
     */
    public function forget(): void
    {
        Cache::forget(self::KEY);
    }

    /**
     * The kind of file an asset is, as the API groups its options.
     */
    public static function kind(Asset $asset): string
    {
        return match (true) {
            $asset->isImage(), $asset->isSvg() => 'image',
            $asset->isVideo() => 'video',
            $asset->isAudio() => 'audio',
            $asset->isPdf(), in_array(strtolower((string) $asset->extension()), ['doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp'], true) => 'document',
            default => 'other',
        };
    }

    /**
     * @return array<string, array{assets: int, before: int, saved: int}>
     */
    protected function groups(): array
    {
        return $this->all()['groups'];
    }

    /**
     * @return array{groups: array<string, array{assets: int, before: int, saved: int}>, recent: array<int, array{container: string, path: string, before: int, saved: int, at: int}>}
     */
    protected function all(): array
    {
        $all = Cache::get(self::KEY);

        if (! is_array($all)) {
            Cache::forever(self::KEY, $all = $this->count());
        }

        return $all;
    }

    /**
     * Counts the figures from the assets.
     *
     * @return array{groups: array<string, array{assets: int, before: int, saved: int}>, recent: array<int, array{container: string, path: string, before: int, saved: int, at: int}>}
     */
    protected function count(): array
    {
        $groups = $recent = [];

        foreach (AssetContainer::all() as $container) {
            foreach ($container->assets('/', true) as $asset) {
                /** @var Asset $asset */
                $marker = $asset->get(AssetCompressor::MARKER);

                if (! is_array($marker)) {
                    continue;
                }

                $key = $asset->containerHandle().'|'.self::kind($asset);
                $group = $groups[$key] ?? ['assets' => 0, 'before' => 0, 'saved' => 0];

                $groups[$key] = [
                    'assets' => $group['assets'] + 1,
                    'before' => $group['before'] + (int) ($marker['original_size'] ?? 0),
                    'saved' => $group['saved'] + (int) ($marker['saved'] ?? 0),
                ];

                $recent[] = $this->entry($asset, $marker);
            }
        }

        usort($recent, fn (array $a, array $b): int => $b['at'] <=> $a['at']);

        return ['groups' => $groups, 'recent' => array_slice($recent, 0, self::RECENT)];
    }

    /**
     * @param  array<string, mixed>  $marker
     * @return array{container: string, path: string, before: int, saved: int, at: int}
     */
    protected function entry(Asset $asset, array $marker): array
    {
        return [
            'container' => (string) $asset->containerHandle(),
            'path' => (string) $asset->path(),
            'before' => (int) ($marker['original_size'] ?? 0),
            'saved' => (int) ($marker['saved'] ?? 0),
            'at' => (int) ($marker['at'] ?? 0),
        ];
    }

    /**
     * @param  array{assets: int, before: int, saved: int}  $group
     * @param  array<string, mixed>  $marker
     * @return array{assets: int, before: int, saved: int}
     */
    protected function without(array $group, array $marker): array
    {
        return [
            'assets' => max(0, $group['assets'] - 1),
            'before' => max(0, $group['before'] - (int) ($marker['original_size'] ?? 0)),
            'saved' => max(0, $group['saved'] - (int) ($marker['saved'] ?? 0)),
        ];
    }

    /**
     * @param  int  $part  0 groups by container, 1 by kind.
     * @return array<string, array{assets: int, before: int, saved: int}>
     */
    protected function groupedBy(int $part): array
    {
        $result = [];

        foreach ($this->groups() as $key => $group) {
            $name = explode('|', (string) $key, 2)[$part] ?? '';

            $result[$name] = $this->sum([$result[$name] ?? ['assets' => 0, 'before' => 0, 'saved' => 0], $group]);
        }

        return array_filter($result, fn (array $group): bool => $group['assets'] > 0);
    }

    /**
     * @param  array<array-key, array{assets: int, before: int, saved: int}>  $groups
     * @return array{assets: int, before: int, saved: int}
     */
    protected function sum(array $groups): array
    {
        return [
            'assets' => (int) array_sum(array_column($groups, 'assets')),
            'before' => (int) array_sum(array_column($groups, 'before')),
            'saved' => (int) array_sum(array_column($groups, 'saved')),
        ];
    }
}
