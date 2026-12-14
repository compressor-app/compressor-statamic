<?php

declare(strict_types=1);

namespace Compressor\Statamic\Actions;

use Compressor\Statamic\AssetCompressor;
use Compressor\Statamic\ServiceProvider;
use Compressor\Statamic\Settings;
use Illuminate\Support\Collection;
use Statamic\Actions\Action;
use Statamic\Assets\Asset;

/**
 * "Compress again" in the asset browser, on assets that are compressed
 * already: for after the compression level was changed in the settings.
 */
class CompressAgain extends Action
{
    /** @var string */
    protected $icon = 'shrink';

    public static function title(): string
    {
        return __('compressor-statamic::messages.again.title');
    }

    public function visibleTo(mixed $item): bool
    {
        return $item instanceof Asset
            && app(Settings::class)->configured()
            && app(AssetCompressor::class)->isCompressed($item);
    }

    public function authorize(mixed $user, mixed $asset): bool
    {
        return $user->can(ServiceProvider::PERMISSION) && $user->can('edit', $asset);
    }

    public function buttonText(): string
    {
        return 'compressor-statamic::messages.again.button';
    }

    public function confirmationText(): string
    {
        return 'compressor-statamic::messages.again.confirmation';
    }

    /**
     * @param  Collection<int, Asset>  $assets
     * @param  array<string, mixed>  $values
     */
    public function run($assets, $values): string
    {
        $settings = app(Settings::class);
        $compressor = app(AssetCompressor::class);

        // Refused here, before anything is queued, so that the user sees why.
        $settings->options();

        $queued = $skipped = 0;

        foreach ($assets as $asset) {
            if ($settings->allows($asset)) {
                $compressor->queue($asset);
                $queued++;
            } else {
                $skipped++;
            }
        }

        return implode(' ', array_filter([
            trans_choice('compressor-statamic::messages.action.queued', $queued, ['count' => $queued]),
            $skipped > 0 ? trans_choice('compressor-statamic::messages.action.skipped', $skipped, ['count' => $skipped]) : '',
        ]));
    }
}
