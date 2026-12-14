<?php

declare(strict_types=1);

namespace Compressor\Statamic;

use Compressor\Exception\CompressorException;
use Compressor\FileInput;
use Compressor\Laravel\CompressedFile;
use Compressor\Laravel\Compressor;
use Compressor\Statamic\Events\AssetCompressed;
use Compressor\Statamic\Events\AssetReverted;
use Compressor\Statamic\Exceptions\FormatConversionNotSupported;
use Compressor\Statamic\Jobs\CompressAsset;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Foundation\Bus\PendingDispatch;
use Illuminate\Support\Facades\Cache;
use Statamic\Assets\Asset;
use Statamic\Assets\AssetContainer;
use Statamic\Facades\Glide;
use Statamic\Imaging\PresetGenerator;

/**
 * Compresses Statamic assets where they are stored, and keeps Statamic in
 * step with the new file.
 */
class AssetCompressor
{
    /**
     * The key in the data of an asset that records its compression: the ID
     * of the job, the size before and after, the bytes saved, and when.
     */
    public const MARKER = 'compressor';

    /**
     * Seconds an asset counts as queued when its job never reports back,
     * for example because no queue worker is running.
     */
    protected const QUEUED_SECONDS = 3600;

    public function __construct(
        protected Compressor $compressor,
        protected Settings $settings,
        protected PresetGenerator $presets,
        protected Stats $stats,
        protected Originals $originals,
    ) {}

    /**
     * Compresses an asset in place, then updates its meta data, clears its
     * Glide cache and records the result on the asset.
     *
     * With originals kept, the file is copied aside before its first
     * compression, and an asset that is compressed again starts from that
     * original, so that quality does not degrade.
     *
     * A result that is not smaller is not written; the asset is still
     * recorded as compressed, so that it is not sent again.
     *
     * @throws FormatConversionNotSupported When the configured options convert to another format.
     * @throws FileNotFoundException When the file is not on the disk of the container.
     * @throws CompressorException
     */
    public function compress(Asset $asset): CompressedFile
    {
        $path = $asset->path();
        $container = (string) $asset->containerHandle();
        $options = $this->settings->options();
        $previous = $this->marker($asset);

        // Compressed before and not replaced since: start again from the original, when one is kept.
        $again = $previous !== null && (int) ($previous['size'] ?? -1) === (int) $asset->disk()->size($path);
        $restored = $again && $this->originals->restore($asset);
        $kept = false;

        if (! $again) {
            // Whatever is kept under this path belongs to an earlier file.
            $this->originals->discard($container, $path);

            $kept = $this->settings->keepsOriginals() && $this->originals->keep($asset);
        }

        $before = (int) $asset->disk()->size($path);

        try {
            $file = $this->compressor->disk($this->diskName($asset))->compress($path, $options);
        } catch (\Throwable $e) {
            if ($kept) {
                $this->originals->discard($container, $path);
            }

            throw $e;
        }

        if (! $file->written) {
            // The file is what it was before compression, so there is nothing to revert to.
            $this->originals->discard($container, $path);
        }

        $after = (int) $asset->disk()->size($path);

        // Without a kept original, a second compression started from the result of the first.
        $original = $again && ! $restored ? (int) ($previous['original_size'] ?? $before) : $before;

        $marker = [
            'job' => $file->job->id,
            'saved' => max(0, $original - $after),
            'size' => $after,
            'original_size' => $original,
            'original' => $file->written && ($kept || $restored),
            'at' => time(),
        ];

        $asset->set(self::MARKER, $marker);

        // Quietly: nothing about the content changed, and no event may start another compression.
        $asset->saveQuietly();

        if ($file->written || $restored) {
            $this->refreshImages($asset);
        }

        $this->stats->record($asset, $previous, $marker);

        AssetCompressed::dispatch($asset, $file);

        return $file;
    }

    /**
     * Puts the asset back to the file it was before compression.
     *
     * @return bool False when no original is kept for the asset.
     */
    public function revert(Asset $asset): bool
    {
        $marker = $this->marker($asset);

        // A file that was replaced since its compression has nothing to do with the kept original.
        if ($marker === null || (int) ($marker['size'] ?? -1) !== (int) $asset->disk()->size($asset->path())) {
            return false;
        }

        if (! $this->originals->restore($asset)) {
            return false;
        }

        $this->originals->discard((string) $asset->containerHandle(), $asset->path());

        $this->stats->remove($asset, $marker);

        $asset->remove(self::MARKER);
        $asset->saveQuietly();

        $this->refreshImages($asset);

        AssetReverted::dispatch($asset);

        return true;
    }

