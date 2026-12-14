<?php

declare(strict_types=1);

namespace Compressor\Statamic;

use Compressor\Statamic\Exceptions\FormatConversionNotSupported;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Str;
use Statamic\Assets\Asset;
use Statamic\Contracts\Addons\SettingsRepository;
use Statamic\Facades\Addon;

/**
 * The settings of the addon.
 *
 * They are edited on the settings page of the addon in the control panel.
 * What was never saved there comes from config/statamic/compressor.php,
 * which also holds what the page does not offer: API options beyond the
 * compression level.
 */
class Settings
{
    public const ADDON = 'compressor-app/compressor-statamic';

    /** The kinds of file the API has options for. */
    public const KINDS = ['image', 'video', 'audio', 'document'];

    /** The compression levels of the API, from the best quality to the smallest file. */
    public const LEVELS = ['medium', 'high', 'ultra'];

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
     * Puts the API key saved on the settings page in the configuration the
     * Laravel package reads. Without one, the key of the environment stays.
     */
    public function applyApiKey(): void
    {
        $key = rescue(fn () => Addon::get(self::ADDON)?->settings()->get('api_key'), null, false);

        if (is_string($key) && trim($key) !== '') {
            $this->config->set('compressor.key', trim($key));
            $this->config->set('statamic.compressor.key_from_settings', true);
        }
    }

    /**
     * Whether the key in use was saved on the settings page, not set in the environment.
     */
    public function keyIsFromSettings(): bool
    {
        return (bool) $this->config->get('statamic.compressor.key_from_settings', false);
    }

    /**
     * Whether assets are compressed when they are uploaded.
     */
    public function compressesOnUpload(): bool
    {
        return $this->configured() && $this->onUpload();
    }

    public function onUpload(): bool
    {
        return $this->switch('on_upload', true);
    }

    /**
     * Whether the file is kept as it was before its first compression.
     */
    public function keepsOriginals(): bool
    {
        return $this->switch('keep_originals', true);
    }

    /**
     * The disk the originals are kept on.
     */
    public function originalsDisk(): string
    {
        return (string) ($this->config('originals.disk') ?: 'local');
    }

    /**
     * The path on that disk under which the originals are kept.
     */
    public function originalsPath(): string
    {
        return trim((string) $this->config('originals.path', 'compressor/originals'), '/');
    }

    /**
     * Whether the images Glide generates are compressed.
     */
    public function compressesGlide(): bool
    {
        return $this->configured()
            && $this->switch('glide', false);
    }

    /**
     * Whether the asset list and the asset editor show what compression saved.
     */
    public function showsSavings(): bool
    {
        return (bool) config('statamic.compressor.savings_field', true);
    }

    /**
     * The handles of the only containers that are compressed. Empty: all.
     *
     * @return array<int, string>
     */
    public function onlyContainers(): array
    {
        return $this->strings($this->saved('containers_only', $this->config('containers.only', [])));
    }

    /**
     * The handles of the containers that are left out.
     *
     * @return array<int, string>
     */
    public function exceptContainers(): array
    {
        return $this->strings($this->saved('containers_except', $this->config('containers.except', [])));
    }

    /**
     * Extensions that are never sent, in lower case and without the dot.
     *
     * @return array<int, string>
     */
    public function skippedExtensions(): array
    {
        return array_map(
            fn (string $value): string => strtolower(ltrim($value, '.')),
            $this->strings($this->saved('skip_extensions', $this->config('skip.extensions', []))),
        );
    }

    /**
     * MIME types that are never sent, in lower case: "image/gif" or "video/*".
     *
     * @return array<int, string>
     */
    public function skippedMimeTypes(): array
    {
        return array_map(strtolower(...), $this->strings($this->saved('skip_mime_types', $this->config('skip.mime_types', []))));
    }

    /**
     * Bytes below which a file is left alone.
     */
    public function minSize(): int
    {
        return $this->hasSaved('min_size')
            ? (int) $this->saved('min_size') * 1000
            : (int) $this->config('min_size', 0);
    }

    /**
     * Bytes above which a file is left alone, or null for no limit.
     */
    public function maxSize(): ?int
    {
        if ($this->hasSaved('max_size')) {
            $megabytes = $this->saved('max_size');

            return is_numeric($megabytes) && (int) $megabytes > 0 ? (int) $megabytes * 1_000_000 : null;
        }

        $bytes = $this->config('max_size');

        return is_numeric($bytes) ? (int) $bytes : null;
    }

