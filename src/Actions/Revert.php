<?php

declare(strict_types=1);

namespace Compressor\Statamic\Actions;

use Compressor\Statamic\AssetCompressor;
use Compressor\Statamic\ServiceProvider;
use Illuminate\Support\Collection;
use Statamic\Actions\Action;
use Statamic\Assets\Asset;

/**
 * "Revert to original" in the asset browser and the asset editor: puts the
 * file back that was there before compression. Shown for the assets whose
 * original is kept.
 */
class Revert extends Action
{
    /** @var string */
    protected $icon = 'history';

    public static function title(): string
    {
        return __('compressor-statamic::messages.revert.title');
    }

    public function visibleTo(mixed $item): bool
    {
        return $item instanceof Asset && app(AssetCompressor::class)->canRevert($item);
    }

    public function authorize(mixed $user, mixed $asset): bool
    {
        return $user->can(ServiceProvider::PERMISSION) && $user->can('edit', $asset);
    }

    public function buttonText(): string
    {
        return 'compressor-statamic::messages.revert.button';
    }

    public function confirmationText(): string
    {
        return 'compressor-statamic::messages.revert.confirmation';
    }

    /**
     * @param  Collection<int, Asset>  $assets
     * @param  array<string, mixed>  $values
     */
    public function run($assets, $values): string
    {
        $compressor = app(AssetCompressor::class);

        $reverted = $assets->filter(fn (Asset $asset): bool => $compressor->revert($asset))->count();

        return trans_choice('compressor-statamic::messages.revert.done', $reverted, ['count' => $reverted]);
    }
}
