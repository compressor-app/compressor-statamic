<ui-widget title="{{ $title }}" icon="shrink" @if ($url) href="{{ $url }}" @endif>
    <div class="px-4 py-3" style="display: grid; gap: 1.5rem; grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr));">
        @foreach ($figures as $figure)
            <div>
                <ui-description text="{{ $figure['label'] }}"></ui-description>
                <div class="mt-1 text-2xl font-semibold {{ $figure['warning'] ? 'text-red-600 dark:text-red-400' : 'text-gray-925 dark:text-white' }}">{{ $figure['value'] }}</div>
                @if ($figure['progress'] !== null)
                    <div class="mt-2">@include('compressor-statamic::bar', ['percent' => $figure['progress']])</div>
                @endif
                <ui-description class="mt-2" text="{{ $figure['description'] }}"></ui-description>
            </div>
        @endforeach
    </div>
</ui-widget>
