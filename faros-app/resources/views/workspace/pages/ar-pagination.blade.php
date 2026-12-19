@if($rows->hasPages())
@php($page = min($rows->currentPage(), $rows->lastPage()))
<nav class="ar-page-links" aria-label="{{ $paginationLabel ?? 'Halaman invoice AR' }}">
@if($page <= 1)<span aria-disabled="true">‹</span>@else<a data-premium-nav href="{{ $rows->url($page - 1) }}" aria-label="Halaman sebelumnya">‹</a>@endif
@foreach(range(max(1,$page-1),min($rows->lastPage(),$page+2)) as $number)<a data-premium-nav href="{{ $rows->url($number) }}" @if($page===$number) aria-current="page" @endif>{{ $number }}</a>@endforeach
@if($page+2<$rows->lastPage())<span>…</span><a data-premium-nav href="{{ $rows->url($rows->lastPage()) }}">{{ $rows->lastPage() }}</a>@endif
@if($page < $rows->lastPage())<a data-premium-nav href="{{ $rows->url($page + 1) }}" aria-label="Halaman berikutnya">›</a>@else<span aria-disabled="true">›</span>@endif
</nav>
@endif
