<div style="display: grid; gap: 1.5rem; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr));">
    @foreach ($figures as $figure)
        <div>
            <ui-description text="{{ $figure['label'] }}"></ui-description>
            <div class="mt-1 text-2xl font-semibold {{ $figure['warning'] ? 'text-red-600 dark:text-red-400' : 'text-gray-925 dark:text-white' }}">{{ $figure['value'] }}</div>
            <ui-description class="mt-1" text="{{ $figure['description'] }}"></ui-description>
        </div>
    @endforeach
</div>
