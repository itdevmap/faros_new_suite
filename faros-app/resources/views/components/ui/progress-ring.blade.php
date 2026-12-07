@props(['done', 'total', 'label'])
@php $percent=$total > 0 ? (int)round($done/$total*100) : null; @endphp
<span class="v3-ring" role="img" aria-label="{{ $label }}: {{ $done }} dari {{ $total }} dalam fixture" style="--v3-progress:{{ $percent ?? 0 }}%"><b>{{ $percent === null ? '—' : $percent.'%' }}</b></span>
