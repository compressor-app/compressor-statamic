<ui-widget title="{{ $title }}" icon="shrink" @if ($url) href="{{ $url }}" @endif>
    <div class="px-4 py-3">
        @include('compressor-statamic::figures', ['figures' => $figures])
    </div>
</ui-widget>
