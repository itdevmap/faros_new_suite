@extends('layouts.bank-workspace')

@section('bank-content')
@if($bankDeferred ?? false)
@include('workspace.pages.bank-loading')
@else
@if(($periodCoverageWarning ?? false) && $tab !== 'Matching')
<p class="control-feedback" role="status">Snapshot SAP belum mencakup seluruh rentang. Daftar mengikuti tanggal yang dipilih dan cakupan snapshot yang tersedia.</p>
@endif
@if($tab === 'Matching')
    @include('workspace.pages.bank-summary')
@endif
@if($bankPeriodDefaulted ?? false)
<details class="canonical-source-filters bank-period-note">
    <summary>Periode awal mengikuti mutasi bank yang tersedia</summary>
    <p class="control-caption">Snapshot SAP mencakup {{ $snapshot->period_start }} sampai {{ $snapshot->period_end }}. Pilih snapshot melalui {{ ($workbench ?? null) ? 'Rekening & snapshot' : 'Filter mutasi & bukti' }}.</p>
</details>
@endif
@if($tab==='Matching' && $transactions->total()===0 && ($bankPeriodAlternative ?? null) && $bankPeriodAlternative->id!==$snapshot?->id)
<p class="control-feedback" role="status">Tidak ada mutasi bank pada periode snapshot terpilih. Data periode lain masih tersedia.
<a class="control-button" data-premium-nav href="{{ route('workspace.show',['module'=>'bank','mode'=>'operational','tab'=>'Matching','environment'=>$environment,'account_id'=>$account->id,'snapshot_id'=>$bankPeriodAlternative->id,'cutoff'=>$bankPeriodAlternative->period_end]) }}">Tampilkan periode mutasi tersedia</a></p>
@endif

@if(str_starts_with($snapshot?->company_db??'','SYNTHETIC_'))<p class="control-feedback" role="note"><strong>SKENARIO SINTETIS TESTING</strong> · Bukti kontrak uji lokal, bukan SAP atau bank live.</p>@endif
@unless(in_array($tab, ['Matching', 'Bank-to-GL'], true))@include('workspace.pages.bank-filters')@endunless

@if($tab==='Bank-to-GL')
<link rel="stylesheet" href="{{ asset('css/bank-gl-analysis.css') }}?v={{ filemtime(public_path('css/bank-gl-analysis.css')) }}">
<div class="bank-gl-workspace">
    @include('workspace.pages.bank-gl-controls')
    @include('workspace.pages.bank-gl-analysis')
    @include('workspace.pages.bank-transfer', ['evidence' => isset($bankGlRange[1]) && $bankGlRange[1] !== $cutoff ? null : $evidence])
