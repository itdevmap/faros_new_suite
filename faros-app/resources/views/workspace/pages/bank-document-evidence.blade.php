@if($detail)
@php
    $glMoney = fn ($amount) => $detail['journal_currency']
        ? app(\App\Support\OperationalDashboard::class)->money($amount, $detail['journal_currency'])
        : ($amount ?? '—');
@endphp
<dl class="bank-document-sap-detail">
    @if($detail['partner_label'])
    <dt>{{ $detail['partner_label'] }}</dt>
    <dd>
        @if($detail['partner_name'])
            <strong>{{ $detail['partner_name'] }}</strong>
        @endif
        @if($detail['partner_code'])
            <span @class(['bank-document-meta' => $detail['partner_name']])>{{ $detail['partner_code'] }}</span>
        @elseif(! $detail['partner_name'])
            <span class="bank-document-meta">Belum tersedia</span>
        @endif
    </dd>
    @endif
    @if($document)
        <dt>Dokumen SAP</dt>
        <dd class="bank-document-detail-values">
            @if($document['tab'] === 'Daftar Invoice' && $detail['document_date'])
                <a class="control-link" data-premium-nav href="{{ $documentUrl($document) }}">{{ $document['label'] }}</a>
            @else
                <strong>{{ $document['label'] }}</strong>
            @endif
            @if($detail['document_date'])
                <time datetime="{{ $detail['document_date'] }}">{{ $detail['document_date'] }}</time>
            @else
                <span class="bank-document-meta">Header belum tersedia pada bukti periode ini</span>
            @endif
            @if($detail['total'] !== null)
                <span>{{ $detail['total_label'] }} <strong><span class="faros-amount">{{ $money($detail['total']) }}</span></strong></span>
            @endif
        </dd>
    @endif
    <dt>Jurnal GL</dt>
    <dd class="bank-document-detail-values">
        @if($journalUrl)
            <a class="control-link" data-premium-nav href="{{ $journalUrl }}">JE {{ $issue['line'] }}</a>
        @else
            <strong>JE {{ $issue['line'] }}</strong>
        @endif
        <time datetime="{{ $issue['date'] }}">{{ $issue['date'] }}</time>
        <span>{{ $detail['journal_side'] }} <strong><span class="faros-amount">{{ $money($issue['amount']) }}</span></strong></span>
    </dd>
    @if($detail['journal_reference'] !== '')
        <dt>Referensi GL</dt>
        <dd>{{ $detail['journal_reference'] }}</dd>
    @endif
    @if($detail['counter_account'])
        <dt>Akun lawan</dt>
        <dd><x-ui.gl-account :code="$detail['counter_account']" :source-id="$issueAccount->sap_data_source_id" :snapshot-id="$issueSnapshot->id" /></dd>
    @endif
    @if($detail['journal_note'] !== '')
        <dt>Catatan GL</dt>
        <dd>{{ $detail['journal_note'] }}</dd>
    @endif
    @if($issue['document_cutoff'] > $until)
        <dt>Bukti {{ strtoupper($module) }}</dt>
        <dd>Per <time datetime="{{ $issue['document_cutoff'] }}">{{ $issue['document_cutoff'] }}</time></dd>
    @endif
