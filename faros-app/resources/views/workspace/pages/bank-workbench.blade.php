<link rel="stylesheet" href="{{ asset('css/bank-workbench.css') }}?v={{ filemtime(public_path('css/bank-workbench.css')) }}">
@php
    $wbState = $workbench['state'];
    $wbLabel = $selected ? $workbench['labels'][$selected->id] : null;
    $wbIndex = $transactions->getCollection()->search(fn($item) => $item->id === $selected?->id);
    $wbPrevious = $wbIndex !== false && $wbIndex > 0 ? $transactions[$wbIndex-1] : null;
    $wbNext = $wbIndex !== false && $wbIndex + 1 < $transactions->count() ? $transactions[$wbIndex+1] : null;
    $wbCanPrepareDraft = $selected && $abilities['create'] && !in_array($wbState?->workflow_status,['ON_HOLD','RETURNED','REJECTED','FINALIZED'],true) && $wbLabel['code'] !== 'MATCHED';
    $wbManual = $wbCanPrepareDraft && !$wbLabel['stale'];
    $wbLatestRun = $workbench['latest'];
    $wbSearchPending = in_array($wbLatestRun?->status, ['queued', 'running'], true);
@endphp
<div class="wb-grid" data-bank-workbench data-canonical-workspace="bank-matching"
    data-candidate-enabled="{{ $workbench['candidateAutomatic'] && $transactions->total()>0 ? '1':'0' }}" data-candidate-url="{{ route('bank.matching.store') }}" data-candidate-need-request="{{ $workbench['needCandidateRequest']?'1':'0' }}" data-candidate-run-state="{{ $workbench['latest']?->status }}"
    data-auto-enabled="{{ $workbench['automatic'] && $transactions->total()>0 ? '1':'0' }}"
    data-auto-url="{{ route('bank.automation.request') }}" data-account="{{ $account->id }}" data-snapshot="{{ $snapshot->id }}" data-cutoff="{{ $cutoff }}"
    data-auto-need-request="{{ $workbench['needRequest']?'1':'0' }}" data-auto-state="{{ $workbench['autoState']['status'] }}" data-auto-run="{{ $workbench['latest']?route('bank.matching.status',$workbench['latest']->id):'' }}"
    @if($wbSearchPending) data-search-run="{{ route('bank.matching.status', $wbLatestRun->id) }}" @endif
    data-source-revision="{{ request()->attributes->get('faros.context')['revision']??'' }}">