</div>
@elseif($tab==='Matching')
@if($workbench ?? null)
@include('workspace.pages.bank-workbench')
@else
@if(!$account || !$snapshot)
<p class="control-caption" role="status">Matching memerlukan rekening terpetakan, snapshot SAP dan statement approved. <a class="control-link" data-premium-nav href="{{ route('workspace.show',['module'=>'statements']) }}">Buka Dokumen Bank</a></p>
@endif
<div class="canonical-bank-grid bank-legacy-matching" data-canonical-workspace="bank-matching">
<x-ui.card title="Daftar Mutasi Bank" icon="bank">@include('workspace.pages.bank-filters')<p class="control-caption">{{ $transactions->total() }} mutasi dalam filter terpilih.</p><div class="control-scroll workspace-compact-scroll" role="region" aria-label="Daftar mutasi bank" tabindex="0"><table data-bank-transactions><thead><tr><th>Tanggal / Referensi</th><th>Deskripsi Mutasi</th><th>Nominal / Dialokasikan</th></tr></thead><tbody>@forelse($transactions as $tx)<tr @if($selected?->id===$tx->id) class="canonical-selected-row" aria-selected="true" @endif><td>{{ $tx->transaction_date }}<small>{{ $tx->reference?:'Tanpa referensi' }}</small></td><td><a data-premium-nav class="control-link" href="{{ request()->fullUrlWithQuery(['bank_transaction_id'=>$tx->id]) }}">{{ $tx->description }}</a></td><td><strong><span class="faros-amount">{{ $tx->currency_code }} {{ app(\App\Support\OperationalDashboard::class)->money(\App\Support\Decimal::sub($tx->credit_amount,$tx->debit_amount),'') }}</span></strong><small>Dialokasikan {{ $consumedAmounts[$tx->id]??'Belum tersedia' }}</small></td></tr>@empty<tr><td colspan="3" class="ops-empty">Belum ada mutasi approved dalam periode dan scope ini.</td></tr>@endforelse</tbody></table></div><div class="control-pagination">{{ $transactions->links() }}</div></x-ui.card>
<div class="canonical-detail-stack"><x-ui.card title="Matching Candidates · SAP GL" icon="layers"><section class="canonical-selected-bank"><span><strong>Detail Mutasi Bank</strong><small>{{ $selected?->transaction_date??'Pilih mutasi' }} &middot; {{ $selected?->reference??'Referensi belum tersedia' }}</small></span><strong><span class="faros-amount">{{ $selected?app(\App\Support\OperationalDashboard::class)->money(\App\Support\Decimal::sub($selected->credit_amount,$selected->debit_amount),$selected->currency_code):'Belum tersedia' }}</span></strong></section><p class="control-caption">Skor menunjukkan kecocokan nominal, tanggal, referensi; bukan probabilitas atau approval.</p><div class="control-scroll workspace-compact-scroll" role="region" aria-label="Kandidat SAP GL" tabindex="0"><table><thead><tr><th>Jurnal / Tanggal</th><th>Nominal / Tersedia</th><th>Confidence</th></tr></thead><tbody>@forelse($candidates as $candidate)<tr><td><strong>{{ $candidate['key'] }}</strong><button type="button" class="control-button" data-use-bank-candidate data-bank-id="{{ $selected?->id }}" data-gl-key="{{ $candidate['key'] }}" data-amount="{{ $candidate['suggested_amount'] }}" @disabled(\App\Support\Decimal::cmp($candidate['suggested_amount'],'0')<=0)>Gunakan</button><small>{{ $candidate['date'] }} · {{ $candidate['reference'] }}</small></td><td><span class="faros-amount">{{ $candidate['amount'] }}</span><small>Sisa {{ $candidate['remaining'] }}</small></td><td><span class="control-pill">{{ $candidate['confidence']['score'] }} / 100</span><small>{{ implode(' · ',$candidate['confidence']['reasons'])?:'Belum ada sinyal tambahan' }}</small></td></tr>@empty<tr><td colspan="3" class="ops-empty">Tidak ada kandidat berbukti. Pilih mutasi dan snapshot lengkap dengan mapping bank GL/currency.</td></tr>@endforelse</tbody></table></div><div class="control-pagination">{{ $candidates->links() }}</div>
<details class="ops-details"><summary>SAP Documents & Multiple Invoice Context</summary>@forelse(array_slice($context['payments']??[],0,20) as $payment)<p>#{{ \App\Support\SapDocumentNumbers::label($payment['DocNum'] ?? null) }} · {{ $payment['DocDate'] }} · {{ $payment['DocCurrency']??'Currency belum terbukti' }}</p><ul>@foreach($payment['PaymentInvoices']??[] as $allocation)<li>Invoice #{{ \App\Support\SapDocumentNumbers::paymentLink($context['document_numbers'] ?? [], $allocation) }} · {{ $allocation['InvoiceType']??'tipe belum tersedia' }} · {{ $allocation['SumApplied']??'nilai belum tersedia' }}</li>@endforeach</ul>@empty<p class="ops-empty">Snapshot tidak memuat payment pendukung. Alokasi uang tetap menggunakan baris jurnal bank saja.</p>@endforelse</details></x-ui.card>
<x-ui.card title="Allocation & Remaining Difference" icon="check"><p class="ops-note">Satu atau beberapa mutasi dapat dialokasikan ke beberapa baris jurnal. Isi nominal positif yang sama arah, dalam currency rekening.</p>
<form method="post" action="{{ route('bank.create') }}" data-pending-form data-bank-allocation-form>@csrf<input type="hidden" name="kind" value="matching"><input type="hidden" name="bank_account_id" value="{{ $account?->id }}"><input type="hidden" name="sap_snapshot_id" value="{{ $snapshot?->id }}"><input type="hidden" name="cutoff" value="{{ $cutoff }}"><input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}"><div data-allocation-rows>
@for($position=0;$position<1;$position++)<div class="ops-allocation-row"><label>Transaksi bank<select name="allocations[{{ $position }}][bank_transaction_id]"><option value="">Pilih mutasi</option>@foreach($transactions as $tx)<option value="{{ $tx->id }}" data-remaining="{{ isset($consumedAmounts[$tx->id])?\App\Support\Decimal::sub(\App\Support\Decimal::abs(\App\Support\Decimal::sub($tx->credit_amount,$tx->debit_amount)),$consumedAmounts[$tx->id]):'' }}" @selected($position===0&&$selected?->id===$tx->id)>{{ $tx->transaction_date }} · {{ $tx->reference }} · #{{ substr($tx->id,0,8) }}</option>@endforeach</select></label><label>Baris jurnal<input name="allocations[{{ $position }}][gl_key]" placeholder="Contoh 123:0" maxlength="140"></label><label>Nominal<input name="allocations[{{ $position }}][amount]" inputmode="decimal" placeholder="1234.0000" pattern="[0-9]+(\.[0-9]{1,4})?"></label><button type="button" class="control-button" data-remove-allocation aria-label="Hapus baris alokasi">Hapus</button></div>@endfor
</div><div class="canonical-allocation-summary" aria-live="polite"><span>Total alokasi<strong data-allocation-total>0.0000</strong></span><span>Sisa mutasi terpilih<strong data-allocation-remaining>Belum tersedia</strong></span></div><p class="control-caption" data-allocation-validation>Pratinjau alokasi; kapasitas diperiksa ulang oleh server.</p><button type="reset" class="control-button">Reset Pilihan</button><button class="control-button" type="button" data-add-allocation>Tambah Alokasi</button><button class="control-button control-primary" type="submit" @disabled(!$evidence||!$abilities['create']||$transactions->isEmpty()) data-pending-label="Memvalidasi kapasitas…">Simpan Alokasi</button></form><p class="control-caption">Alokasi memerlukan review dan persetujuan. Kapasitas alokasi FAROS diperiksa ulang pada setiap tahap. Sisa positif tetap partial; nol pada bank tidak melunasi AR/AP.</p></x-ui.card>
</div>

