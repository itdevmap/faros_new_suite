@php
$choices=collect($choices);
if($kind==='coa'){
    foreach($selected as $selectedKey){
        if(!$choices->contains(fn($choice)=>(string)$choice['value']===(string)$selectedKey)){
            $choices->push(['value'=>$selectedKey,'label'=>$selectedKey,'note'=>'Pilihan tersimpan - metadata COA belum tersedia']);
        }
    }
    $udfReader=app(\App\Services\Closing\ClosingUdf::class);
    $choices=$choices->map(function($choice)use($report,$udfReader){
        $choice['udf']=array_values(array_filter(array_unique(array_map(fn($facts)=>$udfReader->label($facts),$report['catalog'][$choice['value']]['udf']??[]))));
        return $choice;
    });
}
$visibleChoices=$kind==='coa'?$choices->filter(fn($choice,$index)=>$index<100||in_array((string)$choice['value'],array_map('strval',$selected),true)):$choices;
@endphp
<details class="closing-multiselect" data-closing-select="{{ $kind }}">
<summary><span>{{ $title }}</span><strong data-closing-selected-count>{{ count($selected) }} dipilih</strong><span aria-hidden="true">&#8964;</span></summary>
<div class="closing-select-menu">
<label>Cari {{ $title }}<input type="search" data-closing-choice-search placeholder="Kode atau nama {{ $title }}" autocomplete="off"></label>
@if($kind==='company_ids')<button type="button" data-closing-select-all>Pilih semua SBU</button>@endif
@if($kind==='coa')<p class="closing-caption" data-closing-choice-count>Menampilkan {{ $visibleChoices->count() }} dari {{ $choices->count() }} akun. Cari kode atau nama untuk menemukan akun lainnya.</p>@endif
<div class="closing-choices">@forelse($visibleChoices as $choice)<label data-closing-choice><input type="checkbox" name="{{ $kind }}[]" value="{{ $choice['value'] }}" @checked(in_array((string)$choice['value'],array_map('strval',$selected),true))><span>{{ $choice['label'] }}<small>{{ $choice['note'] }}</small>@foreach($choice['udf']??[] as $udfLabel)<small>{{ $udfLabel }}</small>@endforeach</span></label>@empty<p>Master/sumber belum tersedia dalam scope ini.</p>@endforelse</div>
<p data-closing-choice-empty hidden>Tidak ada hasil pencarian.</p>
@if($kind==='coa')<script type="application/json" data-closing-choice-catalog>{!! json_encode($choices->values(),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) !!}</script>@endif
</div></details>