@if($workbench['referenceException']['definition']['enabled']??false)
<div class="control-feedback" data-reference-exception style="grid-column:1/-1;margin:0" role="status"><strong>Pengecualian referensi sementara aktif.</strong> Untuk sosialisasi, kecocokan referensi dianggap terpenuhi dan poin referensi diberikan penuh. Berlaku untuk seluruh sumber/perusahaan yang berwenang sampai dinonaktifkan kembali; bukti referensi asli tetap ditampilkan apa adanya.
@if(app(\App\Services\AccessControl::class)->allows(auth()->user(),'admin.roles'))<form method="post" action="{{ route('bank.reference-exception') }}" data-pending-form>@csrf<input type="hidden" name="enabled" value="0"><input type="hidden" name="_source_revision" value="{{ request()->attributes->get('faros.context')['revision']??'' }}"><button type="submit" class="control-button" data-pending-label="Memulihkan validasi…">Aktifkan kembali validasi referensi</button></form>@endif</div>
@endif
@include('workspace.pages.bank-worker', ['bankWorker' => app(\App\Services\Reconciliation\ReconciliationWorkerControl::class)->status(auth()->user(), $account->id)])
<section class="wb-card wb-list" aria-labelledby="wb-list-title">
    @if($glKey ?? null)
    <div class="control-feedback" role="status">Kandidat mutasi bank untuk GL {{ $glKey }}. <a class="control-link" href="{{ request()->fullUrlWithQuery(['gl_key' => null, 'bank_transaction_id' => null, 'page' => null]) }}">Semua mutasi</a></div>
    @endif
    <header class="wb-card-header"><div><h2 id="wb-list-title"><x-ui.icon name="bank" :size="24"/> Daftar Mutasi Bank</h2><p>{{ number_format($transactions->total(),0,',','.') }} transaksi · {{ $environment }}</p></div>@if(app(\App\Services\AccessControl::class)->allows(auth()->user(),'bank.statement.view',$account->company_id))<a class="control-button" data-premium-nav href="{{ route('workspace.show',['module'=>'statements','mode'=>'operational','tab'=>'Upload Manual']) }}">Import Mutasi</a>@endif</header>
    <form method="get" class="wb-search"><input type="hidden" name="mode" value="operational"><input type="hidden" name="tab" value="Matching"><input type="hidden" name="account_id" value="{{ $account->id }}"><input type="hidden" name="snapshot_id" value="{{ $snapshot->id }}"><input type="hidden" name="cutoff" value="{{ $cutoff }}"><label><span class="sr-only">Cari ID transaksi bank</span><input name="q" value="{{ request('q') }}" maxlength="64" placeholder="Cari ID transaksi bank"></label><label><span class="sr-only">Filter status matching</span><select name="matching_status" aria-label="Filter status matching"><option value="">Semua status</option>@foreach(['MATCHED'=>'Matched','UNMATCHED'=>'Unmatched','NEEDS_REVIEW'=>'Perlu Review','PARTIAL_MATCH'=>'Sebagian','ON_HOLD'=>'Ditahan'] as $key=>$text)<option value="{{ $key }}" @selected(request('matching_status')===$key)>{{ $text }}</option>@endforeach</select></label><button type="submit" class="control-button">Terapkan</button></form>
    <div class="wb-chips"><span>{{ $account->bank_code }} · ••••{{ $account->last_six }}</span><span>Sampai {{ \Carbon\Carbon::parse($cutoff)->translatedFormat('d M Y') }}</span><span>{{ $workbench['automatic']?'Matching & persiapan review otomatis':'Bukti & approval sesuai hak akses' }}</span></div>
    @include('workspace.pages.bank-filters')
    @if($transactions->total() > 0 && !$workbench['automatic'] && !$wbSearchPending)
        @if($abilities['create'] && ($environment !== 'Production' || config('sap.production_enabled') === true))
            <form method="post" action="{{ route('bank.matching.store') }}" class="wb-chips" data-pending-form>
                @include('workspace.pages.v2.source-fields')
                <input type="hidden" name="bank_account_id" value="{{ $account->id }}">
                <input type="hidden" name="sap_snapshot_id" value="{{ $snapshot->id }}">
                <input type="hidden" name="cutoff" value="{{ $cutoff }}">
                <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <button class="control-button control-primary" type="submit" data-pending-label="Mengantrekan…">{{ $wbLatestRun ? 'Cari Ulang Kandidat SAP' : 'Cari Kandidat SAP' }}</button>
            </form>
        @elseif(!$wbLatestRun)
            <p class="wb-chips control-caption">Pencarian awal memerlukan akun dengan izin membuat pencocokan untuk perusahaan rekening ini.</p>
        @endif
    @endif
    <div class="control-scroll wb-table-wrap"><table data-bank-transactions><thead><tr><th>Tanggal</th><th>Deskripsi Mutasi</th><th>Nominal</th><th>Status</th></tr></thead><tbody>
    @forelse($transactions as $tx)
        @php($label=$workbench['labels'][$tx->id])
        <tr @if($selected?->id===$tx->id) class="canonical-selected-row" aria-selected="true" @endif data-transaction-status="{{ $label['code'] }}">
            <td>{{ \Carbon\Carbon::parse($tx->transaction_date)->translatedFormat('d M Y') }}<small>{{ $tx->reference?:'Tanpa referensi' }}</small></td>
            <td><a data-premium-nav class="control-link wb-transaction-link" href="{{ request()->fullUrlWithQuery(['bank_transaction_id'=>$tx->id,'candidate_page'=>null,'case_id'=>null]) }}">{{ $tx->description?:'Mutasi bank' }}</a></td>
            <td class="{{ \App\Support\Decimal::cmp($tx->credit_amount,$tx->debit_amount)>=0?'wb-positive':'wb-negative' }}">{{ $tx->currency_code }} {{ app(\App\Support\OperationalDashboard::class)->money(\App\Support\Decimal::sub($tx->credit_amount,$tx->debit_amount),'') }}</td>
            <td><span class="wb-status {{ $label['tone'] }}">{{ $label['label'] }}</span>@if($label['workflow']==='FINALIZED')<small>{{ $label['automatic_proposal']?'Usulan sistem · Disetujui FAROS':'Disetujui FAROS' }}</small>@elseif($label['stale'])<small>Perlu perbarui bukti</small>@endif</td>
        </tr>
    @empty<tr><td colspan="4" class="ops-empty">{{ ($glKey ?? null) ? 'Belum ada kandidat tersimpan untuk baris GL ini.' : 'Tidak ada mutasi dalam filter ini.' }}</td></tr>@endforelse
    </tbody></table></div>
    <footer class="wb-list-footer"><span>{{ $transactions->firstItem()??0 }}–{{ $transactions->lastItem()??0 }} dari {{ $transactions->total() }}</span>{{ $transactions->links() }}<form method="get">@foreach(request()->except('per_page','page','bank_transaction_id') as $key=>$value)@if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach<label><span class="sr-only">Baris per halaman</span><select name="per_page" aria-label="Baris per halaman">@foreach([15,25,50] as $size)<option value="{{ $size }}" @selected((int)request('per_page',15)===$size)>{{ $size }}/halaman</option>@endforeach</select></label><button class="control-button">Terapkan</button></form></footer>
