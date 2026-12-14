<?php

declare(strict_types=1);

namespace Compressor\Statamic;

use Illuminate\Support\Carbon;
use Statamic\Facades\AssetContainer;

/**
 * The savings report: what compression saved by asset container and by
 * kind of file, the latest compressions and the largest savings.
 */
class Report
{
    public function __construct(
        protected Library $library,
        protected Stats $stats,
        protected Originals $originals,
        protected Settings $settings,
    ) {}

    /**
     * @return array{assets: int, before: int, after: int, saved: int, percent: int}
     */
    public function totals(): array
    {
        return $this->savings($this->stats->totals());
    }

    /**
     * One row for every asset container: its assets by state, and what was saved.
     *
     * @return array<int, array{handle: string, title: string, included: bool, assets: int, compressed: int, queued: int, waiting: int, skipped: int, progress: int, before: int, after: int, saved: int, percent: int}>
     */
    public function containers(): array
    {
        $saved = $this->stats->byContainer();

        return array_map(function (array $row) use ($saved): array {
            $eligible = $row['assets'] - $row['skipped'];

            return [
                ...$row,
                'progress' => $eligible > 0 ? (int) round($row['compressed'] / $eligible * 100) : 0,
                ...$this->savings($saved[$row['handle']] ?? ['assets' => 0, 'before' => 0, 'saved' => 0]),
                'assets' => $row['assets'],
            ];
        }, $this->library->overview());
    }

    /**
     * One row for every kind of file that has compressed assets, the largest saving first.
     *
     * @return array<int, array{kind: string, label: string, assets: int, before: int, after: int, saved: int, percent: int}>
     */
    public function kinds(): array
    {
        $rows = [];

        foreach ($this->stats->byKind() as $kind => $group) {
            $rows[] = [
                'kind' => $kind,
                'label' => (string) __('compressor-statamic::messages.report.kind_'.$kind),
                ...$this->savings($group),
            ];
        }

        usort($rows, fn (array $a, array $b): int => $b['saved'] <=> $a['saved']);

        return $rows;
    }

    /**
     * The latest compressions, newest first.
     *
     * @return array<int, array{name: string, path: string, container: string, before: int, after: int, saved: int, percent: int, when: string}>
     */
    public function recent(int $limit = 6): array
    {
        return array_map(fn (array $entry): array => $this->entry($entry), array_slice($this->stats->recent(), 0, $limit));
    }

    /**
     * The assets that compression saved the most on.
     *
     * @return array<int, array{name: string, path: string, container: string, before: int, after: int, saved: int, percent: int, when: string}>
     */
    public function largest(int $limit = 20): array
    {
        $rows = [];

        foreach ($this->library->compressed() as $asset) {
            $rows[] = ['container' => $asset['container'], 'path' => $asset['path'], 'before' => $asset['original_size'], 'saved' => $asset['saved'], 'at' => $asset['at']];
        }

        usort($rows, fn (array $a, array $b): int => $b['saved'] <=> $a['saved']);

        return array_map(fn (array $entry): array => $this->entry($entry), array_slice($rows, 0, $limit));
    }

    /**
     * The kept originals and the images of Glide.
     *
     * @return array{keeps: bool, files: int, bytes: int, disk: string, glide: bool, glide_images: int, glide_saved: int}
     */
    public function extras(): array
    {
        $originals = $this->originals->summary();
        $glide = $this->stats->glide();

        return [
            'keeps' => $this->settings->keepsOriginals(),
            'files' => $originals['files'],
            'bytes' => $originals['bytes'],
            'disk' => $this->settings->originalsDisk(),
            'glide' => $this->settings->compressesGlide(),
            'glide_images' => $glide['images'],
            'glide_saved' => $glide['saved'],
        ];
    }

    /**
     * The rows of the CSV export: a heading, then one row for every compressed asset.
     *
     * @return \Generator<int, array<int, string|int>>
     */
    public function csv(): \Generator
    {
        yield ['container', 'path', 'type', 'original_bytes', 'compressed_bytes', 'saved_bytes', 'saved_percent', 'compressed_at', 'job'];

        foreach ($this->library->compressed() as $asset) {
            yield [
                $asset['container'],
                $asset['path'],
                $asset['kind'],
                $asset['original_size'],
                $asset['size'],
                $asset['saved'],
                self::percent($asset['saved'], $asset['original_size']),
                $asset['at'] > 0 ? Carbon::createFromTimestamp($asset['at'])->toIso8601String() : '',
                $asset['job'],
            ];
        }
    }

    public static function percent(int $saved, int $before): int
    {
        return $before > 0 ? (int) round(max(0, min($saved, $before)) / $before * 100) : 0;
    }

    /**
     * @param  array{assets: int, before: int, saved: int}  $group
     * @return array{assets: int, before: int, after: int, saved: int, percent: int}
     */
    protected function savings(array $group): array
    {
        return [
            'assets' => $group['assets'],
            'before' => $group['before'],
            'after' => max(0, $group['before'] - $group['saved']),
            'saved' => $group['saved'],
            'percent' => self::percent($group['saved'], $group['before']),
        ];
    }

    /**
     * @param  array{container: string, path: string, before: int, saved: int, at: int}  $entry
     * @return array{name: string, path: string, container: string, before: int, after: int, saved: int, percent: int, when: string}
     */
    protected function entry(array $entry): array
    {
        return [
            'name' => basename($entry['path']),
            'path' => $entry['path'],
            'container' => (string) (AssetContainer::find($entry['container'])?->title() ?? $entry['container']),
            'before' => $entry['before'],
            'after' => max(0, $entry['before'] - $entry['saved']),
            'saved' => $entry['saved'],
            'percent' => self::percent($entry['saved'], $entry['before']),
            'when' => $entry['at'] > 0 ? Carbon::createFromTimestamp($entry['at'])->diffForHumans() : '',
        ];
    }
}
