<div class="bank-document-rollup" data-bank-document-summary>
    <dl class="bank-document-rollup-grid">
        <div>
            <dt>Mutasi terkait temuan</dt>
            <dd><strong>{{ $summary['mutations'] }} mutasi</strong></dd>
            @if($summary['mutations'])<dd><span class="faros-amount">{{ $money($summary['mutation_amount']) }}</span></dd>@endif
            @if($summary['candidates'])<dd>{{ $summary['candidates'] }} kandidat</dd>@endif
        </div>
        <div>
            <dt>Jurnal GL</dt>
            <dd><strong>{{ $summary['journals'] }} JE · {{ $summary['gl_lines'] }} baris</strong></dd>
            <dd>Nominal baris <span class="faros-amount">{{ $money($summary['gl_amount']) }}</span></dd>
        </div>
        <div>
            <dt>Payment SAP</dt>
            <dd><strong>{{ $summary['incoming_payments'] }} IP · {{ $summary['outgoing_payments'] }} OP</strong></dd>
            @if($summary['payment_amount'] !== null)
                <dd>{{ $summary['unknown_payment_amounts'] ? 'Subtotal ' : '' }}<span class="faros-amount">{{ $money($summary['payment_amount']) }}</span></dd>
            @endif
            @if($summary['unknown_payment_amounts'])
                <dd>{{ $summary['unknown_payment_amounts'] }} nominal belum tersedia</dd>
            @endif
        </div>
        <div>
            <dt>Dokumen terkait</dt>
            <dd><strong>{{ $summary['ar_documents'] }} AR · {{ $summary['ap_documents'] }} AP</strong></dd>
        </div>
    </dl>
    @if($summary['bank_remaining'] !== null)
        <p>Sisa jurnal tanpa mutasi <strong><span class="faros-amount">{{ $money($summary['bank_remaining']) }}</span></strong></p>
    @endif
    @if($summary['mutation_remaining'] !== null)
        <p>Sisa mutasi yang perlu diperiksa <strong><span class="faros-amount">{{ $money($summary['mutation_remaining']) }}</span></strong></p>
    @endif
    <details class="bank-document-rollup-actions">
        <summary>Rekomendasi untuk {{ $total }} temuan</summary>
        <ul role="list">
            @foreach($summary['recommendations'] as $title => $count)
                <li><strong>{{ $count }}</strong> · {{ $title }}</li>
            @endforeach
        </ul>
    </details>
</div>