</dl>
@if($detail['journal_lines'])
    <div class="control-scroll bank-document-journal" role="region" aria-label="Baris jurnal GL" tabindex="0">
        <table>
            <thead><tr><th scope="col">Baris</th><th scope="col">Akun GL</th><th scope="col">Debit</th><th scope="col">Kredit</th></tr></thead>
            <tbody>
                @foreach($detail['journal_lines'] as $line)
                    <tr>
                        <td>{{ $line['line'] ?? '—' }}</td><td><x-ui.gl-account :code="$line['account'] ?? null" :source-id="$issueAccount->sap_data_source_id" :snapshot-id="$issueSnapshot->id" /></td>
                        <td><span class="faros-amount">{{ $glMoney($line['debit']) }}</span></td><td><span class="faros-amount">{{ $glMoney($line['credit']) }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
@if($detail['references'])
    <div class="bank-document-related">
        <h4>Dokumen terkait</h4>
        <ul role="list">
            @foreach($detail['references'] as $reference)
                <li>
                    <div class="bank-document-detail-values">
                        @if($reference['tab'] === 'Daftar Invoice' && ($reference['verified'] || in_array($reference['key'], array_column($issue['invoice_observations'], 'key'), true)))
                            <a class="control-link" data-premium-nav href="{{ $documentUrl($reference) }}">{{ $reference['label'] }}</a>
                        @else
                            <strong>{{ $reference['label'] }}</strong>
                        @endif
                        @if($reference['date'])
                            <time datetime="{{ $reference['date'] }}">{{ $reference['date'] }}</time>
                        @endif
                        @if($reference['verified'])
                            <span class="bank-document-status is-matched">Terverifikasi {{ strtoupper($module) }}</span>
                        @endif
                        @if($reference['sap_invoice_status'])
                            <span class="bank-document-meta">SAP {{ $reference['sap_invoice_status'] }}</span>
                        @endif
                    </div>
                    @if(! $reference['verified'] && ! empty($reference['reference_issue']))
                        <p class="bank-document-reason">{{ \App\Services\Reconciliation\BankIssueRecommendation::referenceProblem($reference) }}</p>
                    @endif
                    @if($reference['total'] !== null || $reference['paid_at_snapshot'] !== null)
                        <div class="bank-document-detail-values bank-document-meta">
                            @if($reference['total'] !== null)<span>Total dokumen SAP <strong><span class="faros-amount">{{ $money($reference['total']) }}</span></strong></span>@endif
                            @if($reference['paid_at_snapshot'] !== null)<span>Dibayar saat snapshot <strong><span class="faros-amount">{{ $money($reference['paid_at_snapshot']) }}</span></strong></span>@endif
                        </div>
                    @endif
                    @foreach($reference['allocations'] as $allocation)
                        <div class="bank-document-detail-values bank-document-meta">
                            <span>Alokasi SAP</span>
                            @if($allocation['date'])
                                <time datetime="{{ $allocation['date'] }}">{{ $allocation['date'] }}</time>
                            @endif
                            @if($allocation['amount'] !== null)
                                <strong><span class="faros-amount">{{ $money($allocation['amount']) }}</span></strong>
                            @endif
                        </div>
                    @endforeach
                    @foreach($reference['verified_applications'] as $application)
                        <div class="bank-document-detail-values bank-document-meta">
                            <span>Alokasi terverifikasi di {{ strtoupper($module) }}</span>
                            <time datetime="{{ $application['date'] }}">{{ $application['date'] }}</time>
                            <strong><span class="faros-amount">{{ $money($application['amount']) }}</span></strong>
                        </div>
                    @endforeach
                    @if($reference['draws'])
                        <ul class="bank-document-draws" aria-label="Invoice yang memakai DP" role="list">
                            @foreach($reference['draws'] as $draw)
                                <li>
                                    <div class="bank-document-detail-values">
                                        <a class="control-link" data-premium-nav href="{{ $documentUrl($draw) }}">{{ $draw['label'] }}</a>
                                        <span class="bank-document-status is-matched">{{ $draw['matched'] ? 'Matched di '.strtoupper($draw['module']) : 'Penarikan DP terverifikasi' }}</span>
                                    </div>
                                    <div class="bank-document-detail-values bank-document-meta">
                                        <span>DP ditarik <strong><span class="faros-amount">{{ $money($draw['draw_amount']) }}</span></strong></span>
                                        <time datetime="{{ $draw['draw_date'] }}">{{ $draw['draw_date'] }}</time>
                                        @if($draw['journal'])<span>JE {{ $draw['journal'] }}</span>@endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
@endif
@endif
@foreach(['bank_transactions' => $detail ? 'Mutasi terhubung' : 'Mutasi rekening koran', 'bank_candidates' => 'Kandidat mutasi'] as $key => $heading)
    @if(!empty($issue[$key]))
        <section class="bank-document-related">
            <h4>{{ $heading }}</h4>
            <ul role="list">
                @foreach($issue[$key] as $item)
                    @php
                        $mutationContext = $issueSnapshot && $item['date'] < $issueSnapshot->period_start
                            ? array_replace($bankContext, ['snapshot_id' => null, 'period_start' => $item['date'], 'period_end' => $item['date'], 'cutoff' => $item['date']])
                            : array_replace($bankContext, ['period_start' => min($from, $item['date'])]);
                    @endphp
                    <li>
                        <div class="bank-document-detail-values">
                            <a class="control-link" data-premium-nav href="{{ route('workspace.show', $mutationContext + ['bank_transaction_id' => $item['id']]) }}">Mutasi #{{ substr($item['id'], 0, 8) }}</a>
                            <time datetime="{{ $item['date'] }}">{{ $item['date'] }}</time>
                            <strong><span class="faros-amount">{{ $money($item['signed']) }}</span></strong>
                            @if($item['reference'])<span>{{ $item['reference'] }}</span>@endif
                        </div>
                        @if($item['description'])<small class="bank-document-meta">{{ $item['description'] }}</small>@endif
                        @if(($item['partner_check'] ?? null) === 'conflict')
                            <small class="bank-document-meta"><strong>Identitas pihak berbeda.</strong> Pihak yang dikenali dari mutasi tidak sesuai dengan identitas pada dokumen SAP.</small>
                        @elseif(($item['partner_check'] ?? null) === 'ambiguous')
                            <small class="bank-document-meta"><strong>Identitas pihak perlu diperiksa.</strong> Deskripsi mutasi cocok dengan lebih dari satu identitas SAP.</small>
                        @elseif(($item['partner_check'] ?? null) === 'unverified')
                            <small class="bank-document-meta"><strong>Identitas pihak belum terverifikasi.</strong> Periksa bukti pihak pada dokumen SAP dan mutasi bank.</small>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endforeach
