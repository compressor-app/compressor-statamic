@if ($figures === null)
    <p>{{ $queued ? __('compressor-statamic::messages.savings.panel_queued') : __('compressor-statamic::messages.savings.panel_none') }}</p>
@elseif ($figures['saved'] <= 0)
    <p>{{ __('compressor-statamic::messages.savings.panel_smallest') }}</p>
@else
    <p>
        <strong>{{ __('compressor-statamic::messages.savings.panel_percent', ['percent' => $figures['percent']]) }}</strong><br>
        {{ __('compressor-statamic::messages.savings.panel_sizes', [
            'before' => \Compressor\Statamic\Presenter::size($figures['before']),
            'after' => \Compressor\Statamic\Presenter::size($figures['after']),
            'saved' => \Compressor\Statamic\Presenter::size($figures['saved']),
        ]) }}
        @if ($figures['at'])
            <br>{{ __('compressor-statamic::messages.savings.panel_at', ['date' => $figures['at']]) }}
        @endif
    </p>
    @if ($canRevert)
        <p>{{ __('compressor-statamic::messages.savings.panel_revert') }}</p>
    @endif
@endif
