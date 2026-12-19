<aside class="ar-card ar-detail"><h2><x-ui.icon name="statement" :size="20"/>Detail Dokumen</h2>
<div class="ar-detail-content">
@if($selectedData)

@include('workspace.pages.ap-detail-facts')
@include('workspace.pages.invoice-settlement-note')
@if($isClosedUnmatched($selectedData))
    <div class="ar-source-analysis" data-ap-closed-unmatched-detail>
        @if(($selectedData['residual_upper_bound'] ?? null) !== null)
            <strong>Sisa alokasi yang perlu dibuktikan <span class="faros-amount">{{ $money($selectedData['residual_upper_bound']) }}</span></strong>
        @else
            <strong>Sisa alokasi belum dapat dihitung</strong>
        @endif
    </div>
@endif
@include('workspace.pages.down-payment-evidence', ['advances' => $selectedData['down_payment_evidence'] ?? [], 'advanceCurrency' => $selectedData['currency'] ?? ''])
@include('workspace.pages.document-reading-conflicts')
@if($selectedData['matching_status']!=='EXCLUDED')@include('workspace.pages.ap-source-links')@endif
@if(($selectedData['matching_status']??null)==='EXCLUDED')<p class="ar-muted" role="status">Pembatalan SAP dikecualikan dari pencocokan.</p>@endif
@if($selectedData['reasons']&&$selectedData['matching_status']!=='EXCLUDED')<details class="ar-evidence-reasons"><summary>Bukti yang perlu dilengkapi ({{ count($selectedData['reasons']) }})</summary>@foreach($selectedData['reasons'] as $reason)<p>{{ \App\Support\OperationMessage::forCode($reason) }}</p>@endforeach</details>@endif
@php($candidateCount = count($selectedData['recommendations'] ?? []))
@if($selectedData['matching_status'] !== 'EXCLUDED' && ($tab === 'Matching Workspace' || $candidateCount))
@if($tab === 'Matching Workspace')
<h3>Kandidat SAP</h3>
@else
<details class="ar-detail-disclosure ar-candidate-group">
    <summary>Kandidat SAP <small>{{ $candidateCount }} kandidat</small></summary>
