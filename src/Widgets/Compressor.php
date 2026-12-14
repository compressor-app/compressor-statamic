<?php

declare(strict_types=1);

namespace Compressor\Statamic\Widgets;

use Compressor\Statamic\Presenter;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Statamic\Facades\Utility;
use Statamic\Widgets\Widget;

/**
 * The dashboard widget: what compression saved, and what is left of the quota.
 *
 * Added to the dashboard with ['type' => 'compressor'] in the widgets of
 * config/statamic/cp.php.
 */
class Compressor extends Widget
{
    /** @var string */
    protected static $handle = 'compressor';

    /**
     * @return ViewContract
     */
    public function html()
    {
        $utility = Utility::find('compressor');

        // The view namespace is registered by Statamic when the addon boots, which static analysis cannot see.
        return View::make('compressor-statamic::widget', [ // @phpstan-ignore argument.type
            'title' => $this->config('title', 'Compressor'),
            'figures' => app(Presenter::class)->figures(),
            'url' => $utility !== null && Gate::allows('access compressor utility') ? $utility->url() : null,
        ]);
    }
}
