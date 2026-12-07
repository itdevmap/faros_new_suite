@props(['name', 'size' => 20])
@php
$paths = [
 'dashboard'=>'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
 'bank'=>'m3 8 9-5 9 5 M4 9h16 M6 10v8 M10 10v8 M14 10v8 M18 10v8 M3 21h18 M4 18h16',
 'statement'=>'M5 3h14v18H5z M8 7h8 M8 11h8 M8 15h5',
 'ar'=>'M4 17h5l9-10 M12 7h6v6 M4 4h4 M4 4v4',
 'ap'=>'M4 7h5l9 10 M12 17h6v-6 M4 20h4 M4 20v-4',
 'layers'=>'m3 7 9-4 9 4-9 4z M3 12l9 4 9-4 M3 17l9 4 9-4',
 'sync'=>'M20 8a8 8 0 0 0-14-3L3 8 M3 3v5h5 M4 16a8 8 0 0 0 14 3l3-3 M16 16h5v5',
 'users'=>'M3 20v-2a5 5 0 0 1 10 0v2 M16 14a5 5 0 0 1 5 5 M11 6a3 3 0 1 1-6 0 3 3 0 0 1 6 0 M16 3a3 3 0 0 1 0 6',
 'chart'=>'M4 20V10h3v10 M10 20V5h3v15 M16 20V2h3v18',
 'check'=>'m5 12 4 4L19 6',
 'clock'=>'M12 8v5l3 2 M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0',
 'alert'=>'m12 3 10 18H2z M12 9v5 M12 17v1',
 'search'=>'M16 16l5 5 M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0',
 'chevron'=>'m9 5 7 7-7 7',
 'down'=>'m6 9 6 6 6-6',
 'calendar'=>'M4 5h16v16H4z M4 10h16 M8 2v6 M16 2v6 M8 14h2 M14 14h2 M8 18h2',
 'bell'=>'M5 17h14l-2-3V9a5 5 0 0 0-10 0v5z M10 21h4',
 'filter'=>'M3 4h18l-7 8v7l-4 2v-9z',
 'save'=>'M4 3h14l3 3v15H3V3z M7 3v6h10V3 M7 21v-8h10v8',
 'info'=>'M12 11v6 M12 7v1 M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0',
 'flag'=>'M5 22V3 M5 4h13l-3 4 3 4H5',
 'link'=>'m9 15 6-6 M7 17H5a4 4 0 0 1 0-8h4 M15 7h4a4 4 0 0 1 0 8h-4',
 'arrow'=>'M4 12h16 M14 6l6 6-6 6',
 'menu'=>'M3 6h18 M3 12h18 M3 18h18',
 'close'=>'m5 5 14 14 M19 5 5 19',
 'empty'=>'M4 6h16v14H4z M4 12h5l2 3h2l2-3h5',
];
@endphp
<svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" {{ $attributes }}><path d="{{ $paths[$name] ?? $paths['statement'] }}"/></svg>
