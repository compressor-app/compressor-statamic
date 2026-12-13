<?php

declare(strict_types=1);

namespace Compressor\Statamic;

use Compressor\Statamic\Exceptions\FormatConversionNotSupported;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Str;
use Statamic\Assets\Asset;

/**
 * The settings of the addon, read from config/statamic/compressor.php.
 */
class Settings
{
    public function __construct(protected Repository $config) {}

    /**
     * Whether an API key is set. Without one the addon does nothing.
     */
    public function configured(): bool
    {
        $key = $this->config->get('compressor.key');

        return is_string($key) && $key !== '';
    }

    /**
     * Whether assets are compressed when they are uploaded.
     */
    public function compressesOnUpload(): bool
    {
        return $this->configured() && (bool) $this->get('on_upload', true);
    }

    /**
     * The settings of the API every asset is compressed with.
     *
     * @return array<string, mixed>
     *
     * @throws FormatConversionNotSupported When the options convert to another format.
     */
    public function options(): array
    {
        $options = (array) $this->get('options', []);

        foreach ($options as $kind => $settings) {
            if (is_array($settings) && isset($settings['output']['format'])) {
                throw FormatConversionNotSupported::for((string) $kind);
            }
        }

        return $options;
    }

    /**
     * Whether the settings allow this asset to be compressed.
     */
    public function allows(Asset $asset): bool
    {
        return $this->reasonToSkip($asset) === null;
    }

    /**
     * Why the settings leave this asset out, or null when they do not.
     */
    public function reasonToSkip(Asset $asset): ?string
    {
        $container = $asset->containerHandle();
        $only = (array) $this->get('containers.only', []);

        if ($only !== [] && ! in_array($container, $only, true)) {
            return 'container';
        }

        if (in_array($container, (array) $this->get('containers.except', []), true)) {
            return 'container';
        }

        if (in_array(strtolower((string) $asset->extension()), $this->list('skip.extensions'), true)) {
            return 'extension';
        }

        if (Str::is($this->list('skip.mime_types'), strtolower((string) $asset->mimeType()))) {
            return 'mime type';
        }

        $size = (int) $asset->size();
        $max = $this->get('max_size');

        if ($size < (int) $this->get('min_size', 0) || (is_numeric($max) && $size > (int) $max)) {
            return 'size';
        }

        return null;
    }

    /**
     * The settings as they are shown on the utility page.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return (array) $this->config->get('statamic.compressor', []);
    }

    protected function get(string $key, mixed $default = null): mixed
    {
        return $this->config->get('statamic.compressor.'.$key, $default);
    }

    /**
     * A list of extensions or MIME types, in lower case.
     *
     * @return array<int, string>
     */
    protected function list(string $key): array
    {
        return array_values(array_map(
            fn (mixed $value): string => strtolower(ltrim((string) $value, '.')),
            (array) $this->get($key, []),
        ));
    }
}
