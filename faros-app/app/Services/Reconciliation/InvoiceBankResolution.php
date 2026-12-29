<?php

namespace App\Services\Reconciliation;

use App\Support\Decimal as D;

/** Explains current SAP balance and bank linkage. Never posts or subtracts a payment twice. */
class InvoiceBankResolution
{
    public const LABELS = [
        'SOLVED' => 'Selesai', 'OPEN_BALANCE' => 'Masih outstanding', 'OPEN_ZERO' => 'Saldo nol, SAP masih Open',
        'CLOSED_CHECK' => 'Closed, periksa relasi bank', 'BALANCE_CHECK' => 'Saldo perlu diperiksa',
        'DETAIL_MISSING' => 'Detail invoice belum tersedia', 'CANCELED' => 'Dibatalkan',
    ];

    public function read(?array $invoice, string $module, ?string $local, string $cutoff, array $links, array $outside = []): array
    {
        $result = ['state' => 'DETAIL_MISSING', 'outstanding' => null, 'paid' => null, 'bank_applied' => null,
            'bank_complete' => false, 'reasons' => [],
            'explanation' => 'Referensi ditemukan, tetapi saldo invoice belum dapat diperiksa.',
            'next_action' => 'Lengkapi detail invoice pada snapshot sumber, lalu muat ulang.'];
        if (! $invoice) {
            return $result;
        }
        $p = app($module === 'ar' ? ArPortfolio::class : ApPortfolio::class)->invoice($invoice, $invoice['DocCurrency'] ?? '', $local, $cutoff);
        $result['outstanding'] = $p['open'];
        $result['paid'] = $p['paid'];
        $result['reasons'] = array_values(array_unique(array_map(DocumentSourceFacts::portfolioReason(...), $p['reasons'])));
        if (app(DocumentSourceFacts::class)->excluded($invoice)) {
            return array_replace($result, ['state' => 'CANCELED', 'explanation' => 'Dokumen dibatalkan di SAP.', 'next_action' => 'Dikeluarkan dari daftar tindak lanjut aktif.']);
        }
        $all = [...$links, ...$outside];
        $gl = $applications = $payments = [];
        foreach ($all as $pair) {
            $gl[$pair['gl_key']] ??= ['used' => '0.0000', 'total' => $pair['gl_amount'] ?? null];
            $gl[$pair['gl_key']]['used'] = D::add($gl[$pair['gl_key']]['used'], $pair['amount']);
            if (isset($pair['document_amount'])) {
                $applications[$pair['document_family'].':'.$pair['document_key']] = $pair['document_amount'];
            }
            if (isset($pair['payment_key'])) {
                $payments[$pair['payment_key']] ??= ['used' => '0.0000', 'cash' => $pair['payment_cash'] ?? null];
                $payments[$pair['payment_key']]['used'] = D::add($payments[$pair['payment_key']]['used'], $pair['amount']);
            }
        }
        $result['bank_complete'] = $gl !== [] && ! array_filter($gl, fn ($line) => $line['total'] === null || D::cmp($line['used'], $line['total']) !== 0);
        // Existing bank/GL capacity proofs are sufficient when optional payment
        // cash-component fields were not downloaded. Unknown is not a conflict.
        if (array_filter($payments, fn ($payment) => $payment['cash'] !== null && (D::cmp($payment['cash'], '0') <= 0 || D::cmp($payment['used'], $payment['cash']) !== 0))) {
            $result['bank_complete'] = false;
        }
        if ($applications) {
            $result['bank_applied'] = D::sum($applications);
        }
        if ($p['open'] === null) {
            return array_replace($result, ['state' => 'BALANCE_CHECK',
                'explanation' => 'Status SAP dan saldo sumber belum cukup konsisten untuk menyatakan selesai.',
                'next_action' => 'Periksa rincian saldo dan bukti SAP pada invoice; jangan menganggap nilainya nol.']);
        }
        if (D::cmp($p['open'], '0') > 0) {
            return array_replace($result, ['state' => 'OPEN_BALANCE',
                'explanation' => $all ? 'Mutasi terkait sudah tercatat, tetapi invoice masih mempunyai saldo di SAP.' : 'Invoice masih mempunyai saldo dan belum ada pasangan mutasi yang terbukti.',
                'next_action' => $all ? 'Tindak lanjuti pelunasan sisa invoice. Pembayaran yang sudah masuk SAP tidak dikurangi lagi dari outstanding.' : 'Periksa pembayaran, CM/DP atau JE terkait dan cocokkan mutasinya melalui Matching.']);
        }
        if (($invoice['DocumentStatus'] ?? null) === 'bost_Open') {
            return array_replace($result, ['state' => 'OPEN_ZERO',
                'explanation' => 'Saldo invoice sudah nol, tetapi dokumennya masih Open pada sumber SAP.',
                'next_action' => 'Periksa status penutupan dokumen di SAP; FAROS tidak menutup dokumen SAP.']);
        }
        if (($invoice['DocumentStatus'] ?? null) === 'bost_Close' && $result['bank_complete']) {
            return array_replace($result, ['state' => 'SOLVED',
                'explanation' => 'Invoice Closed, outstanding nol, dan baris GL pada relasi bank telah teralokasi penuh.',
                'next_action' => 'Selesai untuk saldo SAP dan hubungan bank yang ditampilkan. Approval dokumen tetap mengikuti modul asal.']);
        }

        return array_replace($result, ['state' => 'CLOSED_CHECK',
            'explanation' => $all ? 'Saldo SAP nol; alokasi bank pada relasi ini belum terbukti penuh.' : 'Saldo SAP nol; pasangan bank belum terlihat pada bukti yang tersedia.',
            'next_action' => 'Periksa apakah pelunasan melalui pembayaran, CM, DP atau JE. Lengkapi bukti bank bila memang ada arus bank.']);
    }
}
