<link rel="stylesheet" href="{{ asset('css/bank-workbench.css') }}?v={{ filemtime(public_path('css/bank-workbench.css')) }}">
@php
    $wbState = $workbench['state'];
    $wbLabel = $selected ? $workbench['labels'][$selected->id] : null;
    $wbIndex = $transactions->getCollection()->search(fn($item) => $item->id === $selected?->id);
    $wbPrevious = $wbIndex !== false && $wbIndex > 0 ? $transactions[$wbIndex-1] : null;
    $wbNext = $wbIndex !== false && $wbIndex + 1 < $transactions->count() ? $transactions[$wbIndex+1] : null;
    $wbHasFinalRemainder = $wbState?->workflow_status === 'FINALIZED' && in_array($wbState->matching_status, ['PARTIAL_MATCH', 'DISCREPANCY'], true);
    $wbCanPrepareAllocation = $selected && $abilities['create'] && ($wbHasFinalRemainder || $wbState?->workflow_status === 'REJECTED' || (!$wbState?->reconciliation_case_id
        && !in_array($wbState?->workflow_status,['ON_HOLD','RETURNED','REJECTED','FINALIZED'],true) && $wbLabel['code'] !== 'MATCHED'));
    $wbManual = $wbCanPrepareAllocation;
    $wbLatestRun = $workbench['latest'];
    $wbSearchPending = in_array($wbLatestRun?->status, ['queued', 'running'], true);
    $wbReasonCode = $workbench['resultPayload']['reason_code'] ?? '';
    $wbManualCase = $wbState?->match_origin === 'MANUAL' && $wbState->reconciliation_case_id;
    $wbBatchCase = ($workbench['manualAllocationCase'] ?? false) && config('v2.batch_actions');
    $wbAdvisoryGroup = $wbReasonCode === 'GROUP_EVIDENCE_REVIEW';
    $wbMatched = ($wbLabel['code'] ?? null) === 'MATCHED';
    $wbMatchingComplete = $wbLabel['matching_complete'] ?? false;
    $wbReviewAvailable = ($wbManualCase || $wbBatchCase) && !in_array($wbState->workflow_status, ['ON_HOLD', 'RETURNED', 'REJECTED', 'FINALIZED'], true);
    $wbCompletingAutomatically = $wbReviewAvailable && $workbench['automatic'] && $wbReasonCode === 'UNIQUE_EXACT_PROVISIONAL'
        && !$wbLabel['stale'] && $workbench['autoState']['status'] !== 'blocked';
    $wbCanOpenReview = !$wbBatchCase && $wbReviewAvailable && !$wbCompletingAutomatically && $wbState->reconciliation_case_id;
    $wbCanAccept = ($workbench['acceptAllowed'] || ($wbReviewAvailable && !$wbCompletingAutomatically
        && !$wbState->reconciliation_case_id && $abilities['create'] && !$wbLabel['stale']
        && app(\App\Services\Reconciliation\BankConfidenceSelection::class)->provisional($wbReasonCode))) && ($abilities['submit'] ?? false) && !$wbMatchingComplete;
@endphp
<div class="wb-grid" data-bank-workbench data-canonical-workspace="bank-matching"
    data-period-start="{{ $start }}" data-period-end="{{ request('period_end', $cutoff) }}" data-environment="{{ $environment }}"
    data-candidate-enabled="{{ !request()->boolean('issue_evidence') && $workbench['candidateAutomatic'] && $transactions->total()>0 ? '1':'0' }}" data-candidate-url="{{ route('bank.matching.store') }}" data-candidate-need-request="{{ $workbench['needCandidateRequest']?'1':'0' }}" data-candidate-run-state="{{ $workbench['latest']?->status }}"
    data-auto-enabled="{{ !request()->boolean('issue_evidence') && $workbench['automatic'] && $transactions->total()>0 ? '1':'0' }}"
    data-auto-url="{{ route('bank.automation.request') }}" data-account="{{ $account->id }}" data-snapshot="{{ $snapshot->id }}" data-cutoff="{{ $workbench['processingCutoff'] }}"
    data-auto-need-request="{{ $workbench['needRequest']?'1':'0' }}" data-auto-state="{{ $workbench['autoState']['status'] }}" data-auto-run="{{ $workbench['latest']?route('bank.matching.status',$workbench['latest']->id):'' }}"
    @if($wbSearchPending) data-search-run="{{ route('bank.matching.status', $wbLatestRun->id) }}" @endif
    data-source-revision="{{ request()->attributes->get('faros.context')['revision']??'' }}">
