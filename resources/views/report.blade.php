@php($t = fn (string $key, array $replace = []) => __('compressor-statamic::messages.'.$key, $replace))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $t('report.title') }} · {{ $site }}</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f4f4f5; color: #18181b; font: 15px/1.5 ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; -webkit-font-smoothing: antialiased; }
        main { max-width: 56rem; margin: 2rem auto; padding: 3rem; background: #fff; border-radius: 0.75rem; box-shadow: 0 1px 3px rgb(0 0 0 / 0.08); }
        header { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; margin-bottom: 2.5rem; }
        h1 { margin: 0; font-size: 1.75rem; line-height: 1.2; letter-spacing: -0.01em; }
        h2 { margin: 2.5rem 0 0.75rem; font-size: 1rem; }
        .muted { color: #71717a; }
        .figures { display: grid; grid-template-columns: repeat(4, 1fr); gap: 1rem; }
        .figure { padding: 1rem 1.25rem; border: 1px solid #e4e4e7; border-radius: 0.5rem; }
        .figure strong { display: block; margin-top: 0.25rem; font-size: 1.5rem; line-height: 1.2; }
        table { width: 100%; border-collapse: collapse; font-variant-numeric: tabular-nums; }
        th, td { padding: 0.5rem 0.75rem; border-bottom: 1px solid #e4e4e7; text-align: right; vertical-align: top; }
        th { font-size: 0.75rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; color: #71717a; }
        th:first-child, td:first-child { padding-left: 0; text-align: left; }
        th:last-child, td:last-child { padding-right: 0; }
        td small { display: block; color: #71717a; }
        .saved { font-weight: 600; color: #15803d; }
        .bar { height: 0.375rem; margin-top: 0.4rem; border-radius: 9999px; background: #e4e4e7; overflow: hidden; }
        .bar span { display: block; height: 100%; border-radius: 9999px; background: #16a34a; }
        button { padding: 0.5rem 1rem; border: 1px solid #d4d4d8; border-radius: 0.5rem; background: #fff; font: inherit; font-weight: 500; cursor: pointer; }
        footer { margin-top: 2.5rem; font-size: 0.8125rem; }
        tr { break-inside: avoid; }
        @media (max-width: 40rem) { main { margin: 0; padding: 1.5rem; border-radius: 0; } .figures { grid-template-columns: repeat(2, 1fr); } }
        @media print { body { background: #fff; } main { max-width: none; margin: 0; padding: 0; box-shadow: none; } button { display: none; } }
    </style>
</head>
<body>
<main>
    <header>
        <div>
            <h1>{{ $t('report.title') }}</h1>
            <div class="muted">{{ $site }} · {{ $date }}</div>
        </div>
        <button type="button" onclick="window.print()">{{ $t('report.print') }}</button>
    </header>

    <div class="figures">
        <div class="figure"><span class="muted">{{ $t('utility.saved') }}</span><strong class="saved">{{ $size($totals['saved']) }}</strong></div>
        <div class="figure"><span class="muted">{{ $t('report.smaller') }}</span><strong>{{ $totals['percent'] }}%</strong></div>
        <div class="figure"><span class="muted">{{ $t('report.before') }}</span><strong>{{ $size($totals['before']) }}</strong></div>
        <div class="figure"><span class="muted">{{ $t('report.after') }}</span><strong>{{ $size($totals['after']) }}</strong></div>
    </div>

    <h2>{{ $t('utility.containers') }}</h2>
    <table>
        <thead>
            <tr>
                <th>{{ $t('utility.container') }}</th>
                <th>{{ $t('utility.compressed') }}</th>
                <th>{{ $t('report.before') }}</th>
                <th>{{ $t('report.after') }}</th>
                <th>{{ $t('utility.saved') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($containers as $container)
                <tr>
                    <td>{{ $container['title'] }}<div class="bar"><span style="width: {{ $container['progress'] }}%"></span></div></td>
                    <td>{{ $t('utility.of', ['compressed' => $container['compressed'], 'assets' => $container['assets'] - $container['skipped']]) }}</td>
                    <td>{{ $size($container['before']) }}</td>
                    <td>{{ $size($container['after']) }}</td>
                    <td class="saved">{{ $size($container['saved']) }}<small>{{ $container['percent'] }}%</small></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if ($kinds !== [])
        <h2>{{ $t('report.by_kind') }}</h2>
        <table>
            <thead>
                <tr>
                    <th>{{ $t('report.kind') }}</th>
                    <th>{{ $t('utility.assets') }}</th>
                    <th>{{ $t('report.before') }}</th>
                    <th>{{ $t('report.after') }}</th>
                    <th>{{ $t('utility.saved') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($kinds as $kind)
                    <tr>
                        <td>{{ $kind['label'] }}</td>
                        <td>{{ $kind['assets'] }}</td>
                        <td>{{ $size($kind['before']) }}</td>
                        <td>{{ $size($kind['after']) }}</td>
                        <td class="saved">{{ $size($kind['saved']) }}<small>{{ $kind['percent'] }}%</small></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($largest !== [])
        <h2>{{ $t('report.largest') }}</h2>
        <table>
            <thead>
                <tr>
                    <th>{{ $t('report.asset') }}</th>
                    <th>{{ $t('report.before') }}</th>
                    <th>{{ $t('report.after') }}</th>
                    <th>{{ $t('utility.saved') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($largest as $entry)
                    <tr>
                        <td>{{ $entry['path'] }}<small>{{ $entry['container'] }}</small></td>
                        <td>{{ $size($entry['before']) }}</td>
                        <td>{{ $size($entry['after']) }}</td>
                        <td class="saved">{{ $size($entry['saved']) }}<small>{{ $entry['percent'] }}%</small></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <footer class="muted">
        @if ($extras['glide_images'] > 0)
            {{ trans_choice('compressor-statamic::messages.glide.compressed', $extras['glide_images'], ['count' => $extras['glide_images'], 'size' => $size($extras['glide_saved'])]) }}.
        @endif
        @if ($extras['files'] > 0)
            {{ trans_choice('compressor-statamic::messages.originals.kept', $extras['files'], ['count' => $extras['files'], 'size' => $size($extras['bytes'])]) }}.
        @endif
        {{ $t('report.footer') }}
    </footer>
</main>
</body>
</html>
