@php
    $parts = collect($group['allocations'])->groupBy('bank_transaction_id');
    $journals = $group['journals'];
    $money = fn ($amount) => app(\App\Support\OperationalDashboard::class)->money($amount, $account->currency_code);
@endphp
<details class="wb-explain" data-bank-matching-group>
    <summary>{{ $parts->count() }} mutasi → {{ count($journals) }} baris GL · <span class="faros-amount">{{ $money(\App\Support\Decimal::sum(array_column($group['allocations'], 'amount'))) }}</span></summary>
    <p>{{ match ($group['basis']) {
        'sap_breakdown' => 'Nominal mutasi sesuai dengan rincian di pembayaran atau jurnal SAP.',
        'affiliate_batch' => 'Debit berurutan menutup satu pembayaran afiliasi pada tanggal yang sama.',
        'card_payment_fee' => 'Debit dan biaya admin memiliki tujuan BI-FAST yang sama. Jurnal SAP mengaitkan keduanya ke kartu yang sama.',
        default => 'Rincian bank dan jurnal menunjukkan nominal pokok serta biaya yang terkait.',
    } }}</p>
    @if($proof = $group['affiliate_proof'] ?? null)
        <p>Nama {{ $proof['name'] }} terkait dengan kode afiliasi {{ $proof['alias'] }} dari histori OP SAP {{ implode(', ', array_column($proof['payments'], 'doc_num')) }}.</p>
    @endif
    @if($proof = $group['card_fee_proof'] ?? null)
        <p>Kartu {{ $proof['issuer'] }} · ••••{{ $proof['last_four'] }} · Jurnal admin {{ $proof['fee_journal'] }}</p>
    @endif
    @if(isset($group['review_reason']))
        <p>{{ match ($group['review_reason']) {
            'ambiguous_components' => 'Ada lebih dari satu cara memilih mutasi atau memasangkan biaya grup ini.',
            'competing_candidate' => 'Mutasi atau jurnal ini juga didukung oleh kandidat lain.',
            'existing_case_or_hold' => 'Anggota grup terkait kasus rekonsiliasi atau sedang ditahan.',
            'reservation_conflict' => 'Sebagian kapasitas grup masih dicadangkan untuk pencocokan lain.',
            'final_allocation' => 'Sebagian nominal sudah termasuk alokasi final.',
            'bank_component_changed' => 'Nominal atau arah mutasi tidak sesuai dengan jumlah alokasi grup.',
            'journal_component_changed' => 'Nominal alokasi grup tidak sama dengan kapasitas penuh jurnal.',
            default => 'Grup ini perlu diperiksa.',
        } }}</p>
    @endif
    @foreach($parts as $bankId => $legs)
        <p><strong>Mutasi #{{ substr($bankId, 0, 8) }}</strong>
            @if(isset($group['bank_members'][$bankId]))
                · {{ $group['bank_members'][$bankId]['description'] }}
            @endif
        </p>
        <ul>
            @foreach($legs as $leg)
                @php
                    $journal = $journals[$leg['gl_key']];
                @endphp
                <li>JE {{ $leg['gl_key'] }} · <span class="faros-amount">{{ $money($leg['amount']) }}</span>
                    @if($journal['doc_num'])
                        · {{ $journal['document_type'] === 'IncomingPayments' ? 'IP' : 'OP' }} {{ $journal['doc_num'] }}
                    @endif
                    @if($journal['description']) · {{ $journal['description'] }} @endif
                </li>
            @endforeach
        </ul>
    @endforeach
    @if($canDraftGroup ?? false)
        <form method="post" action="{{ route('bank.create') }}" data-pending-form>
            @include('workspace.pages.v2.source-fields')
            <input type="hidden" name="kind" value="matching">
            <input type="hidden" name="bank_account_id" value="{{ $account->id }}">
            <input type="hidden" name="sap_snapshot_id" value="{{ $snapshot->id }}">
            <input type="hidden" name="cutoff" value="{{ $cutoff }}">
            <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
            @foreach($group['allocations'] as $i => $leg)
                @foreach($leg as $field => $value)
                    <input type="hidden" name="allocations[{{ $i }}][{{ $field }}]" value="{{ $value }}">
                @endforeach
            @endforeach
            <button type="submit" class="control-button" data-pending-label="Memeriksa bukti…">Buat Draft Grup</button>
        </form>
    @endif
</details>
