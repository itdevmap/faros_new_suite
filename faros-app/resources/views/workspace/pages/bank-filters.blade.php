@unless(($embeddedBankGl ?? false) || ($embeddedBankContext ?? false))
<details class="canonical-source-filters"><summary>{{ ($bankContextOnly ?? false) ? 'Rekening & snapshot' : 'Filter mutasi & bukti' }} <span>{{ $account?->bank_code??'Pilih rekening' }} &middot; {{ $tab === 'Matching' ? $start.' s.d. '.$cutoff : $cutoff }}</span></summary>
@endunless
<form method="get" class="control-filter"><input type="hidden" name="mode" value="operational"><input type="hidden" name="tab" value="{{ $tab }}"><label>Rekening<select name="account_id"><option value="">Pilih rekening</option>@foreach($accounts as $a)<option value="{{ $a->id }}" @selected($account?->id===$a->id)>{{ $a->bank_code }} · ••••{{ $a->last_six }} · {{ $a->currency_code }} · #{{ $a->company_id }}</option>@endforeach</select></label><label>Snapshot SAP<select name="snapshot_id"><option value="">Pilih snapshot otomatis</option>@foreach($snapshots as $s)<option value="{{ $s->id }}" @selected($tab === 'Matching' ? request('snapshot_id') === $s->id : $snapshot?->id === $s->id)>#{{ substr($s->id,0,8) }} · {{ $s->period_start }} — {{ $s->period_end }}</option>@endforeach</select></label>@if($tab==='Matching')
@foreach(['period_start','period_end','cutoff'] as $periodField)
    @if(request()->filled($periodField))
        <input type="hidden" name="{{ $periodField }}" value="{{ request($periodField) }}">
    @endif
@endforeach
<input type="hidden" name="matching_status" value="{{ request('matching_status') }}">
@elseif($embeddedBankGl ?? false)
    @foreach(($bankGlRange ?? null) ? ['period_start' => $bankGlRange[0], 'period_end' => $bankGlRange[1]] : [] as $name => $value)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach
@else
<label>Cut-off<input type="date" name="cutoff" value="{{ $cutoff }}" required></label>
@endif
@unless($embeddedBankGl ?? false)
    @if($bankContextOnly ?? false)
        @if(request()->filled('q'))<input type="hidden" name="q" value="{{ request('q') }}">@endif
    @else
        <label>ID bank<input name="q" maxlength="64" value="{{ request('q') }}" placeholder="Awalan ID transaksi"></label>
    @endif
@endunless
<button type="submit" class="control-button control-primary">Terapkan</button></form>

@unless(($embeddedBankGl ?? false) || ($embeddedBankContext ?? false))
@unless($bankContextOnly ?? false)
<p class="ops-note">GL bank adalah satu-satunya sumber alokasi SAP. Payment dan invoice menjadi bukti pendukung, sehingga payment + jurnal tidak dihitung dua kali. Tidak ada create/update/delete dokumen SAP.</p>
@endunless
</details>
@endunless
