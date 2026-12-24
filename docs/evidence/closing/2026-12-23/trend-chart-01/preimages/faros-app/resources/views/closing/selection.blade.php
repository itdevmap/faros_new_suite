@php
// Preserve submitted choices while the new source proof/catalog is preparing.
// These escaped placeholders carry no verified name, balance or authorization.
if ($kind === 'coa') {
    $choices = collect($choices);
    foreach ($selected as $selectedKey) {
        if (! $choices->contains(fn($choice) => (string)$choice['value'] === (string)$selectedKey)) {
            $choices->push(['value' => $selectedKey, 'label' => $selectedKey, 'note' => 'Pilihan tersimpan · metadata COA belum tersedia']);
        }
    }
}
@endphp
<details class="closing-multiselect" data-closing-select="{{ $kind }}"><summary><span>{{ $title }}</span><strong data-closing-selected-count>{{ count($selected) }} dipilih</strong><span aria-hidden="true">⌄</span></summary><div class="closing-select-menu"><label>Cari {{ $title }}<input type="search" data-closing-choice-search placeholder="Kode atau nama {{ $title }}" autocomplete="off"></label>@if($kind==='company_ids')<button type="button" data-closing-select-all>Pilih semua SBU</button>@endif<div class="closing-choices">@forelse($choices as $choice)<label data-closing-choice><input type="checkbox" name="{{ $kind }}[]" value="{{ $choice['value'] }}" @checked(in_array((string)$choice['value'],array_map('strval',$selected),true))><span>{{ $choice['label'] }}<small>{{ $choice['note'] }}</small>@if($kind==='coa'&&isset($report['catalog'][$choice['value']]))@foreach(array_unique(array_map(fn($facts)=>app(\App\Services\Closing\ClosingUdf::class)->label($facts),$report['catalog'][$choice['value']]['udf']??[])) as $udfLabel)@if($udfLabel)<small>{{ $udfLabel }}</small>@endif @endforeach @endif</span></label>@empty<p>Master/sumber belum tersedia dalam scope ini.</p>@endforelse</div><p data-closing-choice-empty hidden>Tidak ada hasil pencarian.</p></div></details>
