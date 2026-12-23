@props(['name', 'size' => 24])
@php
$paths = [
 'mail'=>'M3 5h18v14H3z m0 0 9 7 9-7',
 'upload'=>'M12 16V3 m-5 5 5-5 5 5 M3 14v7h18v-7',
 'grid'=>'M3 3h18v18H3z M3 9h18 M3 15h18 M9 3v18',
 'check-circle'=>'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0 m-13 0 3 3 5-6',
 'home'=>'m3 10 9-7 9 7 M5 9v12h5v-7h4v7h5V9',
 'credit-card'=>'M3 5h18a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z M2 9h20 M6 15h4',
 'database'=>'M20 6c0 2-4 3-8 3S4 8 4 6s4-3 8-3 8 1 8 3z M4 6v6c0 2 4 3 8 3s8-1 8-3V6 M4 12v6c0 2 4 3 8 3s8-1 8-3v-6',
 'coins'=>'M14 6c0 2-3 3-6 3S2 8 2 6s3-3 6-3 6 1 6 3z M2 6v5c0 2 3 3 6 3 M2 11v5c0 2 3 3 6 3 M22 12c0 2-3 3-6 3s-6-1-6-3 3-3 6-3 6 1 6 3z M10 12v6c0 2 3 3 6 3s6-1 6-3v-6',
 'trend'=>'M3 18 9 12l4 3 8-10 M15 5h6v6',
 'target'=>'M21 11a9 9 0 1 1-8-8 M17 11a5 5 0 1 1-6-4 M12 12l8-9 M17 3h3v3',
 'shield'=>'m12 2 9 4v6c0 5-9 10-9 10S3 17 3 12V6z m-5 10 3 3 6-6',
 'picture'=>'M3 4h18v16H3z M3 17l6-6 5 4 3-3 4 5 M16 8h1',
 'clipboard'=>'M8 4H4v18h16V4h-4 M8 2h8v5H8z m0 11 3 3 5-6',
 'logout'=>'M10 4H4v16h6 M9 12h12 m-4-4 4 4-4 4',
];
@endphp
@if(isset($paths[$name]))
<svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" {{ $attributes }}><path d="{{ $paths[$name] }}"/></svg>
@else
<x-premium-icon :name="$name" :size="$size" {{ $attributes }}/>
@endif