    /**
     * The compression level chosen for a kind of file, or null for the default of the API.
     */
    public function level(string $kind): ?string
    {
        $level = $this->hasSaved($kind.'_compression')
            ? $this->saved($kind.'_compression')
            : $this->config('options.'.$kind.'.compression');

        return in_array($level, self::LEVELS, true) ? $level : null;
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
        $options = (array) $this->config('options', []);

        foreach ($options as $kind => $settings) {
            if (is_array($settings) && isset($settings['output']['format'])) {
                throw FormatConversionNotSupported::for((string) $kind);
            }
        }

        foreach (self::KINDS as $kind) {
            if ($this->hasSaved($kind.'_compression')) {
                unset($options[$kind]['compression']);
            }

            if (($level = $this->level($kind)) !== null) {
                $options[$kind]['compression'] = $level;
            }
        }

        return array_filter($options, fn (mixed $settings): bool => $settings !== []);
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
        if (! $this->allowsContainer($asset->containerHandle())) {
            return 'container';
        }

        if (in_array(strtolower((string) $asset->extension()), $this->skippedExtensions(), true)) {
            return 'extension';
        }

        if (Str::is($this->skippedMimeTypes(), strtolower((string) $asset->mimeType()))) {
            return 'mime type';
        }

        $size = (int) $asset->size();
        $max = $this->maxSize();

        if ($size < $this->minSize() || ($max !== null && $size > $max)) {
            return 'size';
        }

        return null;
    }

    public function allowsContainer(string $handle): bool
    {
        $only = $this->onlyContainers();

        return ($only === [] || in_array($handle, $only, true))
            && ! in_array($handle, $this->exceptContainers(), true);
    }

    /**
     * The values the settings page starts from: what the configuration file says.
     *
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        $max = $this->config('max_size');

        $defaults = [
            'on_upload' => (bool) $this->config('on_upload', true),
            'keep_originals' => (bool) $this->config('keep_originals', true),
            'glide' => (bool) $this->config('glide', false),
            'containers_only' => $this->strings($this->config('containers.only', [])),
            'containers_except' => $this->strings($this->config('containers.except', [])),
            'skip_extensions' => $this->strings($this->config('skip.extensions', [])),
            'skip_mime_types' => $this->strings($this->config('skip.mime_types', [])),
            'min_size' => (int) round((int) $this->config('min_size', 0) / 1000),
            'max_size' => is_numeric($max) ? (int) ceil((int) $max / 1_000_000) : null,
        ];

        foreach (self::KINDS as $kind) {
            $level = $this->config('options.'.$kind.'.compression');

            $defaults[$kind.'_compression'] = in_array($level, self::LEVELS, true) ? $level : null;
        }

        return $defaults;
    }

    /**
     * What was saved on the settings page, by field, or null when the page
     * was never saved. Statamic leaves empty fields out of what it stores,
     * so a field that is missing here was emptied.
     *
     * @return array<string, mixed>|null
     */
    protected function allSaved(): ?array
    {
        $addon = Addon::get(self::ADDON);

        if ($addon === null || ! $addon->hasSettingsBlueprint()) {
            return null;
        }

        return app(SettingsRepository::class)->find(self::ADDON)?->raw();
    }

    /**
     * Whether the settings page decides this field: it does once it was saved.
     */
    protected function hasSaved(string $key): bool
    {
        return $this->allSaved() !== null;
    }

    /**
     * The value of a field of the settings page, or the default while the
     * page was never saved.
     */
    protected function saved(string $key, mixed $default = null): mixed
    {
        $saved = $this->allSaved();

        return $saved === null ? $default : ($saved[$key] ?? null);
    }

    /**
     * The value of a switch of the settings page. A switch is saved whether
     * it is on or off, so one that is missing was added to the page after
     * it was last saved, and its default applies.
     */
    protected function switch(string $key, bool $default): bool
    {
        $saved = $this->allSaved();

        return filter_var($saved[$key] ?? $this->config($key, $default), FILTER_VALIDATE_BOOL);
    }

    protected function config(string $key, mixed $default = null): mixed
    {
        return $this->config->get('statamic.compressor.'.$key, $default);
    }

    /**
     * @return array<int, string>
     */
    protected function strings(mixed $values): array
    {
        return array_values(array_filter(
            array_map(fn (mixed $value): string => trim((string) $value), (array) $values),
            fn (string $value): bool => $value !== '',
        ));
    }
}
