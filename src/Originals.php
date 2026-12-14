<?php

declare(strict_types=1);

namespace Compressor\Statamic;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Statamic\Assets\Asset;

/**
 * The files as they were before their first compression. They are kept
 * outside the asset containers, so that Statamic does not list them.
 */
class Originals
{
    protected const SUMMARY_KEY = 'compressor-statamic:originals';

    /** Seconds the count and the size of the originals are kept. */
    protected const SUMMARY_SECONDS = 300;

    public function __construct(protected Settings $settings) {}

    public function has(Asset $asset): bool
    {
        return $this->disk()->exists($this->path($asset->containerHandle(), $asset->path()));
    }

    /**
     * Keeps the file of the asset as it is now, unless an original is kept already.
     *
     * @return bool Whether the file was copied.
     */
    public function keep(Asset $asset): bool
    {
        $target = $this->path($asset->containerHandle(), $asset->path());

        if ($this->disk()->exists($target)) {
            return false;
        }

        $stream = $asset->disk()->filesystem()->readStream($asset->path());

        if (! is_resource($stream)) {
            return false;
        }

        try {
            $this->disk()->writeStream($target, $stream);
        } finally {
            // The write may have closed it already.
            if (is_resource($stream)) { // @phpstan-ignore function.alreadyNarrowedType
                fclose($stream);
            }
        }

        $this->forgetSummary();

        return true;
    }

    /**
     * Writes the original back over the file of the asset. The original stays kept.
     *
     * @return bool False when there is no original.
     */
    public function restore(Asset $asset): bool
    {
        $stream = $this->disk()->readStream($this->path($asset->containerHandle(), $asset->path()));

        if (! is_resource($stream)) {
            return false;
        }

        try {
            $asset->disk()->filesystem()->writeStream($asset->path(), $stream);
        } finally {
            // The write may have closed it already.
            if (is_resource($stream)) { // @phpstan-ignore function.alreadyNarrowedType
                fclose($stream);
            }
        }

        return true;
    }

    public function discard(string $container, string $path): void
    {
        if ($this->disk()->exists($target = $this->path($container, $path))) {
            $this->disk()->delete($target);
            $this->forgetSummary();
        }
    }

    /**
     * Follows an asset that was moved or renamed.
     */
    public function move(string $fromContainer, string $fromPath, string $toContainer, string $toPath): void
    {
        $from = $this->path($fromContainer, $fromPath);

        if ($this->disk()->exists($from)) {
            $this->disk()->move($from, $this->path($toContainer, $toPath));
        }
    }

    /**
     * Deletes every kept original and returns how many there were.
     */
    public function discardAll(): int
    {
        $count = count($this->disk()->allFiles($this->settings->originalsPath()));

        $this->disk()->deleteDirectory($this->settings->originalsPath());
        $this->forgetSummary();

        return $count;
    }

    /**
     * How many originals are kept and the space they take.
     *
     * @return array{files: int, bytes: int}
     */
    public function summary(): array
    {
        return Cache::remember(self::SUMMARY_KEY, self::SUMMARY_SECONDS, function (): array {
            $files = $this->disk()->allFiles($this->settings->originalsPath());

            return [
                'files' => count($files),
                'bytes' => (int) array_sum(array_map(fn (string $file): int => $this->disk()->size($file), $files)),
            ];
        });
    }

    protected function forgetSummary(): void
    {
        Cache::forget(self::SUMMARY_KEY);
    }

    protected function path(string $container, string $path): string
    {
        return $this->settings->originalsPath().'/'.$container.'/'.ltrim($path, '/');
    }

    protected function disk(): Filesystem
    {
        return Storage::disk($this->settings->originalsDisk());
    }
}
