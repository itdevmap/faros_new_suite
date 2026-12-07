@if($rows->hasPages())
<nav class="ar-page-links" aria-label="Halaman invoice AR">
@if($rows->onFirstPage())<span aria-disabled="true">‹</span>@else<a data-premium-nav href="{{ $rows->previousPageUrl() }}" aria-label="Halaman sebelumnya">‹</a>@endif
@foreach(range(max(1,$rows->currentPage()-1),min($rows->lastPage(),$rows->currentPage()+2)) as $number)<a data-premium-nav href="{{ $rows->url($number) }}" @if($rows->currentPage()===$number) aria-current="page" @endif>{{ $number }}</a>@endforeach
@if($rows->currentPage()+2<$rows->lastPage())<span>…</span><a data-premium-nav href="{{ $rows->url($rows->lastPage()) }}">{{ $rows->lastPage() }}</a>@endif
@if($rows->hasMorePages())<a data-premium-nav href="{{ $rows->nextPageUrl() }}" aria-label="Halaman berikutnya">›</a>@else<span aria-disabled="true">›</span>@endif
</nav>
@endif