</section>
<section class="wb-card wb-detail" aria-labelledby="wb-detail-title">
    <header class="wb-card-header"><h2 id="wb-detail-title"><x-ui.icon name="statement" :size="23"/> Detail Mutasi Bank</h2><div class="wb-detail-nav">@if($wbLabel)<span class="wb-status {{ $wbLabel['tone'] }}" data-selected-matching-status="{{ $wbLabel['code'] }}">{{ $wbLabel['label'] }}</span>@endif
        @if($wbPrevious)<a data-premium-nav class="wb-arrow" aria-label="Transaksi sebelumnya" href="{{ request()->fullUrlWithQuery(['bank_transaction_id'=>$wbPrevious->id,'candidate_page'=>null,'case_id'=>null]) }}">‹</a>@else<span class="wb-arrow disabled" aria-disabled="true">‹</span>@endif
        @if($wbNext)<a data-premium-nav class="wb-arrow" aria-label="Transaksi berikutnya" href="{{ request()->fullUrlWithQuery(['bank_transaction_id'=>$wbNext->id,'candidate_page'=>null,'case_id'=>null]) }}">›</a>@else<span class="wb-arrow disabled" aria-disabled="true">›</span>@endif
    </div></header>
    <div class="wb-progress" data-auto-progress role="status" aria-live="polite" hidden><span class="premium-spinner" aria-hidden="true"></span><span data-auto-message>Memeriksa status pencocokan sistem…</span><button type="button" class="control-button" data-auto-retry hidden>Coba lagi</button></div>
    @if($wbLatestRun?->status === 'failed' && !$workbench['automatic'])
        <p class="control-feedback" role="status">{{ \App\Support\OperationMessage::forCode($wbLatestRun->error_code) }}</p>
    @endif
    @if($selected)
    @if($linked = ($workbench['linkedCase'] ?? null))
        <a class="control-link" href="{{ route('workspace.show', ['module'=>$linked->module, 'mode'=>'operational', 'tab'=>config('v2.'.$linked->module.'_workspace')?'Approval':'Alokasi', 'case_id'=>$linked->id, 'source_id'=>$linked->sap_data_source_id, 'cutoff'=>$linked->cutoff, 'currency'=>$linked->currency_code]) }}">Lihat proses {{ strtoupper($linked->module) }}</a>
        @include('workspace.pages.payment-posting-status', ['postingCase' => $linked])
    @endif
    @if((!$linked || $linked->status === 'rejected') && $wbLabel['code'] === 'UNMATCHED' && ($workbench['resultPayload']['reason_code'] ?? null) === 'NO_RELIABLE_CANDIDATE' && !$wbLabel['stale'] && ($abilities['create'] ?? false))
        @php($targetModule = \App\Support\Decimal::cmp($selected->credit_amount, $selected->debit_amount) > 0 ? 'ar' : 'ap')
        @if(app(\App\Services\AccessControl::class)->allows(auth()->user(), $targetModule.'.reconcile', $account->company_id))
        <form method="post" action="{{ route('bank.handoff') }}" data-pending-form>
            @csrf
            <input type="hidden" name="bank_transaction_id" value="{{ $selected->id }}">
            <input type="hidden" name="snapshot_id" value="{{ $snapshot->id }}">
            <input type="hidden" name="cutoff" value="{{ $cutoff }}">
            <input type="hidden" name="module" value="{{ $targetModule }}">
            <input type="hidden" name="_source_revision" value="{{ request()->attributes->get('faros.context')['revision'] ?? '' }}">
            <button class="control-button" type="submit">Proses Rekon {{ strtoupper($targetModule) }}</button>
        </form>
        @endif
    @endif
    <div class="wb-detail-hero"><x-ui.icon name="sync" :size="26"/><div><h3>{{ $selected->description?:'Mutasi bank' }}</h3><small>{{ $account->bank_code }} · ••••{{ $account->last_six }}</small></div><strong class="{{ \App\Support\Decimal::cmp($selected->credit_amount,$selected->debit_amount)>=0?'wb-positive':'wb-negative' }}">{{ $selected->currency_code }} {{ app(\App\Support\OperationalDashboard::class)->money(\App\Support\Decimal::sub($selected->credit_amount,$selected->debit_amount),'') }}</strong></div>
    <dl class="wb-facts"><div><dt>Tanggal Mutasi</dt><dd>{{ \Carbon\Carbon::parse($selected->transaction_date)->translatedFormat('d M Y') }}</dd></div><div><dt>Bank</dt><dd>{{ $account->bank_code }} · ••••{{ $account->last_six }}</dd></div><div><dt>No. Referensi</dt><dd>{{ $selected->reference?:'Tidak tersedia' }}</dd></div><div><dt>Jenis</dt><dd>{{ \App\Support\Decimal::cmp($selected->credit_amount,$selected->debit_amount)>=0?'Dana masuk':'Dana keluar' }}</dd></div></dl>
    @if($wbLabel['stale'])<p class="control-feedback" role="status">Rekomendasi tersimpan memakai konteks sumber, snapshot, cut-off, atau kebijakan referensi berbeda. Sistem perlu memperbarui pencarian sebelum hasil ini dipakai.</p>@endif
    @if($workbench['resultPayload'])<p class="wb-reason">{{ \App\Support\OperationMessage::forCode($workbench['resultPayload']['reason_code']) }}@if($wbState?->workflow_status==='FINALIZED') · Approval FAROS selesai.@elseif($wbState?->matching_status==='MATCHED') · Alokasi dicadangkan; approval tetap memeriksa seluruh bukti.@endif</p>@endif
    @if($workbench['acceptAllowed'] || $workbench['dismissAllowed'])
        <div class="control-actions">
            @if($workbench['acceptAllowed'])
                <form method="post" action="{{ route('bank.matching.accept') }}" data-pending-form>
                    @include('workspace.pages.v2.source-fields')
                    <input type="hidden" name="result_ids[]" value="{{ $workbench['result']->id }}">
                    <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                    <button class="control-button control-primary" type="submit">Terima Saran ke Draft</button>
                </form>
            @endif
            @if($workbench['dismissAllowed'])
                <form method="post" action="{{ route('bank.matching.dismiss', $workbench['result']->id) }}" data-pending-form>
                    @include('workspace.pages.v2.source-fields')
                    <input type="hidden" name="version" value="{{ $wbState->version }}">
                    <button class="control-button" type="submit">Tolak Saran / Lepas Cadangan</button>
                </form>
            @endif
        </div>
    @endif
    <div class="wb-recommendation-evidence"><section class="wb-box"><header><h3><x-ui.icon name="search" :size="19"/> Rekomendasi Kandidat SAP ({{ $workbench['candidates']->total() }})</h3>@if(!request()->boolean('all_candidates')&&$workbench['candidates']->total()>3)<a data-premium-nav class="control-link" href="{{ request()->fullUrlWithQuery(['all_candidates'=>1,'candidate_page'=>null]) }}">Lihat semua →</a>@endif</header>
        @forelse($workbench['candidates'] as $candidate)
            @php($p=$candidate->payload)
            @php($bp=$workbench['partnerLabels'][$p['key']]??$p['business_partner_evidence']??null)
            @php($referencePoints = $p['confidence']['components']['reference'] ?? null)
            @php($referenceWeight = $workbench['scoreWeights']['reference'] ?? 0)
            @php($showReferencePreview = config('v2.bank_reference_score_preview') === true && $referencePoints !== null && $referencePoints < $referenceWeight)
            @php($displayScore = $showReferencePreview ? $p['confidence']['score'] + $referenceWeight - $referencePoints : $p['confidence']['score'])
            <article class="wb-recommendation {{ $candidate->rank===1?'top':'' }}" data-recommendation="{{ $candidate->id }}"><div class="wb-doc-icon"><x-ui.icon name="statement" :size="21"/></div><div class="wb-doc-copy"><strong>{{ $p['document_type'] }} #{{ $p['doc_num']??$p['doc_entry'] }}</strong><small class="wb-candidate-meta">{{ $p['date'] }} · {{ $p['currency'] }} {{ app(\App\Support\OperationalDashboard::class)->money($p['amount'],'') }}</small><small class="wb-candidate-meta">JE {{ $p['journal_key'] }}</small>@include('workspace.pages.bank-business-partner',['bp'=>$bp,'legacyCode'=>$p['business_partner']??null])</div><div class="wb-doc-score">@if($candidate->rank===1)<span class="wb-status {{ ($workbench['resultPayload']['matching_status']??null)==='MATCHED'&&($workbench['resultPayload']['selected_economic_key']??null)===$candidate->economic_key?'green':'amber' }}">{{ ($workbench['resultPayload']['matching_status']??null)==='MATCHED'&&($workbench['resultPayload']['selected_economic_key']??null)===$candidate->economic_key?'Pilihan sistem':'Teratas' }}</span>@endif<strong title="Skor aturan; bukan probabilitas atau approval">{{ $displayScore }}/100</strong>@if($showReferencePreview)<small>Skor sementara</small>@endif</div>
                @if($wbCanPrepareDraft)<button type="button" class="control-button wb-use" data-use-bank-candidate data-bank-id="{{ $selected->id }}" data-gl-key="{{ $p['key'] }}" data-amount="{{ $p['suggested_amount'] }}" @disabled($wbLabel['stale']||isset($p['group_allocations'])||\App\Support\Decimal::cmp($p['suggested_amount'],'0')<=0)>Gunakan di draft manual</button>
                @if($wbLabel['stale'])<p class="wb-footnote" style="grid-column:1/-1" role="status">Menunggu pencarian ulang selesai. Kandidat ini belum dapat digunakan karena bukti periode terpilih belum diperbarui.</p>@endif
                @endif
                @php($classification = match ($p['cash_classification'] ?? null) { 'bank_fee' => 'Biaya bank', 'interest_income' => 'Pendapatan bunga', 'interest_expense' => 'Beban bunga', 'refund_in', 'refund_out' => 'Refund', 'account_payment' => 'Pembayaran tipe Account', 'customer_payment_on_account' => 'Pembayaran customer belum teralokasi', 'vendor_payment_on_account' => 'Pembayaran vendor belum teralokasi', default => null })
                @if($classification && ! isset($p['group_allocations']))<small>{{ $classification }}</small>@endif
                @if($card = ($workbench['cardEvidence'][$candidate->id] ?? null))
                <a class="control-link" href="{{ route('workspace.show', ['module'=>'statements', 'tab'=>'Kartu Kredit', 'mode'=>'operational', 'document'=>$card['statement_id']]) }}">Bukti pembayaran kartu ••••{{ $card['last_four'] }}</a>
                @endif
                @include('workspace.pages.bank-score-breakdown')
                <details class="wb-explain"><summary>Alasan & hubungan dokumen</summary><dl>@foreach($p['hard_constraints'] as $constraint=>$pass)<div><dt>{{ str_replace('_',' ',$constraint) }}</dt><dd class="{{ $pass?'wb-positive':'wb-negative' }}">{{ $constraint==='strong_reference'&&($p['reference_verification']['waived']??false)?'Pengecualian sementara':($pass?'Terpenuhi':'Belum terpenuhi') }}</dd></div>@endforeach</dl><p>Referensi SAP: {{ implode(' · ',$p['references']??[])?:'Tidak tersedia' }}</p>@foreach($p['document_links']??[] as $link)<p>Invoice #{{ $link['DocEntry']??'?' }} · {{ $link['InvoiceType']??'Tipe belum tersedia' }} · {{ $link['SumApplied']??'Nilai belum tersedia' }}</p>@endforeach</details>
                @if($workbench['manualAllowed'] && app(\App\Services\Reconciliation\ManualBankCandidateReview::class)->supports($p))<details class="wb-manual-review"><summary>Review rekomendasi ini</summary><p>Referensi otomatis belum cocok. Konfirmasi setelah memeriksa dokumen asli; draft tetap memerlukan pemeriksaan.</p><form method="post" action="{{ route('bank.matching.manual',$workbench['result']->id) }}" data-pending-form>@csrf<input type="hidden" name="candidate_id" value="{{ $candidate->id }}"><input type="hidden" name="state_version" value="{{ $wbState->version }}"><input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}"><label><input type="checkbox" name="evidence_reviewed" value="1" required> Saya telah memeriksa bukti bank dan SAP.</label><button class="control-button" data-pending-label="Memeriksa bukti…">Buat draft review</button></form></details>@endif
            </article>
        @empty
            <p class="ops-empty">{{ $wbSearchPending ? 'Pencarian bukti SAP sedang berlangsung.' : ($wbLatestRun?->status === 'completed' ? 'Belum ada kandidat terverifikasi untuk mutasi ini.' : 'Pencarian kandidat SAP untuk mutasi ini belum selesai.') }}</p>
        @endforelse
        @if($workbench['partnerPending']??false)<p class="control-caption" role="status">Nama dan jenis pihak SAP sedang disiapkan. Gunakan Perbarui Status setelah worker selesai.</p>@endif
        @if(request()->boolean('all_candidates')){{ $workbench['candidates']->links() }}@endif
        <p class="wb-footnote">Skor menjelaskan urutan rekomendasi. Pencocokan otomatis mengikuti aturan sumber dan seluruh validasi wajib; review dan approval tetap ditampilkan terpisah.</p>
    </section><aside class="wb-box wb-evidence" aria-label="Bukti dan referensi"><h3><x-ui.icon name="shield" :size="19"/> Bukti & Referensi</h3>
        @if($workbench['original']&&app(\App\Services\AccessControl::class)->allows(auth()->user(),'bank.statement.view',$account->company_id))<a class="control-link" href="{{ route('intake.download',$workbench['original']->statement_import_id) }}">Rekening koran asli ↗</a>@endif
        <details id="wb-evidence"><summary>Bukti SAP tersimpan</summary><p>Snapshot #{{ substr($snapshot->id,0,8) }}</p><p>{{ $snapshot->period_start }} – {{ $snapshot->period_end }}</p><p>Cut-off: {{ $cutoff }}</p><p>GL bank: {{ $account->gl_account }}</p><p>Company #{{ $account->company_id }} · Sumber #{{ $account->sap_data_source_id }} · {{ $environment }}</p></details>
        @if($wbState?->reconciliation_case_id)<a data-premium-nav class="control-link" href="{{ request()->fullUrlWithQuery(['case_id'=>$wbState->reconciliation_case_id]) }}">Buka kasus & approval ↗</a>@endif
        <p>Dokumen yang belum tersedia tidak dianggap sebagai bukti. Tidak ada posting ke SAP.</p>
    </aside></div>
    @if($wbLabel['code']==='MATCHED')<section class="wb-box wb-system-allocation"><h3><x-ui.icon name="layers" :size="20"/> Alokasi Sistem</h3><p>{{ $wbState->workflow_status==='FINALIZED'?'Pencocokan dan approval FAROS telah selesai.':(($workbench['resultPayload']['reason_code']??null)==='CONFIDENCE_SCORE_PROVISIONAL'?'Kandidat berskor tertinggi sudah dicocokkan dan kapasitasnya dicadangkan.':'Kandidat exact unik sudah dicocokkan dan kapasitasnya dicadangkan.') }}</p>@foreach($workbench['candidates'] as $candidate)@if(($workbench['resultPayload']['selected_economic_key']??null)===$candidate->economic_key)<div class="wb-system-line"><strong>{{ $candidate->payload['document_type'] }} #{{ $candidate->payload['doc_num']??$candidate->payload['doc_entry'] }}</strong><span>JE {{ $candidate->payload['key'] }}</span><strong>{{ $selected->currency_code }} {{ app(\App\Support\OperationalDashboard::class)->money($candidate->payload['suggested_amount'],'') }}</strong></div>@endif @endforeach</section>
        @if(!in_array($wbState->workflow_status,['ON_HOLD','RETURNED','REJECTED','FINALIZED'],true))
        <section class="wb-box wb-allocation" data-bank-approval-handoff>
            <h3>Pengajuan Review &amp; Approval</h3>
            @if($workbench['automatic'] && ($workbench['resultPayload']['reason_code']??null)==='UNIQUE_EXACT_PROVISIONAL' && !$wbLabel['stale'] && !in_array($workbench['autoState']['status'],['blocked'],true))
                <p role="status" data-bank-automatic-finalization>Exact match sedang diselesaikan otomatis oleh worker FAROS. Draft, pemeriksaan, dan approval sistem diproses tanpa klik per transaksi. Tidak ada posting SAP.</p>
            @elseif($wbState->reconciliation_case_id)
                <p>Kasus sudah terbentuk. Lanjutkan tahap yang tersedia sesuai status dan hak akses.</p>
                <a class="control-button control-primary" href="{{ request()->fullUrlWithQuery(['case_id'=>$wbState->reconciliation_case_id]) }}#bank-review-approval">Buka Review &amp; Approval</a>
            @elseif($abilities['create'] && !$wbLabel['stale'] && app(\App\Services\Reconciliation\BankConfidenceSelection::class)->provisional($workbench['resultPayload']['reason_code']??''))
                @if(($workbench['resultPayload']['reason_code']??null)==='CONFIDENCE_SCORE_PROVISIONAL')<p role="status">Matched otomatis: skor tertinggi tunggal memenuhi ambang sumber (≥90), seluruh validasi wajib lulus. Review dan persetujuan rekonsiliasi tetap diperlukan.</p>@endif
                <p>Pasangan sudah matched, tetapi belum diajukan menjadi draft kasus untuk review dan approval.</p>
                <form method="post" action="{{ route('bank.matching.accept') }}" data-pending-form>
                    @include('workspace.pages.v2.source-fields')
                    <input type="hidden" name="result_ids[]" value="{{ $workbench['result']->id }}">
                    <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <button type="submit" class="control-button control-primary" data-bank-accept-draft data-pending-label="Memeriksa bukti...">Terima Saran ke Draft</button>
                </form>
            @else
                <p>Pengajuan draft dilakukan oleh pengguna yang memiliki izin membuat rekonsiliasi Bank.</p>
            @endif
            <p>Alur: Draft &rarr; Submit Review &rarr; Review Bukti &rarr; Approve FAROS. Setiap tahap mengikuti izin dan pemisahan tugas yang berlaku.</p>
        </section>
        @endif
    @elseif($wbManual)
        @include('workspace.pages.bank-workbench-allocation')
    @elseif($wbCanPrepareDraft && $wbLabel['stale'])
        <section class="wb-box wb-allocation" aria-label="Draft menunggu bukti"><h3>Alokasi &amp; Simpan Draft</h3><p role="status">Pencarian ulang bukti SAP sedang diperlukan. Setelah selesai, pilih dokumen melalui Gunakan di draft manual, periksa alokasi, lalu Simpan Draft. Approval keuangan tetap terpisah.</p><button type="button" class="control-button control-primary" disabled>Simpan Draft</button></section>
    @elseif($wbState?->workflow_status==='ON_HOLD')<p class="control-feedback">Transaksi ditahan. Hold harus ditangani melalui task/review yang berwenang; otomatisasi tidak membuka hold.</p>@endif
    <footer class="wb-impact"><x-ui.icon name="report" :size="22"/><div><strong>Dampak Jurnal (SAP)</strong><p>FAROS mencocokkan mutasi dengan baris bank pada bukti SAP yang sudah ada. Invoice/payment pendukung tidak dihitung lagi sebagai kas dan tidak otomatis melunasi AR/AP.</p></div></footer>
    @else<p class="ops-empty">Pilih mutasi pada daftar untuk melihat detail dan rekomendasi sistem.</p>@endif
</section>
</div>