    /**
     * Whether the asset can be reverted: it was compressed and its original is kept.
     */
    public function canRevert(Asset $asset): bool
    {
        return (bool) ($this->marker($asset)['original'] ?? false);
    }

    /**
     * Forgets what is kept about an asset that was deleted.
     */
    public function forget(Asset $asset): void
    {
        $this->originals->discard((string) $asset->containerHandle(), $asset->path());

        if (($marker = $this->marker($asset)) !== null) {
            $this->stats->remove($asset, $marker);
        }

        $this->finished((string) $asset->containerHandle(), $asset->path());
    }

    /**
     * Has the kept original follow an asset that was moved or renamed.
     */
    public function moved(Asset $asset, string $from): void
    {
        $this->originals->move((string) $asset->containerHandle(), $from, (string) $asset->containerHandle(), $asset->path());
    }

    /**
     * Compresses an image that Glide generated, where Glide stored it.
     *
     * @return int|null The bytes saved, or null when the image was left alone.
     *
     * @throws CompressorException
     */
    public function compressGlideImage(string $path): ?int
    {
        $disk = Glide::cacheDisk();

        if (! $disk->exists($path) || (int) $disk->size($path) < $this->settings->minSize()) {
            return null;
        }

        $stream = $disk->readStream($path);

        if (! is_resource($stream)) {
            return null;
        }

        try {
            $job = $this->compressor->upload(FileInput::fromStream($stream, basename($path)), $this->settings->options());
        } finally {
            if (is_resource($stream)) { // @phpstan-ignore function.alreadyNarrowedType
                fclose($stream);
            }
        }

        $saved = (int) ($job->savedBytes ?? 0);

        if ($saved > 0) {
            $temporary = tempnam(sys_get_temp_dir(), 'compressor');

            if ($temporary === false) {
                throw new \RuntimeException('Could not create a temporary file for the download.');
            }

            try {
                $job->download($temporary);
                $disk->put($path, (string) file_get_contents($temporary));
            } finally {
                @unlink($temporary);
            }
        }

        $this->stats->recordGlide($saved);

        return max(0, $saved);
    }

    /**
     * What the asset records about its compression, or null when it was not compressed.
     *
     * @return array<string, mixed>|null
     */
    public function marker(Asset $asset): ?array
    {
        $marker = $asset->get(self::MARKER);

        return is_array($marker) ? $marker : null;
    }

    /**
     * Compresses an asset in a queued job.
     *
     * @throws FormatConversionNotSupported When the configured options convert to another format.
     */
    public function queue(Asset $asset): PendingDispatch
    {
        $this->settings->options();

        Cache::put($this->queuedKey($asset->containerHandle(), $asset->path()), true, self::QUEUED_SECONDS);

        return CompressAsset::dispatch($asset->containerHandle(), $asset->path());
    }

    /**
     * Whether a job for the asset was queued and has not finished yet.
     */
    public function isQueued(Asset $asset): bool
    {
        return Cache::has($this->queuedKey($asset->containerHandle(), $asset->path()));
    }

    /**
     * Called when the job of an asset ended, whichever way.
     */
    public function finished(string $container, string $path): void
    {
        Cache::forget($this->queuedKey($container, $path));
    }

    protected function queuedKey(string $container, string $path): string
    {
        return 'compressor-statamic:queued:'.hash('sha256', $container.'::'.$path);
    }

    /**
     * Whether the asset was compressed and its file has not changed since.
     */
    public function isCompressed(Asset $asset): bool
    {
        $marker = $asset->get(self::MARKER);

        return is_array($marker) && isset($marker['size']) && (int) $marker['size'] === (int) $asset->size();
    }

    /**
     * The name of the Laravel disk the container of the asset stores its files on.
     */
    protected function diskName(Asset $asset): string
    {
        $container = $asset->container();

        return $container instanceof AssetContainer ? $container->diskHandle() : (string) config('filesystems.default');
    }

    /**
     * What Statamic does when a file is reuploaded: the manipulated images
     * made from the old file are removed, and the presets are made again.
     */
    protected function refreshImages(Asset $asset): void
    {
        Glide::clearAsset($asset);

        if ($asset->isImage() && config('statamic.assets.image_manipulation.generate_presets_on_upload', true)) {
            $this->presets->generate($asset);
        }
    }
}
