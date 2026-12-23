@php
    $module = $issue['document_module'];
    $dialog = 'bank-document-sap-'.$loop->iteration;
    $detail = $issue['sap_detail'];
    $document = $detail['document'];
    $analysisContext = array_replace($documentContext, [
        'snapshot_id' => $issue['document_snapshot_id'], 'cutoff' => $issue['document_cutoff'],
    ]);
    $documentUrl = fn ($reference) => route('workspace.show', $analysisContext + [
        'module' => $reference['module'], 'tab' => $reference['tab'], 'document_key' => $reference['key'],
    ]);
    $transaction = $issue['bank_transactions'][0];
    $journalUrl = $glContext['tab'] === 'Matching'
        ? route('workspace.show', $glContext + ['bank_transaction_id' => $transaction['id'], 'gl_key' => $issue['line']])
        : null;
    $mutationContext = $transaction['date'] < $issueSnapshot->period_start
        ? array_replace($bankContext, ['snapshot_id' => null, 'period_start' => $transaction['date'], 'period_end' => $transaction['date'], 'cutoff' => $transaction['date']])
        : $bankContext;
    $invoiceCount = count($issue['invoice_observations']);
@endphp
<tr data-bank-document-module="{{ $module }}">
    <td>
        <div class="bank-document-cell">
            <a class="control-link" data-premium-nav href="{{ route('workspace.show', $mutationContext + ['bank_transaction_id' => $transaction['id']]) }}">Mutasi #{{ substr($transaction['id'], 0, 8) }}</a>
            <small class="bank-document-meta">{{ $issue['cash_flow_module'] === 'ar' ? 'Dana masuk' : 'Dana keluar' }} · <time datetime="{{ $transaction['date'] }}">{{ \Carbon\CarbonImmutable::parse($transaction['date'])->locale('id')->translatedFormat('j M Y') }}</time> · <span class="faros-amount">{{ $money($transaction['amount']) }}</span></small>
        </div>
    </td>
    <td>
        <div class="bank-document-cell">
            @if($journalUrl)
                <a class="control-link" data-premium-nav href="{{ $journalUrl }}">JE {{ $issue['line'] }}</a>
            @else
                <strong>JE {{ $issue['line'] }}</strong>
            @endif
            <small class="bank-document-meta">{{ $issue['bank_status'] === 'Bank · Auto Matched' ? 'Cocok otomatis' : 'Cocok' }} · <span class="faros-amount">{{ $money($issue['amount']) }}</span></small>
        </div>
    </td>
    <td>
        <div class="bank-document-cell">
            @foreach(array_slice($issue['invoice_observations'], 0, 2) as $invoice)
                <div data-bank-open-invoice>
                    <a class="control-link" data-premium-nav href="{{ $documentUrl($invoice) }}">{{ $invoice['label'] }}</a>
                    <div class="bank-document-cell bank-document-meta bank-document-balance">
                        <small>Outstanding SAP <strong><span class="faros-amount">{{ $money($invoice['outstanding']) }}</span></strong> · {{ $invoice['balance_date'] }}</small>
                    </div>
                </div>
            @endforeach
            @if($invoiceCount > 2)<small class="bank-document-meta">+{{ $invoiceCount - 2 }} invoice</small>@endif
        </div>
    </td>
    <td>
        <div>
            <button type="button" class="control-button" data-control-dialog="{{ $dialog }}" aria-haspopup="dialog" aria-controls="{{ $dialog }}" aria-label="Lihat detail relasi JE {{ $issue['line'] }}">Lihat Detail</button>
            <dialog id="{{ $dialog }}" class="bank-issue-detail bank-document-modal" aria-labelledby="{{ $dialog }}-title" data-bank-document-modal>
                <header>
                    <h3 id="{{ $dialog }}-title">Relasi invoice JE {{ $issue['line'] }}</h3>
                    <form method="dialog"><button type="submit" class="control-button" autofocus>Tutup</button></form>
                </header>
                <div class="bank-document-modal-body">
                    @include('workspace.pages.bank-invoice-observations')
                    <details class="bank-document-evidence">
                        <summary>Rincian bukti transaksi</summary>
                        @include('workspace.pages.bank-document-evidence')
                    </details>
                </div>
            </dialog>
        </div>
    </td>
</tr>
