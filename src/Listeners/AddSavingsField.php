<?php

declare(strict_types=1);

namespace Compressor\Statamic\Listeners;

use Compressor\Statamic\Fieldtypes\Savings as SavingsFieldtype;
use Compressor\Statamic\Savings;
use Compressor\Statamic\Settings;
use Statamic\Assets\Asset;
use Statamic\CP\Column;
use Statamic\Events\AssetContainerBlueprintFound;
use Statamic\Fields\Blueprint;

/**
 * Adds the savings field to the blueprint of every asset container, in
 * memory: the blueprint file of the site is not touched.
 */
class AddSavingsField
{
    public function __construct(protected Settings $settings, protected Savings $savings) {}

    public function handle(AssetContainerBlueprintFound $event): void
    {
        // In the blueprint editor the field would be written to the blueprint file on save.
        if (! $this->settings->showsSavings() || request()->routeIs('statamic.cp.blueprints.*')) {
            return;
        }

        $event->blueprint->ensureField(SavingsFieldtype::HANDLE, [
            'type' => SavingsFieldtype::HANDLE,
            'display' => __('compressor-statamic::messages.savings.label'),
            'listable' => true,
            'sortable' => false,
            'sanitize' => true,
            'html' => '',
        ]);

        if ($event->asset instanceof Asset) {
            $event->blueprint->ensureFieldHasConfig(SavingsFieldtype::HANDLE, [
                'html' => $this->savings->html($event->asset),
            ]);

            return;
        }

        $this->placeAfterSize($event->blueprint);
    }

    /**
     * The asset list puts the columns of the blueprint before its own (file,
     * size, ...). The column belongs next to the size, so the places of the
     * file and the size are taken here, in front of it: the list then fills
     * them in. Without this the column still shows, as the first one.
     */
    protected function placeAfterSize(Blueprint $blueprint): void
    {
        $columns = $blueprint->columns();
        $savings = $columns->pull(SavingsFieldtype::HANDLE);

        if ($savings === null || $columns->has('basename') || $columns->has('size')) {
            $savings === null ?: $columns->put(SavingsFieldtype::HANDLE, $savings);

            return;
        }

        foreach (['basename', 'size'] as $field) {
            $columns->put($field, Column::make($field)->listable(false));
        }

        $columns->put(SavingsFieldtype::HANDLE, $savings);
    }
}
