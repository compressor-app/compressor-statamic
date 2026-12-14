<div role="img" aria-label="{{ $percent }}%" style="height: 0.375rem; border-radius: 9999px; overflow: hidden; background: color-mix(in srgb, currentColor 12%, transparent);{{ isset($width) ? ' width: '.$width.';' : '' }}">
    <div style="height: 100%; width: {{ max(0, min(100, $percent)) }}%; border-radius: 9999px; background: var(--theme-color-primary, #4f46e5);"></div>
</div>
