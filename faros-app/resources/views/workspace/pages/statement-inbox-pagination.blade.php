@if($pageItems->hasPages())
    <nav class="statement-inbox-pagination" aria-label="Halaman dokumen masuk">
        <span>{{ $pageItems->firstItem() }}–{{ $pageItems->lastItem() }} dari {{ $pageItems->total() }} dokumen</span>
        <div>
            @if(!$pageItems->onFirstPage())
                <a class="control-button" data-premium-nav href="{{ $pageItems->previousPageUrl() }}">Sebelumnya</a>
            @endif
            @if($pageItems->hasMorePages())
                <a class="control-button" data-premium-nav href="{{ $pageItems->nextPageUrl() }}">Berikutnya</a>
            @endif
        </div>
    </nav>
@endif