@endif
@if($tab==='Matching Workspace'&&$selectedData['family']==='PurchaseInvoices'&&!($selectedData['cancelled']??false)&&$selectedData['matching_status']!=='DISCREPANCY')
<details class="ar-matrix"><summary>Alokasi ke Beberapa Invoice / Payment</summary><p>Pilih aplikasi sumber untuk supplier dan akun kontrol yang sama. Satu payment dapat melunasi beberapa invoice; satu invoice dapat memakai beberapa payment.</p><form id="ar-source-matrix" method="post" action="{{ route('ap.proposals') }}" data-pending-form>@include('workspace.pages.v2.source-fields') @if($handoff ?? null)<input type="hidden" name="handoff_id" value="{{ $handoff['event']->id }}">@endif<input type="hidden" name="run_id" value="{{ $selectedRun?->id }}"><input type="hidden" name="mode" value="SOURCE_ATTRIBUTION"><input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}"><div class="ar-table-scroll"><table><thead><tr><th>Pilih</th><th>Invoice / Payment</th><th>Alokasi</th></tr></thead><tbody>@foreach($rowData as $documentId=>$document)@if($document['family']==='PurchaseInvoices'&&$document['card_code']===$selectedData['card_code']&&$document['control_account']===$selectedData['control_account'])@foreach($document['applications'] as $application)@if($application['kind']==='payment')@php($edge=$documentId.'|'.$application['source_key'])<tr><td><input type="checkbox" name="edges[]" value="{{ $edge }}" aria-label="Pilih aplikasi invoice {{ $document['doc_num'] }} payment {{ $application['source_key'] }}"></td><td>{{ $document['doc_num'] }}<small>Payment #{{ $application['source_key'] }}</small></td><td><input name="amounts[{{ $edge }}]" value="{{ $application['amount'] }}" inputmode="decimal" aria-label="Nominal alokasi"></td></tr>@endif @endforeach @endif @endforeach</tbody></table></div><button type="submit" class="control-button" @disabled(!$capabilities['reconcile']) data-pending-label="Mengunci kapasitas…">Simpan Alokasi Terpilih</button><small class="ar-muted">Atribusi FAROS atas aplikasi aktual SAP. Tidak menambahkan nominal ke pelunasan sumber.</small></form></details>
@endif
@forelse(($tab==='Matching Workspace'?($selectedData['recommendations']??[]):array_slice($selectedData['recommendations']??[],0,3)) as $candidate)
<details name="ar-candidates" class="ar-candidate" @if($loop->first && $tab === 'Matching Workspace') open @endif><summary><x-ui.icon name="coins" :size="20"/><span><strong>{{ $candidate['type'] }} · {{ $candidate['doc_num'] }}</strong><small><span class="faros-amount">{{ $money($candidate['available']) }}</span> tersedia @if($candidate['date'])· {{ $candidate['date'] }}@endif</small></span><span class="ar-score">{{ $candidate['score'] }}/100</span></summary><p>{{ $candidate['reason'] }}</p><details class="ar-candidate-checks"><summary>Rincian skor dan syarat</summary><dl class="ar-score-detail">@foreach(['supplier'=>'Supplier','relationship'=>'Relasi aplikasi SAP','reference'=>'Referensi invoice','amount'=>'Nominal','date'=>'Tanggal'] as $k=>$label)<dt>{{ $label }}</dt><dd>{{ $candidate['components'][$k] }} / {{ ['supplier'=>25,'relationship'=>25,'reference'=>20,'amount'=>20,'date'=>10][$k] }}</dd>@endforeach</dl><ul class="ar-gates">@foreach($candidate['gates'] as $gate=>$ok)<li><span>{{ ['supplier'=>'Supplier sama','document_consistent'=>'Dokumen tanpa konflik bukti','currency'=>'Mata uang sama','source_active'=>'Dokumen aktif','capacity_known'=>'Kapasitas diketahui','invoice_balance_known'=>'Saldo / aplikasi terbukti','source_relationship'=>'Relasi sumber terbukti','search_complete'=>'Pencarian lengkap'][$gate]??$gate }}</span><strong>{{ $ok?'Terpenuhi':'Perlu bukti' }}</strong></li>@endforeach</ul><small class="ar-muted">Skor adalah jumlah poin aturan, bukan probabilitas atau approval.</small></details>
<form id="ar-candidate-{{ $loop->index }}" method="post" action="{{ route('ap.proposals') }}" data-pending-form>@include('workspace.pages.v2.source-fields') @if($handoff ?? null)<input type="hidden" name="handoff_id" value="{{ $handoff['event']->id }}">@endif<input type="hidden" name="run_id" value="{{ $selectedRun?->id }}"><input type="hidden" name="mode" value="{{ $candidate['mode'] }}"><input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}">@foreach($candidate['source_keys'] as $key)@php($amount=\App\Support\Decimal::sum(array_column(array_filter($selectedData['applications'],fn($a)=>$a['kind']==='payment'&&$a['source_key']===$key),'amount')))<input type="hidden" name="lines[{{ $loop->index }}][invoice_key]" value="{{ $selectedData['source_key'] }}"><input type="hidden" name="lines[{{ $loop->index }}][payment_key]" value="{{ $key }}"><input type="hidden" name="lines[{{ $loop->index }}][amount]" value="{{ $candidate['mode']==='SOURCE_ATTRIBUTION'?$amount:($candidate['allocations'][$key]??$candidate['suggested']??'0') }}">@endforeach<button type="submit" class="control-button control-primary" @disabled((!$candidate['eligible']&&!($candidate['proposal_allowed']??false))||!$capabilities['reconcile']) data-pending-label="Memeriksa kapasitas…">{{ $candidate['mode']==='UNAPPLIED_PROPOSAL'?'Simpan Usulan & Review':'Cocokkan di FAROS' }}</button></form></details>
@empty<p class="ar-empty">Belum ada kandidat dari SAP.</p>@endforelse
@if($tab !== 'Matching Workspace')
    @if($tab !== 'Dashboard AP')
        <a class="control-link" data-premium-nav href="{{ $link(['tab' => 'Matching Workspace', 'selected' => $selected?->id]) }}">Lihat semua kandidat</a>
    @endif
</details>
@endif
@endif
@include('workspace.pages.invoice-detail-source')
@if($selectedData['applications'])
<details>
    <summary>Alokasi SAP ({{ count($selectedData['applications']) }})</summary>
    @foreach($selectedData['applications'] as $application)
        <p>{{ $application['kind'] }} #{{ $application['source_key'] }} · <span class="faros-amount">{{ $money($application['amount']) }}</span> · {{ $application['date'] }}</p>
        @isset($application['withholding_amount'])
            <small class="ar-muted">Pembayaran <span class="faros-amount">{{ $money($application['cash_amount']) }}</span> · Potongan pajak <span class="faros-amount">{{ $money($application['withholding_amount']) }}</span></small>
        @endisset
    @endforeach
