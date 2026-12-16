@php
    $detail = $issue['sap_detail'];
    $document = $detail['document'];
    $analysisContext = array_replace($documentContext, [
        'snapshot_id' => $issue['document_snapshot_id'], 'cutoff' => $issue['document_cutoff'],
    ]);
    $documentUrl = fn ($reference) => route('workspace.show', $analysisContext + [
        'module' => $reference['module'], 'tab' => $reference['tab'], 'document_key' => $reference['key'],
    ]);
@endphp
<dl class="bank-document-sap-detail">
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
    @if($document)
        <dt>Dokumen SAP</dt>
        <dd class="bank-document-detail-values">
            @if($document['tab'] && $detail['document_date'])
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
                <span>{{ $detail['total_label'] }} <strong>{{ $money($detail['total']) }}</strong></span>
            @endif
        </dd>
    @endif
    <dt>Jurnal GL</dt>
    <dd class="bank-document-detail-values">
        <a class="control-link" data-premium-nav href="{{ route('workspace.show', $glContext + ['gl_key' => $glContext['tab'] === 'Matching' ? $issue['line'] : null]) }}">JE {{ $issue['line'] }}</a>
        <time datetime="{{ $issue['date'] }}">{{ $issue['date'] }}</time>
        <span>{{ $detail['journal_side'] }} <strong>{{ $money($issue['amount']) }}</strong></span>
    </dd>
    @if($detail['journal_reference'] !== '')
        <dt>Referensi GL</dt>
        <dd>{{ $detail['journal_reference'] }}</dd>
    @endif
    @if($detail['journal_note'] !== '')
        <dt>Catatan GL</dt>
        <dd>{{ $detail['journal_note'] }}</dd>
    @endif
    @if($issue['document_cutoff'] > $until)
        <dt>Bukti AR/AP</dt>
        <dd>Per <time datetime="{{ $issue['document_cutoff'] }}">{{ $issue['document_cutoff'] }}</time></dd>
    @endif
</dl>
@if($detail['references'])
    <div class="bank-document-related">
        <strong>Dokumen terkait</strong>
        <ul role="list">
            @foreach($detail['references'] as $reference)
                <li>
                    <div class="bank-document-detail-values">
                        @if($reference['tab'] && ($reference['verified'] || $reference['date']))
                            <a class="control-link" data-premium-nav href="{{ $documentUrl($reference) }}">{{ $reference['label'] }}</a>
                        @else
                            <strong>{{ $reference['label'] }}</strong>
                        @endif
                        @if($reference['date'])
                            <time datetime="{{ $reference['date'] }}">{{ $reference['date'] }}</time>
                        @endif
                        @if($reference['verified'])
                            <span class="bank-document-status is-matched">Terverifikasi AR/AP</span>
                        @endif
                    </div>
                    @foreach($reference['allocations'] as $allocation)
                        <div class="bank-document-detail-values bank-document-meta">
                            <span>Alokasi SAP</span>
                            @if($allocation['date'])
                                <time datetime="{{ $allocation['date'] }}">{{ $allocation['date'] }}</time>
                            @endif
                            @if($allocation['amount'] !== null)
                                <strong>{{ $money($allocation['amount']) }}</strong>
                            @endif
                        </div>
                    @endforeach
                </li>
            @endforeach
        </ul>
    </div>
@endif
