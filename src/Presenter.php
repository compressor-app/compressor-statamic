<?php

declare(strict_types=1);

namespace Compressor\Statamic;

use Illuminate\Support\Carbon;
use Illuminate\Support\Number;

/**
 * Turns the totals and the quota into the figures the control panel shows.
 */
class Presenter
{
    public function __construct(
        protected Settings $settings,
        protected Account $account,
        protected Stats $stats,
    ) {}

    /**
     * The figures, in the order they are shown: label, value, description,
     * whether the figure is a warning, and for a figure that is a share,
     * the percentage its bar is filled to.
     *
     * @param  array{compressed: int, eligible: int}|null  $coverage  How many of the assets that can be compressed are compressed. Counting them means reading every asset, so the dashboard widget leaves it out.
     * @return array<int, array{label: string, value: string, description: string, warning: bool, progress: int|null}>
     */
    public function figures(?array $coverage = null): array
    {
        $totals = $this->stats->totals();
        $percent = Report::percent($totals['saved'], $totals['before']);

        $figures = [[
            'label' => __('compressor-statamic::messages.stats.saved'),
            'value' => self::size($totals['saved']),
            'description' => $totals['assets'] > 0 && $percent > 0
                ? trans_choice('compressor-statamic::messages.stats.saved_percent', $totals['assets'], ['count' => $totals['assets'], 'percent' => $percent])
                : trans_choice('compressor-statamic::messages.stats.saved_description', $totals['assets'], ['count' => $totals['assets']]),
            'warning' => false,
            'progress' => null,
        ]];

        if ($coverage !== null) {
            $figures[] = [
                'label' => __('compressor-statamic::messages.stats.coverage'),
                'value' => (string) Number::percentage($coverage['eligible'] > 0 ? $coverage['compressed'] / $coverage['eligible'] * 100 : 0, 0),
                'description' => __('compressor-statamic::messages.stats.coverage_description', [
                    'compressed' => $coverage['compressed'],
                    'eligible' => $coverage['eligible'],
                ]),
                'warning' => false,
                'progress' => $coverage['eligible'] > 0 ? (int) round($coverage['compressed'] / $coverage['eligible'] * 100) : 0,
            ];
        }

        if (! $this->settings->configured()) {
            return [...$figures, $this->notice('key_missing')];
        }

        $quota = $this->account->quota();

        if ($quota === null) {
            return [...$figures, $this->notice('unavailable')];
        }

        if ($quota === []) {
            return [...$figures, $this->notice('metered', false)];
        }

        $limit = (int) ($quota['limit'] ?? 0);
        $used = (int) ($quota['used'] ?? 0);
        $remaining = (int) ($quota['remaining'] ?? 0);
        $resetsAt = $quota['resets_at'] ?? null;
        $share = $limit > 0 ? min(100, $used / $limit * 100) : 0;

        return [...$figures, [
            'label' => __('compressor-statamic::messages.stats.quota_used'),
            'value' => (string) Number::percentage($share, 0),
            'description' => __('compressor-statamic::messages.stats.quota_used_description', [
                'used' => self::size($used),
                'limit' => self::size($limit),
            ]),
            'warning' => false,
            'progress' => (int) round($share),
        ], [
            'label' => __('compressor-statamic::messages.stats.quota_remaining'),
            'value' => self::size($remaining),
            'description' => match (true) {
                ($quota['period'] ?? 'month') === 'once' => __('compressor-statamic::messages.stats.quota_once'),
                is_numeric($resetsAt) => __('compressor-statamic::messages.stats.quota_resets', [
                    'date' => Carbon::createFromTimestamp((int) $resetsAt)->isoFormat('LL'),
                ]),
                default => __('compressor-statamic::messages.stats.quota_month'),
            },
            'warning' => $remaining <= 0,
            'progress' => null,
        ]];
    }

    /**
     * A number of bytes the way the Compressor dashboard writes it: in
     * decimal units, so that a quota of 200 MB reads "200 MB".
     */
    public static function size(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $value = (float) max(0, $bytes);
        $unit = 0;

        while ($value >= 1000 && $unit < count($units) - 1) {
            $value /= 1000;
            $unit++;
        }

        $number = number_format($value, $unit === 0 ? 0 : 1);

        return (str_ends_with($number, '.0') ? substr($number, 0, -2) : $number).' '.$units[$unit];
    }

    /**
     * @return array{label: string, value: string, description: string, warning: bool, progress: int|null}
     */
    protected function notice(string $key, bool $warning = true): array
    {
        return [
            'label' => __('compressor-statamic::messages.stats.quota_remaining'),
            'value' => __('compressor-statamic::messages.stats.'.$key),
            'description' => __('compressor-statamic::messages.stats.'.$key.'_description'),
            'warning' => $warning,
            'progress' => null,
        ];
    }
}
