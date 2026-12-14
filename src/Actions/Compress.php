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
 * "Compress" in the asset browser: queues the compression of the selected
 * assets. Shown once an API key is set.
 */
class Compress extends Action
{
    /** @var string */
    protected $icon = 'shrink';

    public static function title(): string
    {
        return __('compressor-statamic::messages.action.title');
    }

    public function visibleTo(mixed $item): bool
    {
        return $item instanceof Asset && app(Settings::class)->configured();
    }

    public function authorize(mixed $user, mixed $asset): bool
    {
        return $user->can(ServiceProvider::PERMISSION) && $user->can('edit', $asset);
    }

    public function buttonText(): string
    {
        return 'compressor-statamic::messages.action.button';
    }

    public function confirmationText(): string
    {
        return 'compressor-statamic::messages.action.confirmation';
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

        $allowed = $assets->filter(fn (Asset $asset): bool => $settings->allows($asset));

        $allowed->each(fn (Asset $asset) => $compressor->queue($asset));

        $queued = $allowed->count();
        $skipped = $assets->count() - $queued;

        return trim(
            trans_choice('compressor-statamic::messages.action.queued', $queued, ['count' => $queued])
            .' '.($skipped > 0 ? trans_choice('compressor-statamic::messages.action.skipped', $skipped, ['count' => $skipped]) : '')
        );
    }
}