</details>
@endif
@if($selectedData['family']==='PurchaseInvoices'&&!($selectedData['cancelled']??false))<form id="ar-draft-review" method="post" action="{{ route('documents.create','ap') }}" data-pending-form>@include('workspace.pages.v2.source-fields') @if($handoff ?? null)<input type="hidden" name="handoff_id" value="{{ $handoff['event']->id }}">@endif<input type="hidden" name="sap_snapshot_id" value="{{ $selectedRun?->sap_snapshot_id }}"><input type="hidden" name="cutoff" value="{{ $cutoff }}"><input type="hidden" name="currency" value="{{ $currency }}"><input type="hidden" name="control_account" value="{{ $selectedData['control_account'] }}"><input type="hidden" name="card_code" value="{{ $selectedData['card_code'] }}"><input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}">@unless($tab === 'Dashboard AP')<button class="control-button" type="submit" @disabled(!$capabilities['reconcile']) data-pending-label="Memvalidasi…">Simpan Draft Review</button>@endunless</form>@endif
@if($selectedData['matching_status']!=='EXCLUDED')
@if($tab==='Dashboard AP')<div popover id="ar-assign-popover" class="ar-assign-popover"><h3>Tugaskan / Investigasi</h3>@else<details><summary>Tugaskan / Investigasi</summary>@endif<form method="post" action="{{ route('ap.exceptions.open') }}" data-pending-form>@include('workspace.pages.v2.source-fields')<input type="hidden" name="document_id" value="{{ $selected->id }}"><label>Alasan<select name="category">@if($isClosedUnmatched($selectedData))<option value="{{ $closedStatus }}" selected>{{ $closedLabel }}</option>@endif @foreach(['PAYMENT_NOT_ALLOCATED'=>'Payment belum dialokasikan','PARTIAL_PAYMENT'=>'Pembayaran parsial','NO_PAYMENT_FOUND'=>'Payment belum ditemukan','WRONG_SUPPLIER'=>'Periksa supplier','WRONG_INVOICE'=>'Periksa invoice','AMOUNT_DIFFERENCE'=>'Selisih nominal','CREDIT_MEMO_VERIFICATION'=>'Verifikasi credit memo','DOWN_PAYMENT_VERIFICATION'=>'Verifikasi down payment','DUPLICATE_PAYMENT'=>'Dugaan duplikasi','MISSING_SAP_DOCUMENT'=>'Bukti SAP belum lengkap','SAP_DATA_CONFLICT'=>'Konflik data SAP','CURRENCY_DIFFERENCE'=>'Perbedaan currency'] as $k=>$text)<option value="{{ $k }}">{{ $text }}</option>@endforeach</select></label><button class="control-button" type="submit" @disabled(!$capabilities['reconcile'])>Buka Exception</button></form>@if($tab==='Dashboard AP')<button type="button" class="control-button" popovertarget="ar-assign-popover" popovertargetaction="hide">Tutup</button></div>@else</details>@endif
@endif
@foreach($bankLinks as $bank)<a class="control-link" data-premium-nav href="{{ route('workspace.show',['module'=>'bank','mode'=>'operational','tab'=>'Matching','account_id'=>$bank['account_id'],'case_id'=>$bank['case_id'],'cutoff'=>$bank['cutoff']]) }}">Lihat Bukti Rekonsiliasi Bank #{{ substr($bank['case_id'],0,8) }}</a>@endforeach
@if($selectedData['open_amount']!==null&&\App\Support\Decimal::cmp($selectedData['open_amount'],'0')>0&&app(\App\Services\AccessControl::class)->allows(auth()->user(),'working_capital.plan',$selectedRun->company_id))<a class="control-link" data-premium-nav href="{{ route('workspace.show',['module'=>'working-capital','mode'=>'operational','tab'=>'Rencana AP','cutoff'=>(\Carbon\CarbonImmutable::parse($cutoff)->isSunday()?$cutoff:\Carbon\CarbonImmutable::parse($cutoff)->startOfWeek()->subDay()->toDateString())]) }}">Rencanakan Pembayaran Mingguan</a><small class="ar-muted">Working Capital memakai cut-off Minggu sebelumnya. Siapkan review AP approved pada cut-off yang sama, lalu tentukan tanggal dan probabilitas pembayaran. Outstanding belum menjadi kas aktual.</small>@endif
@else<p class="ar-empty">Pilih dokumen untuk melihat detail.</p>@endif
</div>
@if($tab==='Dashboard AP'&&$selectedData)
@include('workspace.pages.ap-detail-actions')
@endif
</aside>
