<form method="post" action="{{ route($module.'.search') }}" role="search">
    @include('workspace.pages.v2.source-fields')
    @php($searchFilters = array_replace($f, ['cutoff' => $cutoff, 'currency' => $currency, 'balance_basis' => $basis]))
    @foreach(\App\Http\WorkspaceDocumentSearch::FILTERS as $field)
        @if(isset($searchFilters[$field]))
            <input type="hidden" name="{{ $field }}" value="{{ $searchFilters[$field] }}">
        @endif
    @endforeach
    <input type="hidden" name="return_tab" value="{{ $tab }}">
    <label class="ar-search-label">
        <span class="ar-sr-only">Cari No Invoice / {{ $partnerLabel }} / Referensi</span>
        <input type="search" name="query" value="{{ old('query', $searchQuery ?? '') }}"
            placeholder="Cari dokumen…" title="Cari No Invoice / {{ $partnerLabel }} / Referensi" maxlength="128">
    </label>
    <button type="submit" class="control-button ar-search-button">Cari</button>
</form>
