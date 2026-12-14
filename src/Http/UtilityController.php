<?php

declare(strict_types=1);

namespace Compressor\Statamic\Http;

use Compressor\Statamic\Exceptions\FormatConversionNotSupported;
use Compressor\Statamic\Library;
use Compressor\Statamic\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The button on the utility page that compresses the assets that are waiting.
 */
class UtilityController
{
    public function __invoke(Request $request, Settings $settings, Library $library): RedirectResponse
    {
        if (! $settings->configured()) {
            return back()->withError(__('compressor-statamic::messages.key_missing'));
        }

        $container = $request->input('container');

        try {
            $result = $library->queue(is_string($container) && $container !== '' ? $container : null);
        } catch (FormatConversionNotSupported $e) {
            return back()->withError($e->getMessage());
        }

        if ($result === null) {
            return back()->withError(__('compressor-statamic::messages.container_missing'));
        }

        return back()->withSuccess(trans_choice('compressor-statamic::messages.queued', $result['queued'], ['count' => $result['queued']]));
    }
}
