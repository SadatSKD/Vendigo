@props(['name', 'class' => 'h-4 w-4'])
@php
    // One compact stroke icon set keeps role navigation and empty states consistent.
    $paths = [
        'overview' => 'M3 3h8v8H3z M13 3h8v5h-8z M13 10h8v11h-8z M3 13h8v8H3z',
        'fleet' => 'M3 7h18 M5 7V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2z M8 12h2m4 0h2M8 16h2m4 0h2',
        'machine' => 'M5 2h14a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2z M7 6h10v8H7z M8 18h.01M16 18h.01',
        'products' => 'M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z M3 7.5l9 4.5 9-4.5 M12 12v9',
        'alerts' => 'M12 3 2 21h20L12 3z M12 9v5m0 3h.01',
        'restock' => 'M3 6h12v10H3z M15 9h3l3 3v4h-6z M6 19a2 2 0 1 0 4 0 2 2 0 0 0-4 0z M16 19a2 2 0 1 0 4 0 2 2 0 0 0-4 0z',
        'transactions' => 'M6 3h12v18l-3-2-3 2-3-2-3 2V3z M9 8h6M9 12h6',
        'profile' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8z M4 21a8 8 0 0 1 16 0',
        'search' => 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16z m6-2 4 4',
        'plus' => 'M12 5v14M5 12h14',
        'arrow' => 'M5 12h14m-6-6 6 6-6 6',
        'photo' => 'M4 4h16v16H4z M8.5 9a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3z M4 16l5-5 3 3 2-2 6 6',
    ];
@endphp
<svg {{ $attributes->merge(['class' => $class]) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    <path d="{{ $paths[$name] ?? $paths['products'] }}" />
</svg>