<div class="wb-operations">
    @if($workbench['referenceException']['definition']['enabled']??false)
        <section class="wb-card wb-reference-notice" data-reference-exception>
            <div>
                <strong role="status">Pengecualian referensi sementara aktif.</strong>
                <span>Poin referensi diberikan penuh.</span>
                <details>
                    <summary>Cakupan pengecualian</summary>
                    <p>Berlaku untuk seluruh sumber dan perusahaan yang berwenang sampai dinonaktifkan. Bukti referensi asli tetap ditampilkan.</p>
                </details>
            </div>
            @if(app(\App\Services\AccessControl::class)->allows(auth()->user(),'admin.roles'))
                <form method="post" action="{{ route('bank.reference-exception') }}" data-pending-form>
                    @csrf
                    <input type="hidden" name="enabled" value="0">
                    <input type="hidden" name="_source_revision" value="{{ request()->attributes->get('faros.context')['revision']??'' }}">
                    <button type="submit" class="control-button" data-pending-label="Memulihkan validasi…">Aktifkan kembali validasi referensi</button>
                </form>
            @endif
        </section>
    @endif
    @include('workspace.pages.bank-worker', ['bankWorker' => app(\App\Services\Reconciliation\ReconciliationWorkerControl::class)->status(auth()->user(), $account->id)])
