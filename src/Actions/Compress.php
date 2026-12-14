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
 * assets. Shown once an API key is set, on assets that are not compressed yet.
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
        return $item instanceof Asset
            && app(Settings::class)->configured()
            && ! app(AssetCompressor::class)->isCompressed($item);
    }

    /**
     * A selection gets the action as long as one of its assets is still to
     * be compressed. A selection of compressed assets gets "Compress again".
     *
     * @param  Collection<int, mixed>  $items
     */
    public function visibleToBulk($items): bool
    {
        return app(Settings::class)->configured()
            && $items->every(fn (mixed $item): bool => $item instanceof Asset)
            && $items->contains(fn (Asset $asset): bool => ! app(AssetCompressor::class)->isCompressed($asset));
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
     * @return array<string, array<string, mixed>>
     */
    protected function fieldItems(): array
    {
        // Only a selection that holds compressed assets has something to compress again.
        $compressed = Collection::wrap($this->items)->contains(
            fn (mixed $item): bool => $item instanceof Asset && app(AssetCompressor::class)->isCompressed($item),
        );

        if (! $compressed) {
            return [];
        }

        return [
            'again' => [
                'display' => __('compressor-statamic::messages.action.again'),
                'instructions' => __('compressor-statamic::messages.action.again_instructions'),
                'type' => 'toggle',
                'default' => false,
            ],
        ];
    }

    /**
     * @param  Collection<int, Asset>  $assets
     * @param  array<string, mixed>  $values
     */
    public function run($assets, $values): string
    {
        $settings = app(Settings::class);
        $compressor = app(AssetCompressor::class);
        $again = filter_var($values['again'] ?? false, FILTER_VALIDATE_BOOL);

        // Refused here, before anything is queued, so that the user sees why.
        $settings->options();

        $queued = $done = $skipped = 0;

        foreach ($assets as $asset) {
            if (! $settings->allows($asset)) {
                $skipped++;
            } elseif (! $again && $compressor->isCompressed($asset)) {
                $done++;
            } else {
                $compressor->queue($asset);
                $queued++;
            }
        }

        return implode(' ', array_filter([
            trans_choice('compressor-statamic::messages.action.queued', $queued, ['count' => $queued]),
            $done > 0 ? trans_choice('compressor-statamic::messages.action.done', $done, ['count' => $done]) : '',
            $skipped > 0 ? trans_choice('compressor-statamic::messages.action.skipped', $skipped, ['count' => $skipped]) : '',
        ]));
    }
}