</div>
@endif
@elseif($tab==='Selisih & Issue')
<x-ui.card title="Daftar Isu" icon="alert"><p class="ops-empty">Antrean isu belum diaktifkan untuk workspace ini.</p></x-ui.card>
@else
<x-ui.card title="Laporan Rekonsiliasi" icon="report">
    <p class="control-caption">Hasil mengikuti rekening, sumber, mata uang dan cut-off terpilih.</p>
    @php($reportCompanies = app(\App\Services\Reporting\ReportRegistry::class)->companyIds(auth()->user(), 'bank'))
    @if($reportCompanies && (!$account || in_array($account->company_id, $reportCompanies, true)))
        <a class="control-button" data-premium-nav href="{{ route('reports.index', array_filter(['kind' => 'bank', 'cutoff' => $cutoff, 'period_start' => request()->query('period_start') ?? $snapshot?->period_start ?? substr($cutoff, 0, 7).'-01', 'period_end' => $cutoff, 'company_ids' => $account ? [$account->company_id] : null, 'bank_account_id' => $account?->id, 'source_id' => $account?->sap_data_source_id, 'currency' => $account?->currency_code])) }}">Buka Laporan Bank dan Ekspor</a>
    @endif
</x-ui.card>
@endif
@if($tab !== 'Matching')
@include('workspace.pages.v2.batch-form')
@php($manualBatchEvidence = $case && isset($case->payload['manual_allocations']) && config('v2.batch_actions'))
@if($case && (!$manualBatchEvidence || request()->boolean('case_evidence')) && (!($workbench['labels'][$selected->id]['processed_automatically'] ?? false) || request()->boolean('case_evidence')))<x-ui.card :title="$manualBatchEvidence ? 'Bukti Alokasi Manual' : 'Review & Approval Actions'" icon="shield" id="bank-review-approval"><p><strong>Kasus #{{ substr($case->id,0,8) }}</strong> · {{ $case->status === 'draft' ? 'Perlu review' : \App\Support\OperationMessage::status($case->status) }} · versi {{ $case->version }} · hasil {{ $case->payload['result'] }}</p>@if($case->payload['kind']==='matching')<div class="control-scroll"><table><thead><tr><th>Transaksi Bank</th><th>Baris GL</th><th>Nominal</th></tr></thead><tbody>@foreach($case->payload['allocations'] as $allocation)<tr><td>{{ $allocation['bank_transaction_id'] }}</td><td>{{ $allocation['gl_key'] }}</td><td><span class="faros-amount">{{ isset($allocation['bank_amount']) && \App\Support\Decimal::cmp($case->payload['gl_evidence'][$allocation['gl_key']]['signed'], '0') < 0 ? \App\Support\Decimal::sub('0', $allocation['amount']) : $allocation['amount'] }}</span></td></tr>@endforeach</tbody></table></div>@endif
@include('workspace.pages.bank-manual-allocation-evidence')
@if($case->payload['kind'] === 'reversal')
<p>Permintaan pembalikan alokasi #{{ substr($case->payload['original_snapshot_id'], 0, 8) }}. {{ $case->payload['reason'] }}</p>
@elseif($case->status === 'approved' && $case->payload['kind'] === 'matching' && $case->payload['result'] !== 'bank_manual_difference' && $abilities['create'])
@php($approved = \App\Models\ReconciliationSnapshot::where('reconciliation_case_id', $case->id)->first())
@if($approved && !\App\Models\AuditEvent::where('action', 'bank.allocation_reversed')->where('entity_id', $approved->id)->exists())
<details class="ops-details"><summary>Ajukan pembalikan alokasi</summary>
<form method="post" action="{{ route('bank.create') }}" data-pending-form>
    @csrf
    <input type="hidden" name="kind" value="reversal">
    <input type="hidden" name="original_snapshot_id" value="{{ $approved->id }}">
    <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
    <input type="hidden" name="_source_revision" value="{{ request()->attributes->get('faros.context')['revision'] ?? '' }}">
    <label>Alasan pembalikan<textarea name="reason" required minlength="5" maxlength="500" rows="2"></textarea></label>
    <button class="control-button" type="submit">Simpan draft pembalikan</button>
