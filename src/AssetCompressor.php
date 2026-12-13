<?php

declare(strict_types=1);

namespace Compressor\Statamic;

use Compressor\Exception\CompressorException;
use Compressor\Laravel\CompressedFile;
use Compressor\Laravel\Compressor;
use Compressor\Statamic\Events\AssetCompressed;
use Compressor\Statamic\Exceptions\FormatConversionNotSupported;
use Compressor\Statamic\Jobs\CompressAsset;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Foundation\Bus\PendingDispatch;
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
     * of the job, the bytes saved and the size of the file afterwards.
     */
    public const MARKER = 'compressor';

    public function __construct(
        protected Compressor $compressor,
        protected Settings $settings,
        protected PresetGenerator $presets,
    ) {}

    /**
     * Compresses an asset in place, then updates its meta data, clears its
     * Glide cache and records the result on the asset.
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

        $file = $this->compressor
            ->disk($this->diskName($asset))
            ->compress($path, $this->settings->options());

        $asset->set(self::MARKER, [
            'job' => $file->job->id,
            'saved' => $file->savedBytes(),
            'size' => $asset->disk()->size($path),
        ]);

        // Quietly: nothing about the content changed, and no event may start another compression.
        $asset->saveQuietly();

        if ($file->written) {
            $this->refreshImages($asset);
        }

        AssetCompressed::dispatch($asset, $file);

        return $file;
    }

    /**
     * Compresses an asset in a queued job.
     *
     * @throws FormatConversionNotSupported When the configured options convert to another format.
     */
    public function queue(Asset $asset): PendingDispatch
    {
        $this->settings->options();

        return CompressAsset::dispatch($asset->containerHandle(), $asset->path());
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
