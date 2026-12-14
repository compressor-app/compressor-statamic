<ui-header title="Compressor" icon="shrink">
    @if ($settingsUrl)
        <ui-button href="{{ $settingsUrl }}" icon="cog" text="{{ __('compressor-statamic::messages.utility.settings') }}"></ui-button>
    @endif
    @if ($configured && $waiting > 0)
        <form method="POST" action="{{ $compressUrl }}">
            @csrf
            <ui-button type="submit" variant="primary" text="{{ __('compressor-statamic::messages.utility.compress_all') }}"></ui-button>
        </form>
    @endif
</ui-header>

<div class="space-y-6">
    <ui-card>
        @include('compressor-statamic::figures', ['figures' => $figures])
    </ui-card>

    @foreach ($notices as $notice)
        <ui-alert variant="{{ $notice['variant'] }}" text="{{ $notice['text'] }}"></ui-alert>
    @endforeach

    <ui-panel heading="{{ __('compressor-statamic::messages.utility.containers') }}">
        <ui-card>
            @if ($containers === [])
                <div class="p-4"><ui-description text="{{ __('compressor-statamic::messages.utility.no_containers') }}"></ui-description></div>
            @else
                <ui-table class="w-full">
                    <ui-table-columns>
                        <ui-table-column>{{ __('compressor-statamic::messages.utility.container') }}</ui-table-column>
                        <ui-table-column class="text-right">{{ __('compressor-statamic::messages.utility.assets') }}</ui-table-column>
                        <ui-table-column class="text-right">{{ __('compressor-statamic::messages.utility.compressed') }}</ui-table-column>
                        <ui-table-column class="text-right">{{ __('compressor-statamic::messages.utility.queued') }}</ui-table-column>
                        <ui-table-column class="text-right">{{ __('compressor-statamic::messages.utility.waiting') }}</ui-table-column>
                        <ui-table-column class="text-right">{{ __('compressor-statamic::messages.utility.skipped') }}</ui-table-column>
                        <ui-table-column></ui-table-column>
                    </ui-table-columns>
                    <ui-table-rows>
                        @foreach ($containers as $container)
                            <ui-table-row>
                                <ui-table-cell>
                                    {{ $container['title'] }}
                                    @unless ($container['included'])
                                        <ui-badge class="ms-2" size="sm" text="{{ __('compressor-statamic::messages.utility.not_included') }}"></ui-badge>
                                    @endunless
                                </ui-table-cell>
                                <ui-table-cell class="text-right">{{ $container['assets'] }}</ui-table-cell>
                                <ui-table-cell class="text-right">{{ $container['compressed'] }}</ui-table-cell>
                                <ui-table-cell class="text-right">{{ $container['queued'] }}</ui-table-cell>
                                <ui-table-cell class="text-right">{{ $container['waiting'] }}</ui-table-cell>
                                <ui-table-cell class="text-right">{{ $container['skipped'] }}</ui-table-cell>
                                <ui-table-cell class="text-right">
                                    @if ($configured && $container['waiting'] > 0)
                                        <form method="POST" action="{{ $compressUrl }}">
                                            @csrf
                                            <input type="hidden" name="container" value="{{ $container['handle'] }}">
                                            <ui-button type="submit" size="sm" text="{{ __('compressor-statamic::messages.utility.compress') }}"></ui-button>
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
</div>
