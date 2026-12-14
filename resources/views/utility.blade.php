@php($t = fn (string $key, array $replace = []) => __('compressor-statamic::messages.'.$key, $replace))

<ui-header title="Compressor" icon="shrink">
    @if ($settingsUrl)
        <ui-button href="{{ $settingsUrl }}" icon="cog" text="{{ $t('utility.settings') }}"></ui-button>
    @endif
    @if ($hasReport)
        <ui-button href="{{ $reportUrl }}" target="_blank" icon="charts-bar-horizontal" text="{{ $t('utility.report') }}"></ui-button>
        <ui-button href="{{ $csvUrl }}" icon="download" text="{{ $t('utility.csv') }}"></ui-button>
    @endif
    @if ($configured && $waiting > 0)
        <form method="POST" action="{{ $compressUrl }}">
            @csrf
            <ui-button type="submit" variant="primary" text="{{ trans_choice('compressor-statamic::messages.utility.compress_all', $waiting, ['count' => $waiting]) }}"></ui-button>
        </form>
    @endif
</ui-header>

<div class="space-y-6">
    @include('compressor-statamic::figures', ['figures' => $figures])

    @foreach ($notices as $notice)
        <ui-alert variant="{{ $notice['variant'] }}" text="{{ $notice['text'] }}"></ui-alert>
    @endforeach

    <ui-panel heading="{{ $t('utility.containers') }}">
        <ui-card>
            @if ($containers === [])
                <div class="p-4"><ui-description text="{{ $t('utility.no_containers') }}"></ui-description></div>
            @else
                <ui-table class="w-full">
                    <ui-table-columns>
                        <ui-table-column>{{ $t('utility.container') }}</ui-table-column>
                        <ui-table-column>{{ $t('utility.compressed') }}</ui-table-column>
                        <ui-table-column class="text-right">{{ $t('utility.queued') }}</ui-table-column>
                        <ui-table-column class="text-right">{{ $t('utility.waiting') }}</ui-table-column>
                        <ui-table-column class="text-right">{{ $t('utility.skipped') }}</ui-table-column>
                        <ui-table-column class="text-right">{{ $t('utility.saved') }}</ui-table-column>
                        <ui-table-column></ui-table-column>
                    </ui-table-columns>
                    <ui-table-rows>
                        @foreach ($containers as $container)
                            <ui-table-row>
                                <ui-table-cell>
                                    {{ $container['title'] }}
                                    @unless ($container['included'])
                                        <ui-badge class="ms-2" size="sm" text="{{ $t('utility.not_included') }}"></ui-badge>
                                    @endunless
                                </ui-table-cell>
                                <ui-table-cell>
                                    <div style="display: flex; align-items: center; gap: 0.75rem;">
                                        @include('compressor-statamic::bar', ['percent' => $container['progress'], 'width' => '6rem'])
                                        <span>{{ $t('utility.of', ['compressed' => $container['compressed'], 'assets' => $container['assets'] - $container['skipped']]) }}</span>
                                    </div>
                                </ui-table-cell>
                                <ui-table-cell class="text-right">{{ $container['queued'] }}</ui-table-cell>
                                <ui-table-cell class="text-right">{{ $container['waiting'] }}</ui-table-cell>
                                <ui-table-cell class="text-right">{{ $container['skipped'] }}</ui-table-cell>
                                <ui-table-cell class="text-right">
                                    @if ($container['saved'] > 0)
                                        {{ $size($container['saved']) }}
                                        <ui-badge class="ms-2" size="sm" color="green" text="{{ $container['percent'] }}%"></ui-badge>
                                    @else
                                        –
                                    @endif
                                </ui-table-cell>
                                <ui-table-cell class="text-right">
                                    @if ($configured && $container['waiting'] > 0)
                                        <form method="POST" action="{{ $compressUrl }}">
                                            @csrf
                                            <input type="hidden" name="container" value="{{ $container['handle'] }}">
                                            <ui-button type="submit" size="sm" text="{{ $t('utility.compress') }}"></ui-button>
                                        </form>
                                    @endif
                                </ui-table-cell>
                            </ui-table-row>
                        @endforeach
                    </ui-table-rows>
                </ui-table>
            @endif
        </ui-card>
    </ui-panel>

    <div style="display: grid; gap: 1.5rem; grid-template-columns: repeat(auto-fit, minmax(24rem, 1fr)); align-items: start;">
        <ui-panel heading="{{ $t('report.by_kind') }}">
            <ui-card>
                @if ($kinds === [])
                    <div class="p-4"><ui-description text="{{ $t('report.nothing') }}"></ui-description></div>
                @else
                    <ui-table class="w-full">
                        <ui-table-columns>
                            <ui-table-column>{{ $t('report.kind') }}</ui-table-column>
                            <ui-table-column class="text-right">{{ $t('utility.assets') }}</ui-table-column>
                            <ui-table-column class="text-right">{{ $t('report.before') }}</ui-table-column>
                            <ui-table-column class="text-right">{{ $t('report.after') }}</ui-table-column>
                            <ui-table-column class="text-right">{{ $t('utility.saved') }}</ui-table-column>
                        </ui-table-columns>
                        <ui-table-rows>
                            @foreach ($kinds as $kind)
                                <ui-table-row>
                                    <ui-table-cell>{{ $kind['label'] }}</ui-table-cell>
                                    <ui-table-cell class="text-right">{{ $kind['assets'] }}</ui-table-cell>
                                    <ui-table-cell class="text-right">{{ $size($kind['before']) }}</ui-table-cell>
                                    <ui-table-cell class="text-right">{{ $size($kind['after']) }}</ui-table-cell>
                                    <ui-table-cell class="text-right"><ui-badge size="sm" color="green" text="{{ $kind['percent'] }}%"></ui-badge></ui-table-cell>
                                </ui-table-row>
                            @endforeach
                        </ui-table-rows>
                    </ui-table>
                @endif
            </ui-card>
        </ui-panel>

        <ui-panel heading="{{ $t('report.recent') }}">
            <ui-card>
                @if ($recent === [])
                    <div class="p-4"><ui-description text="{{ $t('report.nothing') }}"></ui-description></div>
                @else
                    <ui-table class="w-full">
                        <ui-table-columns>
                            <ui-table-column>{{ $t('report.asset') }}</ui-table-column>
                            <ui-table-column class="text-right">{{ $t('report.before') }}</ui-table-column>
                            <ui-table-column class="text-right">{{ $t('report.after') }}</ui-table-column>
                            <ui-table-column class="text-right">{{ $t('utility.saved') }}</ui-table-column>
                        </ui-table-columns>
                        <ui-table-rows>
                            @foreach ($recent as $entry)
                                <ui-table-row>
                                    <ui-table-cell>
                                        <div title="{{ $entry['path'] }}">{{ $entry['name'] }}</div>
                                        <ui-description text="{{ $entry['container'] }}{{ $entry['when'] !== '' ? ' · '.$entry['when'] : '' }}"></ui-description>
                                    </ui-table-cell>
                                    <ui-table-cell class="text-right">{{ $size($entry['before']) }}</ui-table-cell>
                                    <ui-table-cell class="text-right">{{ $size($entry['after']) }}</ui-table-cell>
                                    <ui-table-cell class="text-right"><ui-badge size="sm" color="{{ $entry['percent'] > 0 ? 'green' : 'default' }}" text="{{ $entry['percent'] }}%"></ui-badge></ui-table-cell>
                                </ui-table-row>
                            @endforeach
                        </ui-table-rows>
                    </ui-table>
                @endif
            </ui-card>
        </ui-panel>
    </div>

    <div style="display: grid; gap: 1.5rem; grid-template-columns: repeat(auto-fit, minmax(24rem, 1fr)); align-items: start;">
        <ui-panel heading="{{ $t('originals.heading') }}">
            <ui-card>
                <div class="space-y-3">
                    <div style="display: flex; align-items: center; gap: 0.5rem;">
                        <ui-badge size="sm" color="{{ $extras['keeps'] ? 'green' : 'default' }}" text="{{ $extras['keeps'] ? $t('utility.on') : $t('utility.off') }}"></ui-badge>
                        <span class="font-medium">{{ trans_choice('compressor-statamic::messages.originals.kept', $extras['files'], ['count' => $extras['files'], 'size' => $size($extras['bytes'])]) }}</span>
                    </div>
                    <ui-description text="{{ $extras['keeps'] ? $t('originals.on', ['disk' => $extras['disk']]) : $t('originals.off') }}"></ui-description>
                    @if ($extras['files'] > 0)
                        @if ($confirmDiscard)
                            <ui-alert variant="warning" text="{{ trans_choice('compressor-statamic::messages.originals.confirm', $extras['files'], ['count' => $extras['files']]) }}"></ui-alert>
                            <div style="display: flex; gap: 0.5rem;">
                                <form method="POST" action="{{ $discardUrl }}">
                                    @csrf
                                    <ui-button type="submit" variant="danger" size="sm" text="{{ trans_choice('compressor-statamic::messages.originals.confirm_button', $extras['files'], ['count' => $extras['files']]) }}"></ui-button>
                                </form>
                                <ui-button href="{{ $pageUrl }}" size="sm" text="{{ $t('originals.cancel') }}"></ui-button>
                            </div>
                        @else
                            <ui-button href="{{ $pageUrl }}?discard=1" size="sm" icon="trash" text="{{ $t('originals.discard') }}"></ui-button>
                        @endif
                    @endif
                </div>
            </ui-card>
        </ui-panel>

        <ui-panel heading="{{ $t('glide.heading') }}">
            <ui-card>
                <div class="space-y-3">
                    <div style="display: flex; align-items: center; gap: 0.5rem;">
                        <ui-badge size="sm" color="{{ $extras['glide'] ? 'green' : 'default' }}" text="{{ $extras['glide'] ? $t('utility.on') : $t('utility.off') }}"></ui-badge>
                        <span class="font-medium">{{ trans_choice('compressor-statamic::messages.glide.compressed', $extras['glide_images'], ['count' => $extras['glide_images'], 'size' => $size($extras['glide_saved'])]) }}</span>
                    </div>
                    <ui-description text="{{ $extras['glide'] ? $t('glide.on') : $t('glide.off') }}"></ui-description>
                </div>
            </ui-card>
        </ui-panel>
    </div>
</div>
