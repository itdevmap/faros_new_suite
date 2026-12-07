@props(['name', 'size' => 23])
@php $paths=[
 'mail'=>'M2 5h20v14H2z m0 0 10 8L22 5',
 'upload'=>'M12 17V3 m-5 5 5-5 5 5 M3 15v6h18v-6',
 'scan'=>'M3 8V3h5 M16 3h5v5 M21 16v5h-5 M8 21H3v-5 M7 8h10 M7 12h10 M7 16h7',
 'grid'=>'M3 3h18v18H3z M3 9h18 M3 15h18 M9 3v18 M15 3v18',
 'check-circle'=>'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0 m-14 0 3 3 7-7',
 'download'=>'M12 3v14 m-5-5 5 5 5-5 M3 18v3h18v-3',
]; @endphp
@if(isset($paths[$name]))<svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" {{ $attributes }}><path d="{{ $paths[$name] }}"/></svg>@else<x-ui.icon :name="$name" :size="$size" {{ $attributes }}/>@endif
