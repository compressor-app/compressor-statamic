<?php

declare(strict_types=1);

namespace Compressor\Statamic\Http;

use Compressor\Statamic\Exceptions\FormatConversionNotSupported;
use Compressor\Statamic\Library;
use Compressor\Statamic\Originals;
use Compressor\Statamic\Presenter;
use Compressor\Statamic\Report;
use Compressor\Statamic\Settings;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What the utility page can do: compress the assets that are waiting,
 * delete the kept originals, and show or export the savings report.
 */
class UtilityController
{
    /**
     * Queues the assets that are waiting, in one container or in all of them.
     */
    public function compress(Request $request, Settings $settings, Library $library): RedirectResponse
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

    /**
     * Deletes the kept originals. The compressed assets can no longer be reverted.
     */
    public function discardOriginals(Library $library, Originals $originals): RedirectResponse
    {
        $library->forgetOriginals();

        $count = $originals->discardAll();

        return redirect(cp_route('utilities.index').'/compressor')
            ->withSuccess(trans_choice('compressor-statamic::messages.originals.discarded', $count, ['count' => $count]));
    }

    /**
     * The savings report as a page of its own, made to be printed or saved as a PDF.
     */
    public function report(Report $report): ViewContract
    {
        // The view namespace is registered by Statamic when the addon boots, which static analysis cannot see.
        return View::make('compressor-statamic::report', [ // @phpstan-ignore argument.type
            'site' => (string) config('app.name'),
            'date' => now()->isoFormat('LL'),
            'totals' => $report->totals(),
            'containers' => $report->containers(),
            'kinds' => $report->kinds(),
            'largest' => $report->largest(),
            'extras' => $report->extras(),
            'size' => Presenter::size(...),
        ]);
    }

    /**
     * Every compressed asset with what its compression saved, as a CSV file.
     */
    public function csv(Report $report): StreamedResponse
    {
        return response()->streamDownload(function () use ($report): void {
            $output = fopen('php://output', 'wb');

            if ($output === false) {
                return;
            }

            foreach ($report->csv() as $row) {
                fputcsv($output, $row, ',', '"', '');
            }

            fclose($output);
        }, 'compressor-savings-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