</form></details>
@else
<p>Alokasi telah dibalik melalui approval FAROS.</p>
@endif
@endif
@if(!empty($case->payload['document_evidence']))<details class="ops-details" open><summary>Dokumen pada alokasi ini</summary><div class="control-scroll"><table data-selected-allocation-documents><thead><tr><th>Dokumen SAP</th><th>Tipe / Partner</th><th>Alokasi</th><th>Baris bank SAP</th></tr></thead><tbody>@foreach($case->payload['document_evidence'] as $document)<tr><td>{{ $document['document'] }}@if($document['parent_document'])<small>Melalui {{ $document['parent_document'] }}</small>@endif</td><td>{{ $document['type'] }}<small>{{ $document['partner'] }}</small></td><td><span class="faros-amount">{{ app(\App\Support\OperationalDashboard::class)->money($document['allocation'],$case->currency_code) }}</span></td><td>{{ $document['gl_key'] }}</td></tr>@endforeach</tbody></table></div></details>@endif @unless($manualBatchEvidence)<div class="control-actions">@foreach(['submit'=>'Submit Review','review'=>'Review Bukti','return'=>'Kembalikan','reject'=>'Tolak Kasus','approve'=>'Approve FAROS'] as $action=>$label)
@php($allowed=app(\App\Services\AccessControl::class)->allows(auth()->user(),'bank.match.'.(in_array($action,['return','reject'],true)?'review':$action),$case->company_id)&&($action==='submit'?($case->maker_id===auth()->id()&&in_array($case->status,['draft','changes_requested'])):(!app(\App\Services\WorkflowIndependence::class)->overlaps(auth()->user(), [$case->maker_id])&&($action==='review'?$case->status==='submitted':(in_array($action,['return','reject'],true)?in_array($case->status,['submitted','reviewed']):($case->status==='reviewed'&&!app(\App\Services\WorkflowIndependence::class)->overlaps(auth()->user(), [$case->reviewer_id])))))))
<form method="post" action="{{ route('bank.transition',['case'=>$case->id,'action'=>$action]) }}" data-pending-form>@include('workspace.pages.v2.source-fields')<input type="hidden" name="version" value="{{ $case->version }}"><button class="control-button {{ $action==='approve'?'control-primary':'' }}" type="submit" @disabled(!$allowed) data-pending-label="Memproses…">{{ $action === 'submit' && isset($case->payload['manual_allocations']) ? 'Ajukan Review' : $label }}</button></form>
@endforeach
@if(($case->payload['kind'] ?? null) === 'matching' && $case->maker_id === auth()->id()
    && in_array($case->status, ['draft', 'changes_requested'], true)
    && app(\App\Services\AccessControl::class)->allows(auth()->user(), 'bank.match.create', $case->company_id))
    <form method="post" action="{{ route('bank.transition', ['case' => $case->id, 'action' => 'withdraw']) }}" data-pending-form>
        @include('workspace.pages.v2.source-fields')
        <input type="hidden" name="version" value="{{ $case->version }}">
        <button class="control-button" type="submit">Batalkan Alokasi</button>
    </form>
@endif
</div><p class="control-caption">Snapshot diterbitkan setelah approval dan pemeriksaan kapasitas serta bukti terbaru.</p>@endunless</x-ui.card>@endif
@endif
@if($tab === 'Laporan')
    @include('workspace.pages.bank-case-history')
@elseif(!in_array($tab, ['Bank-to-GL', 'Matching'], true))
    <details class="ops-details bank-case-history">
        <summary>Riwayat Kasus &amp; Snapshot</summary>
        @include('workspace.pages.bank-case-history')
    </details>
@endif
@endif
@endsection
