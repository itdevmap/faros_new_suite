@php
    $currentBankId = ($selected ?? null)?->id;
    $parts = collect($group['allocations'])->groupBy('bank_transaction_id')
        ->sortBy(fn ($legs, $bankId) => $bankId === $currentBankId ? 0 : 1);
    $journals = $group['journals'];
    $money = fn ($amount) => app(\App\Support\OperationalDashboard::class)->money($amount, $account->currency_code);

@endphp
<details class="wb-explain" data-bank-matching-group>
    <summary>{{ $parts->count() }} mutasi → {{ count($journals) }} baris GL · <span class="faros-amount">{{ $money($group['bank_net'] ?? \App\Support\Decimal::sum(array_column($group['allocations'], 'amount'))) }}</span>
    </summary>
    <p>{{ match ($group['basis']) {
        'sap_breakdown' => 'Nominal mutasi sesuai dengan rincian di pembayaran atau jurnal SAP.',
        'affiliate_batch' => 'Debit berurutan menutup satu pembayaran afiliasi pada tanggal yang sama.',
        'card_payment_fee' => 'Debit dan biaya admin memiliki tujuan BI-FAST yang sama. Jurnal SAP mengaitkan keduanya ke kartu yang sama.',
        'split_receipt' => 'Beberapa setoran satu tanggal berjumlah sama dengan satu penerimaan SAP.',
        'receipt_components' => 'Nominal tiap setoran sama dengan rincian penerimaan SAP.',
        'combined_receipt' => 'Satu setoran berjumlah sama dengan gabungan penerimaan SAP pada tanggal yang sama.',
        'card_net_review' => 'Debit bank sama dengan pokok dan biaya SAP setelah dikurangi kredit kartu.',
        'one_to_many' => 'Satu mutasi dipasangkan dengan beberapa baris jurnal SAP.',
        'many_to_one' => 'Beberapa mutasi dipasangkan dengan satu baris jurnal SAP.',
        'many_to_many' => 'Beberapa mutasi dipasangkan dengan beberapa baris jurnal SAP.',
        default => 'Rincian mutasi dan jurnal yang diusulkan dalam grup ini.',
    } }}</p>
    @if(($group['settlement_evidence'] ?? null) === 'shared_reference')
        <p>Referensi bank dan SAP sama untuk seluruh anggota grup.</p>
    @elseif(($group['settlement_evidence'] ?? null) === 'verified_sender')
        <p>Identitas pengirim pada tiap setoran terhubung ke pelanggan SAP.</p>
    @endif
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
            'group_reference_unproven' => 'Cocokkan bukti setoran atau referensi transfer dengan dokumen SAP untuk mengonfirmasi grup.',
            'card_settlement_unproven' => 'Periksa tagihan dan bukti pembayaran kartu untuk memastikan kredit diterapkan pada pembayaran ini.',
            default => 'Grup ini perlu diperiksa.',
        } }}</p>
    @endif
    @foreach($parts as $bankId => $legs)
        <p><strong>{{ $bankId === $currentBankId ? 'Mutasi ini' : 'Mutasi' }} #{{ substr($bankId, 0, 8) }}</strong>
            @if(isset($group['bank_members'][$bankId]))
                · {{ $group['bank_members'][$bankId]['description'] }}
            @endif
        </p>
        <ul>
            @foreach($legs as $leg)
                @php
                    $journal = $journals[$leg['gl_key']];
                @endphp
                <li>JE {{ $leg['gl_key'] }} · <span class="faros-amount">{{ $money($leg['signed_amount'] ?? $leg['amount']) }}</span>
                    @if($journal['doc_num'])
                        · {{ $journal['document_type'] === 'IncomingPayments' ? 'IP' : 'OP' }} {{ $journal['doc_num'] }}
                    @endif
                    @if($journal['description']) · {{ $journal['description'] }} @endif
                </li>
            @endforeach
        </ul>
    @endforeach
</details>
