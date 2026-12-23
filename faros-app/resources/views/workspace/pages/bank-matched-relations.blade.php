@php
    $allocatedKeys = array_column($workbench['selectedAllocations'], 'gl_key');
    $document = $workbench['allocationDocument'] ?? [];
    $relatedDocuments = $document['group']['journals'] ?? $document['group_allocations'] ?? [$document];
    $relatedDocuments = collect($relatedDocuments)->filter(fn($item, $key) => in_array($item['key'] ?? $key, $allocatedKeys, true));
    $journalTrace = $workbench['matchingJournalTrace'] ?? ['journals' => [], 'state' => null];
    $findingContext = ['module' => 'bank', 'tab' => 'Selisih & Issue', 'company_id' => $account->company_id,
        'source_id' => $account->sap_data_source_id, 'environment' => $environment, 'account_id' => $account->id,
        'period_start' => $start, 'period_end' => $cutoff, 'bank_transaction_id' => $selected->id];
    $relationCodes = [];
    foreach ($journalTrace['journals'] as $journal) {
        array_push($relationCodes, ...array_column($journal['lines'] ?? [], 'account'));
    }
    $relationNames = app(\App\Support\GlAccountLabel::class)->names(auth()->user(), $relationCodes, $account->sap_data_source_id, $snapshot->id);
    $relationAmount = app(\App\Support\OperationalDashboard::class)->amount(...);
@endphp
@if($relatedDocuments->isNotEmpty() || $journalTrace['journals'] || $workbench['selectedAllocations'])
<section class="wb-box" data-bank-matched-relations>
    <header>
        <h3><x-ui.icon name="layers" :size="20"/> Relasi Dokumen SAP</h3>
        <a class="control-link" data-premium-nav data-matching-findings-link href="{{ route('workspace.show', $findingContext) }}#selisih-bank-sap">Lihat Temuan</a>
    </header>
    @foreach($journalTrace['journals'] as $journalKey => $journal)
        @php
            $relationDialog = 'matching-journal-'.$loop->index;
        @endphp
        <div class="wb-system-line">
            <strong>JE {{ $journalKey }}</strong>
            <span>{{ implode(' · ', $journal['documents'] ?? []) ?: 'Jurnal GL' }}</span>
            <button class="control-link" type="button" data-control-dialog="{{ $relationDialog }}" aria-controls="{{ $relationDialog }}" aria-haspopup="dialog">Rincian JE</button>
        </div>
        <dialog id="{{ $relationDialog }}" class="control-dialog wb-relations-dialog" aria-labelledby="{{ $relationDialog }}-title">
            <header class="wb-system-line">
                <h2 id="{{ $relationDialog }}-title">Relasi SAP · JE {{ $journalKey }}</h2>
                <button class="control-button" type="button" data-control-close>Tutup</button>
            </header>
            <p>{{ $selected->description }}</p>
            <p><strong>{{ \Carbon\CarbonImmutable::parse($selected->transaction_date)->locale('id')->translatedFormat('d M Y') }}</strong> · <span class="faros-amount">{{ $dashboardAmounts->money($bankAmount, $selected->currency_code) }}</span></p>
            <ul>@foreach($journal['documents'] ?? [] as $reference)<li>{{ $reference }}</li>@endforeach</ul>
            <p class="control-caption">Debit dan kredit dalam mata uang lokal SAP</p>
            <div class="control-scroll">
                <table data-matching-journal-lines>
                    <thead><tr><th scope="col">Baris</th><th scope="col">Akun GL</th><th scope="col">Debit</th><th scope="col">Kredit</th></tr></thead>
                    <tbody>@foreach($journal['lines'] ?? [] as $line)
                        <tr><td>{{ $line['line'] ?? '—' }}</td>
                            <td>{{ filled($line['account']) ? $line['account'].' · '.($relationNames[$line['account']] ?? 'Nama akun belum tersedia') : '—' }}</td>
                            <td class="faros-amount">{{ $line['debit'] === null ? '—' : $relationAmount($line['debit']) }}</td>
                            <td class="faros-amount">{{ $line['credit'] === null ? '—' : $relationAmount($line['credit']) }}</td></tr>
                    @endforeach</tbody>
                </table>
            </div>
            <p><a class="control-link" data-premium-nav href="{{ route('workspace.show', $findingContext) }}#selisih-bank-sap">Lihat Temuan untuk mutasi ini</a></p>
        </dialog>
    @endforeach
    @if($journalTrace['state'])<p class="control-caption" role="status">Rincian jurnal belum tersedia. Relasi tersimpan tetap ditampilkan di bawah.</p>@endif
    @foreach($relatedDocuments as $key => $document)
        @php
            $journalKey = $document['key'] ?? $key;
            $documentType = match($document['document_type'] ?? null) {
                'IncomingPayments' => 'IP',
                'VendorPayments' => 'OP',
                default => 'JE',
            };
            $documentNumber = $documentType === 'JE' ? ($document['journal_key'] ?? $journalKey) : \App\Support\SapDocumentNumbers::label($document['doc_num'] ?? null);
            $partner = $workbench['partnerLabels'][$journalKey] ?? $document['business_partner_evidence'] ?? null;
        @endphp
        @if(empty($journalTrace['journals'][$document['journal_key'] ?? explode(':', $journalKey)[0]]['documents']))
        <div class="wb-system-line">
            <strong>{{ $documentType }} #{{ $documentNumber }}</strong>
            <span>JE {{ $journalKey }}@if(!empty($document['date'])) · {{ \Carbon\CarbonImmutable::parse($document['date'])->translatedFormat('d M Y') }}@endif</span>
        </div>
        @endif
        @if($partner)
            @include('workspace.pages.bank-business-partner', ['bp' => $partner, 'legacyCode' => $document['business_partner'] ?? null])
        @endif
        @foreach(empty($journalTrace['journals'][$document['journal_key'] ?? explode(':', $journalKey)[0]]['documents']) ? ($document['document_links'] ?? []) : [] as $link)
            <div class="wb-system-line">
                <span>Invoice · {{ \App\Support\SapDocumentNumbers::reference(\App\Support\SapDocumentNumbers::paymentLink($workbench['documentNumbers'] ?? [], $link)) }}</span>
                <span>{{ $link['InvoiceType'] ?? '' }}</span>
            </div>
        @endforeach
        @if(!empty($document['references']))<p class="control-caption">Referensi SAP {{ implode(' · ', $document['references']) }}</p>@endif
    @endforeach
</section>
@endif