</div>
<section class="wb-card wb-list" aria-labelledby="wb-list-title">
    @if($glKey ?? null)
    <div class="control-feedback" role="status">Kandidat mutasi bank untuk GL {{ $glKey }}. <a class="control-link" href="{{ request()->fullUrlWithQuery(['gl_key' => null, 'bank_transaction_id' => null, 'page' => null]) }}">Semua mutasi</a></div>
    @endif
    <header class="wb-card-header"><div><h2 id="wb-list-title"><x-ui.icon name="bank" :size="24"/> Daftar Mutasi Bank</h2><p>{{ number_format($transactions->total(),0,',','.') }} mutasi · {{ $environment }}</p></div>@if(app(\App\Services\AccessControl::class)->allows(auth()->user(),'bank.statement.view',$account->company_id))<a class="control-button" data-premium-nav href="{{ route('workspace.show',['module'=>'statements','mode'=>'operational','tab'=>'Upload Manual']) }}">Impor Mutasi</a>@endif</header>
    <form method="get" class="wb-search"><input type="hidden" name="mode" value="operational"><input type="hidden" name="tab" value="Matching"><input type="hidden" name="account_id" value="{{ $account->id }}">@if(request()->filled('snapshot_id'))<input type="hidden" name="snapshot_id" value="{{ $snapshot->id }}">@endif<input type="hidden" name="period_start" value="{{ $start }}"><input type="hidden" name="period_end" value="{{ request('period_end', $cutoff) }}"><label><span class="sr-only">Cari ID transaksi bank</span><input name="q" value="{{ request('q') }}" maxlength="64" placeholder="Cari ID transaksi bank"></label><label><span class="sr-only">Filter status matching</span><select name="matching_status" aria-label="Filter status matching"><option value="">Semua status</option>@foreach(['MATCHED'=>'Matched','UNMATCHED'=>'Unmatched','NEEDS_REVIEW'=>'Perlu Review','PARTIAL_MATCH'=>'Sebagian','ON_HOLD'=>'Ditahan'] as $key=>$text)<option value="{{ $key }}" @selected(request('matching_status')===$key)>{{ $text }}</option>@endforeach</select></label><button type="submit" class="control-button">Terapkan</button></form>
    <details class="canonical-source-filters wb-list-tools">
    <summary>Rekening &amp; aturan <span>{{ $account->bank_code }} · ••••{{ $account->last_six }}</span></summary>
    @include('workspace.pages.bank-filters', ['bankContextOnly' => true, 'embeddedBankContext' => true])
    @if($account->sap_data_source_id)
        <a class="control-button" data-premium-nav href="{{ route('bank.rules', $account->sap_data_source_id) }}">Aturan Matching</a>
    @endif
    @if($transactions->total() > 0 && !$workbench['automatic'] && !$wbSearchPending)
        @if($abilities['create'] && ($environment !== 'Production' || config('sap.production_enabled') === true))
            <form method="post" action="{{ route('bank.matching.store') }}" data-pending-form>
                @include('workspace.pages.v2.source-fields')
                <input type="hidden" name="bank_account_id" value="{{ $account->id }}">
                <input type="hidden" name="sap_snapshot_id" value="{{ $snapshot->id }}">
                <input type="hidden" name="cutoff" value="{{ $workbench['processingCutoff'] }}">
                <input type="hidden" name="period_start" value="{{ $start }}">
                <input type="hidden" name="period_end" value="{{ $cutoff }}">
                <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <button class="control-button control-primary" type="submit" data-pending-label="Mengantrekan…">{{ $wbLatestRun ? 'Cari Ulang Kandidat SAP' : 'Cari Kandidat SAP' }}</button>
            </form>
        @elseif(!$wbLatestRun)
            <p class="control-caption">Pencarian awal memerlukan akun dengan izin membuat pencocokan untuk perusahaan rekening ini.</p>
        @endif
    @endif
    </details>
    <div class="control-scroll wb-table-wrap workspace-compact-scroll" role="region" aria-labelledby="wb-list-title" tabindex="0"><table data-bank-transactions><thead><tr><th scope="col">Tanggal</th><th scope="col">Deskripsi Mutasi</th><th scope="col">Nominal</th><th scope="col">Status</th><th scope="col">Bukti Dokumen</th></tr></thead><tbody>
    @forelse($transactions as $tx)
        @php
            $label = $workbench['labels'][$tx->id];
            $selectedRow = $selected?->id === $tx->id;
        @endphp
        <tr @if($selectedRow) class="canonical-selected-row" aria-selected="true" @endif data-transaction-status="{{ $label['code'] }}" data-bank-mutation="{{ $tx->id }}">
            <td>{{ \Carbon\Carbon::parse($tx->transaction_date)->translatedFormat('d M Y') }}@if($tx->reference)<small>{{ $tx->reference }}</small>@endif</td>
            <td><a data-premium-nav class="control-link wb-transaction-link" href="{{ request()->fullUrlWithQuery(['bank_transaction_id'=>$tx->id,'candidate_page'=>null,'case_id'=>null]) }}" title="{{ $tx->description ?: 'Mutasi bank' }}">{{ $tx->description ?: 'Mutasi bank' }}</a></td>
            <td class="{{ \App\Support\Decimal::cmp($tx->credit_amount,$tx->debit_amount)>=0?'wb-positive':'wb-negative' }}"><span class="faros-amount">{{ $tx->currency_code }} {{ app(\App\Support\OperationalDashboard::class)->money(\App\Support\Decimal::sub($tx->credit_amount,$tx->debit_amount),'') }}</span></td>
            <td><span class="wb-status {{ $label['tone'] }}">{{ $label['label'] }}</span>
                @if($label['group_match'] ?? null)
                    <span class="wb-group-label" data-bank-group-label title="{{ $label['group_match']['detail'] }}">{{ $label['group_match']['label'] }}</span>
                    <small>{{ $label['group_match']['detail'] }}</small>
                @endif
                @if($label['processing_label'])<small data-bank-matching-processing>{{ $label['processing_label'] }}</small>@endif
                @if($label['workflow']==='FINALIZED')<small>{{ $label['automatic_proposal']?'Usulan sistem · Disetujui FAROS':'Disetujui FAROS' }}</small>@elseif($label['stale'])<small>Perlu perbarui bukti</small>@endif
            </td>
            <td>
                @if($document = $workbench['statementDocuments'][$tx->approved_statement_snapshot_id] ?? null)
                    <a class="control-link wb-document-link" data-premium-nav data-bank-statement-evidence href="{{ $document['history_url'] }}" aria-label="Buka bukti rekening koran di Riwayat Dokumen" title="Buka di Riwayat Dokumen">Buka</a>
                @else
                    <span aria-label="Bukti dokumen tidak tersedia">—</span>
                @endif
            </td>
        </tr>
    @empty<tr><td colspan="5" class="ops-empty">{{ ($glKey ?? null) ? 'Belum ada kandidat tersimpan untuk baris GL ini.' : 'Tidak ada mutasi dalam filter ini.' }}</td></tr>@endforelse
    </tbody></table></div>
    <footer class="wb-list-footer">
        <span>{{ $transactions->firstItem() ?? 0 }}–{{ $transactions->lastItem() ?? 0 }} dari {{ $transactions->total() }}</span>
        @include('workspace.pages.ar-pagination', ['rows' => $transactions, 'paginationLabel' => 'Halaman daftar mutasi'])
        <form method="get">
            @foreach(request()->except('per_page','page','bank_transaction_id') as $key => $value)
                @if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
            @endforeach
            <label><span class="sr-only">Baris per halaman</span>
                <select name="per_page" aria-label="Baris per halaman">
                    @foreach([15,25,50] as $size)
                        <option value="{{ $size }}" @selected((int) request('per_page',15) === $size)>{{ $size }}/halaman</option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="control-button">Ubah</button>
        </form>
    </footer>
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
    @php
        $dashboardAmounts = app(\App\Support\OperationalDashboard::class);
        $bankAmount = \App\Support\Decimal::sub($selected->credit_amount, $selected->debit_amount);
        $incoming = \App\Support\Decimal::cmp($bankAmount, '0') >= 0;
    @endphp
    <div class="wb-detail-hero">
        <div>
            <small>{{ $account->bank_code }} · ••••{{ $account->last_six }}</small>
            <h3>{{ $selected->description ?: 'Mutasi bank' }}</h3>
        </div>
        <strong class="{{ $incoming ? 'wb-positive' : 'wb-negative' }}"><span class="faros-amount">{{ $selected->currency_code }} {{ $dashboardAmounts->money($bankAmount, '') }}</span></strong>
    </div>
    <dl class="wb-facts">
        <div><dt>Tanggal</dt><dd>{{ \Carbon\Carbon::parse($selected->transaction_date)->locale('id')->translatedFormat('d M Y') }}</dd></div>
        <div><dt>Arah</dt><dd>{{ $incoming ? 'Dana masuk' : 'Dana keluar' }}</dd></div>
        <div><dt>No. referensi</dt><dd>{{ $selected->reference ?: 'Tidak tersedia' }}</dd></div>
    </dl>
    @if($linked = ($workbench['linkedCase'] ?? null))
        <a class="control-link" href="{{ route('workspace.show', ['module'=>$linked->module, 'mode'=>'operational', 'tab'=>config('v2.'.$linked->module.'_workspace')?'Approval':'Alokasi', 'case_id'=>$linked->id, 'source_id'=>$linked->sap_data_source_id, 'cutoff'=>$linked->cutoff, 'currency'=>$linked->currency_code]) }}">Lihat proses {{ strtoupper($linked->module) }}</a>
        @include('workspace.pages.payment-posting-status', ['postingCase' => $linked])
    @endif
    @if((!$linked || $linked->status === 'rejected') && $wbLabel['code'] === 'UNMATCHED' && ($workbench['resultPayload']['reason_code'] ?? null) === 'NO_RELIABLE_CANDIDATE' && !$wbLabel['stale'] && ($abilities['create'] ?? false))
        @php
            $targetModule = \App\Support\Decimal::cmp($bankAmount, '0') > 0 ? 'ar' : 'ap';
        @endphp
        @if(app(\App\Services\AccessControl::class)->allows(auth()->user(), $targetModule.'.reconcile', $account->company_id))
        <form method="post" action="{{ route('bank.handoff') }}" data-pending-form>
            @csrf
            <input type="hidden" name="bank_transaction_id" value="{{ $selected->id }}">
            <input type="hidden" name="snapshot_id" value="{{ $snapshot->id }}">
            <input type="hidden" name="cutoff" value="{{ $workbench['evidenceCutoff'] }}">
            <input type="hidden" name="module" value="{{ $targetModule }}">
            <input type="hidden" name="_source_revision" value="{{ request()->attributes->get('faros.context')['revision'] ?? '' }}">
            <button class="control-button" type="submit">Proses Rekon {{ strtoupper($targetModule) }}</button>
        </form>
        @endif
    @endif
    @if($wbLabel['stale'])<p class="control-feedback" role="status">Rekomendasi tersimpan perlu diperbarui berdasarkan snapshot SAP, sumber, atau aturan matching yang berlaku.</p>@endif
    @if($workbench['resultPayload'] || $wbManualCase)
        <p class="wb-reason" @if($wbMatchingComplete) data-bank-matching-complete @endif>{{ match (true) {
            $wbMatchingComplete => $wbLabel['processed_automatically'] ? 'Terproses otomatis. Pencocokan selesai.' : 'Pencocokan selesai.',
            $wbState?->workflow_status === 'ON_HOLD' => 'Pencocokan ditahan. Periksa alasan penahanan sebelum melanjutkan.',
            in_array($wbState?->workflow_status, ['RETURNED', 'REJECTED'], true) => 'Alokasi perlu diperbaiki sesuai hasil pemeriksaan.',
            $wbState?->workflow_status === 'FINALIZED' && $wbState->matching_status === 'DISCREPANCY' => 'Selisih telah dicatat. Alokasi manual baru dapat diajukan untuk mutasi ini.',
            $wbState?->workflow_status === 'FINALIZED' && $wbState->matching_status === 'PARTIAL_MATCH' => 'Alokasi sebagian telah disetujui. Sisa mutasi masih terbuka.',
            $wbState?->workflow_status === 'FINALIZED' => 'Pencocokan telah disetujui di FAROS.',
            $wbManualCase && $wbState->workflow_status === 'DRAFT' => 'Alokasi manual perlu review.',
            $wbManualCase && $wbState->workflow_status === 'IN_REVIEW' => 'Alokasi manual menunggu pemeriksaan bukti oleh reviewer.',
            $wbManualCase && $wbState->workflow_status === 'PENDING_APPROVAL' => 'Alokasi manual selesai direview dan menunggu approval.',
            $wbReasonCode === 'UNIQUE_EXACT_PROVISIONAL' => 'Pasangan ditemukan. Periksa rincian alokasinya.',
            default => \App\Support\OperationMessage::forCode($wbReasonCode),
        } }}</p>
    @endif
    @if($wbCompletingAutomatically)
        <p class="wb-reason" role="status" data-bank-automatic-finalization>Alokasi sedang disiapkan untuk review.</p>
    @endif
    @unless($workbench['selectedAllocations'] || $wbMatched)
        @include('workspace.pages.bank-allocation-actions')
    @endunless
    @if($wbManualCase && !$wbBatchCase && $wbState->workflow_status === 'FINALIZED')
        <div class="wb-decision-actions">
            <a class="control-button" href="{{ request()->fullUrlWithQuery(['case_id'=>$wbState->reconciliation_case_id, 'case_evidence'=>1]) }}#bank-review-approval">Buka Bukti Alokasi</a>
        </div>
    @endif
    @if($workbench['selectedAllocations'] || $wbMatched)
        <section class="wb-box wb-system-allocation" data-bank-allocation-breakdown>
            <h3><x-ui.icon name="layers" :size="20"/> Hasil Alokasi SAP <span class="wb-status {{ in_array($wbLabel['allocation_label'], ['Matched', 'Disetujui'], true) ? 'green' : 'amber' }}" data-bank-allocation-status>{{ $wbLabel['allocation_label'] }}</span></h3>
            @if($wbManualCase && !$wbBatchCase && $wbState->workflow_status !== 'FINALIZED')
                <p>Alokasi manual memerlukan pemeriksaan bukti pembayaran dan referensi.</p>
            @endif
            @if($wbMatched && $wbReasonCode === 'CAPACITY_EXACT_PROVISIONAL' && $wbState->workflow_status !== 'FINALIZED')
                <p>Seluruh sisa mutasi tertutup.</p>
            @endif
            @forelse($workbench['selectedAllocations'] as $allocation)
                <div class="wb-system-line">
                    <strong>{{ $allocation['document'] ?? 'Jurnal SAP' }}</strong>
                    <span>JE {{ $allocation['gl_key'] }} · {{ $allocation['phase'] }}</span>
                    <strong class="faros-amount">{{ $dashboardAmounts->money($allocation['amount'], $selected->currency_code) }}</strong>
                </div>
            @empty
                <p>Rincian alokasi belum tersedia.</p>
            @endforelse
            @if($workbench['selectedAllocations'])
                @php
                    $allocatedTotal = \App\Support\Decimal::sum(array_column($workbench['selectedAllocations'], 'amount'));
                @endphp
                <div class="wb-system-line"><strong>Total alokasi</strong><strong class="faros-amount">{{ $dashboardAmounts->money($allocatedTotal, $selected->currency_code) }}</strong></div>
                <div class="wb-system-line"><span>Sisa mutasi</span><strong class="faros-amount">{{ $dashboardAmounts->money(\App\Support\Decimal::sub($bankAmount, $allocatedTotal), $selected->currency_code) }}</strong></div>
            @endif
            @include('workspace.pages.bank-allocation-actions')
        </section>
    @endif
    @if($wbMatched || $workbench['selectedAllocations'])
        @include('workspace.pages.bank-matched-relations')
    @endif
    @foreach($workbench['sharedMutations'] ?? [] as $sharedGl => $members)
        <section class="wb-box" data-bank-shared-journal="{{ $sharedGl }}">
            <h3>Mutasi pada JE {{ $sharedGl }}</h3>
            @foreach($members as $member)
                <div class="wb-system-line" @if($member->id === $selected->id) aria-current="true" @endif>
                    <span>{{ \Carbon\CarbonImmutable::parse($member->transaction_date)->locale('id')->translatedFormat('d M Y') }}</span>
                    <a class="control-link" data-premium-nav href="{{ request()->fullUrlWithQuery(['bank_transaction_id'=>$member->id, 'matching_status'=>null, 'gl_key'=>null, 'page'=>null, 'case_id'=>null, 'candidate_page'=>null]) }}">{{ $member->description ?: 'Mutasi #'.substr($member->id,0,8) }}@if($member->reference)<small>{{ $member->reference }}</small>@endif</a>
                    <strong class="faros-amount">{{ $dashboardAmounts->money(\App\Support\Decimal::sub($member->credit_amount,$member->debit_amount),$member->currency_code) }}</strong>
                </div>
            @endforeach
        </section>
    @endforeach
    @if($wbManual)
        <details id="bank-manual-allocation" class="wb-allocation-disclosure" data-bank-allocation-disclosure>
            <summary>Alokasi Manual</summary>
            @include('workspace.pages.bank-workbench-allocation')
        </details>
    @endif
    <div class="wb-recommendation-evidence">
    @if(isset($workbench['resultPayload']['group']))
    <section class="wb-box">
        <h3><x-ui.icon name="layers" :size="20"/> Alokasi Grup</h3>
        @include('workspace.pages.bank-group-details', ['group' => $workbench['resultPayload']['group']])
    </section>
    @elseif(!$wbMatched)
    <section class="wb-box">
        <header class="wb-candidates-heading">
            <h3><x-ui.icon name="search" :size="19"/> Rekomendasi Kandidat SAP <span class="wb-candidate-count">{{ $workbench['candidates']->total() }}</span></h3>
        </header>
        <div class="workspace-compact-scroll" role="region" aria-label="Rekomendasi kandidat SAP" tabindex="0">
        @forelse($workbench['candidates'] as $candidate)
            @if(isset($candidate->payload['group']))
                @if(! $candidate->eligible)
                    <article class="wb-recommendation" data-recommendation="{{ $candidate->id }}">
                        <header><strong>{{ $wbState?->reconciliation_case_id ? 'Usulan grup awal' : 'Usulan grup · Perlu Review' }}</strong></header>
                        @include('workspace.pages.bank-group-details', ['group' => $candidate->payload['group']])
                    </article>
                @endif
                @continue
            @endif
            @php
                $p = $candidate->payload;
                $bp = $workbench['partnerLabels'][$p['key']] ?? $p['business_partner_evidence'] ?? null;
                $referencePoints = $p['confidence']['components']['reference'] ?? null;
                $referenceWeight = $workbench['scoreWeights']['reference'] ?? 0;
                $showReferencePreview = config('v2.bank_reference_score_preview') === true && $referencePoints !== null && $referencePoints < $referenceWeight;
                $displayScore = $showReferencePreview ? $p['confidence']['score'] + $referenceWeight - $referencePoints : $p['confidence']['score'];
                $documentType = match ($p['document_type']) {
                    'IncomingPayments' => 'Penerimaan',
                    'VendorPayments' => 'Pembayaran',
                    'JournalEntries' => 'Jurnal',
                    'GROUP_PROPOSAL' => 'Usulan gabungan',
                    default => $p['document_type'],
                };
                $systemPick = ($workbench['resultPayload']['matching_status'] ?? null) === 'MATCHED'
                    && ($workbench['resultPayload']['selected_economic_key'] ?? null) === $candidate->economic_key;
                $classification = match ($p['cash_classification'] ?? null) {
                    'bank_fee' => 'Biaya bank',
                    'interest_income' => 'Pendapatan bunga',
                    'interest_expense' => 'Beban bunga',
                    'refund_in', 'refund_out' => 'Pengembalian dana',
                    'account_payment' => 'Pembayaran ke akun GL',
                    'customer_payment_on_account' => 'Pembayaran pelanggan belum dialokasikan',
                    'vendor_payment_on_account' => 'Pembayaran pemasok belum dialokasikan',
                    default => null,
                };
            @endphp
            <article @class(['wb-recommendation', 'top' => $candidate->rank === 1]) data-recommendation="{{ $candidate->id }}">
                <header class="wb-candidate-header">
                    <div class="wb-doc-copy">
                        <h4>{{ $documentType }}@unless(isset($p['group_allocations'])) #{{ $p['document_type'] === 'JournalEntries' ? $p['journal_key'] : \App\Support\SapDocumentNumbers::label($p['doc_num'] ?? null) }}@endunless</h4>
                        <div class="wb-candidate-meta">
                            <time datetime="{{ $p['date'] }}">{{ \Carbon\Carbon::parse($p['date'])->locale('id')->translatedFormat('d M Y') }}</time>
                            <span>Jurnal {{ $p['journal_key'] }}</span>
                        </div>
                    </div>
                    <div class="wb-doc-score">
                        <strong><span class="faros-amount">{{ $p['currency'] }} {{ $dashboardAmounts->money($p['amount'], '') }}</span></strong>
                        <div class="wb-candidate-badges">
                            @if($candidate->rank === 1)
                                <span @class(['wb-status', $systemPick ? 'green' : 'amber'])>{{ $systemPick ? 'Pilihan sistem' : 'Kandidat teratas' }}</span>
                            @endif
                            <span class="wb-candidate-score" title="{{ $showReferencePreview ? 'Skor sementara' : 'Skor kecocokan' }}">{{ $displayScore }}/100{{ $showReferencePreview ? ' sementara' : '' }}</span>
                        </div>
                    </div>
                </header>
                <div class="wb-candidate-party">
                    @include('workspace.pages.bank-business-partner', ['bp' => $bp, 'legacyCode' => $p['business_partner'] ?? null])
                    @if(($p['business_partner_verification']['method'] ?? null) === 'sap_invoice_payee')
                        <p class="wb-candidate-classification">Penerima transfer cocok dengan Invoice AP #{{ \App\Support\SapDocumentNumbers::label($p['invoice_payee']['invoice_number'] ?? null) }}</p>
                    @elseif(($p['business_partner_verification']['method'] ?? null) === 'account_transfer_fee')
                        <p class="wb-candidate-classification">Biaya transfer dan nama penerima cocok dengan uraian jurnal SAP.</p>
                    @elseif(($p['business_partner_verification']['method'] ?? null) === 'account_travel_claim')
                        <p class="wb-candidate-classification">Nama penerima dan tujuan perjalanan dinas cocok dengan uraian jurnal SAP.</p>
                    @endif
                    @if($classification && !isset($p['group_allocations']))
                        <p class="wb-candidate-classification">{{ $classification }}</p>
                    @endif
                </div>
                @if($wbCanPrepareAllocation && !$wbAdvisoryGroup)<button type="button" class="control-button wb-use" data-use-bank-candidate data-bank-id="{{ $selected->id }}" data-gl-key="{{ $p['key'] }}" data-amount="{{ $p['suggested_amount'] }}" @disabled($wbLabel['stale']||isset($p['group_allocations'])||($p['date'] ?? $cutoff)>$cutoff||\App\Support\Decimal::cmp($p['suggested_amount'],'0')<=0)>Gunakan untuk alokasi</button>
                @if($wbLabel['stale'])<p class="wb-footnote" role="status">Kandidat dapat digunakan setelah bukti untuk periode ini diperbarui.</p>@endif
                @if(!$wbLabel['stale'] && ($p['date'] ?? $cutoff) > $cutoff)<p class="wb-footnote">Tanggal jurnal melewati akhir periode tampilan.</p>@endif
                @endif
                @if($card = ($workbench['cardEvidence'][$candidate->id] ?? null))
                <a class="control-link" href="{{ route('workspace.show', ['module'=>'statements', 'tab'=>'Kartu Kredit', 'mode'=>'operational', 'document'=>$card['statement_id']]) }}">Bukti pembayaran kartu ••••{{ $card['last_four'] }}</a>
                @endif
                @include('workspace.pages.bank-score-breakdown')
                <details class="wb-explain">
                    <summary>Syarat kecocokan dan dokumen terkait</summary>
                    <dl>
                        @foreach($p['hard_constraints'] as $constraint => $pass)
                            <div>
                                <dt>{{ match ($constraint) {
                                    'namespace_currency' => 'Mata uang sama',
                                    'direction' => 'Arah mutasi sama',
                                    'within_seven_days_and_cutoff' => 'Tanggal dalam batas pencocokan',
                                    'positive_capacity' => 'Sisa alokasi tersedia',
                                    'exact_residual_amount' => 'Nominal sisa sama',
                                    'strong_reference' => 'Referensi cocok',
                                    'verified_relationship' => 'Hubungan dokumen terverifikasi',
                                    'invoice_payee_consistent' => 'Penerima transfer sesuai invoice',
                                    'search_coverage_complete' => 'Cakupan pencarian lengkap',
                                    'group_sum_exact' => 'Total gabungan sama',
                                    'requires_manual_review' => 'Dapat diproses otomatis',
                                    default => str_replace('_', ' ', $constraint),
                                } }}</dt>
                                <dd class="{{ $pass ? 'wb-positive' : 'wb-negative' }}">{{ $constraint === 'strong_reference' && ($p['reference_verification']['waived'] ?? false) ? 'Pengecualian sementara' : ($pass ? 'Terpenuhi' : 'Belum terpenuhi') }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    <p>Referensi SAP {{ implode(' · ', $p['references'] ?? []) ?: 'tidak tersedia' }}</p>
                    @foreach($p['document_links'] ?? [] as $link)
                        <p>Invoice DocNum {{ \App\Support\SapDocumentNumbers::paymentLink($workbench['documentNumbers'] ?? [], $link) }} · {{ $link['InvoiceType'] ?? 'Tipe belum tersedia' }} · {{ $link['SumApplied'] ?? 'Nilai belum tersedia' }}</p>
                    @endforeach
                </details>
                @if(!$wbAdvisoryGroup && ($abilities['submit'] ?? false) && $workbench['manualAllowed'] && app(\App\Services\Reconciliation\ManualBankCandidateReview::class)->supports($p))
                    <details class="wb-manual-review">
                        <summary>Review rekomendasi ini</summary>
                        <p>Referensi otomatis belum cocok. Periksa dokumen asli sebelum mengajukan alokasi.</p>
                        <form method="post" action="{{ route('bank.matching.manual', $workbench['result']->id) }}" data-pending-form data-manual-candidate-review>
                            @include('workspace.pages.v2.source-fields')
                            <input type="hidden" name="candidate_id" value="{{ $candidate->id }}">
                            <input type="hidden" name="state_version" value="{{ $wbState->version }}">
                            <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                            <label><input type="checkbox" name="evidence_reviewed" value="1" required> Saya telah memeriksa bukti bank dan SAP.</label>
                            <button type="submit" class="control-button control-primary" data-pending-label="Memeriksa bukti…">Ajukan review alokasi</button>
                        </form>
                    </details>
                @endif
            </article>
        @empty
            <p class="ops-empty">{{ $wbSearchPending ? 'Pencarian bukti SAP sedang berlangsung.' : ($wbLatestRun?->status === 'completed' ? 'Belum ada kandidat terverifikasi untuk mutasi ini.' : 'Pencarian kandidat SAP untuk mutasi ini belum selesai.') }}</p>
        @endforelse
        @if($workbench['partnerPending']??false)<p class="control-caption" role="status">Nama dan jenis pihak SAP sedang disiapkan.</p>@endif
        </div>
    </section>
    @endif
    <details id="wb-evidence" class="wb-box wb-evidence">
        <summary>Bukti dan referensi</summary>
        <dl>
            <dt>Snapshot SAP</dt><dd>#{{ substr($snapshot->id,0,8) }} · {{ $snapshot->period_start }} – {{ $snapshot->period_end }}</dd>
            <dt>Cut-off bukti</dt><dd>{{ $workbench['evidenceCutoff'] }}</dd>
            <dt>GL bank</dt><dd><x-ui.gl-account :code="$account->gl_account" :source-id="$account->sap_data_source_id" :snapshot-id="$snapshot?->id" /></dd>
            <dt>Sumber</dt><dd>Perusahaan #{{ $account->company_id }} · Sumber #{{ $account->sap_data_source_id }} · {{ $environment }}</dd>
        </dl>
        @if($document = $workbench['statementDocuments'][$selected->approved_statement_snapshot_id] ?? null)<a class="control-link" href="{{ route('intake.download',$document['import_id']) }}">Rekening koran asli ↗</a>@endif
        @if($wbManualCase && !$wbCanOpenReview && !$wbBatchCase)<a class="control-link" href="{{ request()->fullUrlWithQuery(['case_id'=>$wbState->reconciliation_case_id]) }}#bank-review-approval">Buka kasus &amp; approval ↗</a>@endif
    </details>
    </div>
    @if($wbState?->workflow_status==='ON_HOLD')<p class="control-feedback">Transaksi ditahan. Hold harus ditangani melalui task/review yang berwenang; otomatisasi tidak membuka hold.</p>@endif
    @else<p class="ops-empty">Pilih mutasi pada daftar untuk melihat detail dan rekomendasi sistem.</p>@endif
</section>
</div>
