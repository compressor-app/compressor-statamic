<?php

declare(strict_types=1);

namespace Compressor\Statamic;

use Illuminate\Support\Carbon;
use Statamic\Assets\Asset;

/**
 * Says what compression did to one asset, for the asset list and the asset editor.
 */
class Savings
{
    public function __construct(protected AssetCompressor $compressor) {}

    /**
     * One short line for the column of the asset list.
     */
    public function short(Asset $asset): string
    {
        $figures = $this->figures($asset);

        if ($figures === null) {
            return $this->compressor->isQueued($asset)
                ? __('compressor-statamic::messages.savings.queued')
                : __('compressor-statamic::messages.savings.none');
        }

        if ($figures['saved'] <= 0) {
            return __('compressor-statamic::messages.savings.smallest');
        }

        return __('compressor-statamic::messages.savings.short', [
            'percent' => $figures['percent'],
            'saved' => Presenter::size($figures['saved']),
        ]);
    }

    /**
     * The panel of the asset editor, as HTML.
     */
    public function html(Asset $asset): string
    {
        return view('compressor-statamic::savings', [ // @phpstan-ignore argument.type
            'figures' => $this->figures($asset),
            'queued' => $this->compressor->isQueued($asset),
            'canRevert' => $this->compressor->canRevert($asset),
        ])->render();
    }

    /**
     * The sizes before and after, or null for an asset that is not compressed
     * or whose file changed since.
     *
     * @return array{before: int, after: int, saved: int, percent: int, at: string|null}|null
     */
    public function figures(Asset $asset): ?array
    {
        $marker = $this->compressor->marker($asset);

        if ($marker === null || ! $this->compressor->isCompressed($asset)) {
            return null;
        }

        $after = (int) ($marker['size'] ?? 0);
        $saved = max(0, (int) ($marker['saved'] ?? 0));
        $before = (int) ($marker['original_size'] ?? $after + $saved);

        return [
            'before' => $before,
            'after' => $after,
            'saved' => $saved,
            'percent' => Report::percent($saved, $before),
            'at' => isset($marker['at']) ? Carbon::createFromTimestamp((int) $marker['at'])->isoFormat('LL') : null,
        ];
    }
}
