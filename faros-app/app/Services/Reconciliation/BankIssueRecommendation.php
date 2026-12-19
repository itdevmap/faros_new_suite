<?php

namespace App\Services\Reconciliation;

use Carbon\CarbonImmutable;

class BankIssueRecommendation
{
    public const NO_DOCUMENT_TARGET = 'Tanpa dokumen tujuan';

    public static function describe(array $issue): array
    {
        if (isset($issue['bank_remaining'])) {
            return match ($issue['bank_status']) {
                'Menunggu rekening koran' => self::action('Lengkapi rekening koran',
                    'Unggah dan setujui rekening koran yang mencakup tanggal jurnal pada rekening ini.',
                    self::statementGap($issue)),
                'Kandidat mutasi · perlu review' => self::action('Periksa kandidat mutasi',
                    'Bandingkan tanggal, arah, pihak, referensi, dan nominal sisa di Matching sebelum memilih pasangan.',
                    self::candidateReason($issue['bank_candidates'] ?? [])),
                'Mutasi baru terhubung sebagian' => self::action('Telusuri sisa mutasi',
                    'Periksa alokasi yang sudah tercatat dan cari mutasi untuk nominal yang masih tersisa.',
                    'Sebagian nominal jurnal sudah terhubung ke mutasi. Masih ada sisa yang belum teralokasi di bank.'),
                default => self::action('Cari pasangan di Matching',
                    'Gunakan tanggal dan referensi jurnal untuk mencari mutasi pada rekening yang dipilih.',
                    'Rekening koran mencakup tanggal jurnal. Belum ditemukan kandidat dengan arah dan nominal sisa yang sama dalam jendela pencarian ±7 hari.'),
            };
        }

        $detail = $issue['sap_detail'];
        $references = collect($detail['references']);
        if ($detail['other_partner_payment'] && $references->isEmpty()) {
            $outgoing = $detail['document']['family'] === 'VendorPayments';

            return $outgoing
                ? self::action('Periksa pengeluaran ke customer', 'Periksa akun lawan dan tujuan pengeluaran. Gunakan Internal Reconciliation bila ada bukti pengembalian dana atau penyelesaian saldo customer.',
                    'Pembayaran keluar ke customer ini tidak mencantumkan dokumen tujuan di SAP.', self::NO_DOCUMENT_TARGET, 'payment_without_allocation')
                : self::action('Periksa penerimaan dari supplier', 'Periksa akun lawan dan asal penerimaan. Gunakan Internal Reconciliation bila ada bukti pengembalian dana atau penyelesaian saldo supplier.',
                    'Pembayaran masuk dari supplier ini tidak mencantumkan dokumen tujuan di SAP.', self::NO_DOCUMENT_TARGET, 'payment_without_allocation');
        }
        if ($issue['document_state'] === 'PARTIAL_MATCH') {
            return self::action('Periksa sisa alokasi', 'Buka dokumen terkait. Telusuri sisa alokasi atau konfirmasi selisih pembulatan dengan bukti SAP.',
                'Mutasi sudah terkait dengan jurnal Bank. Alokasi di dokumen AR/AP baru terbukti sebagian.');
        }

        $advances = $references->whereIn('family', ['DownPayments', 'PurchaseDownPayments']);
        if ($advances->isNotEmpty()) {
            $payment = $detail['document']['family'] === 'VendorPayments' ? 'OP' : 'IP';
            if ($advance = $advances->first(fn ($reference) => $reference['date'] === null)) {
                return self::action('Lengkapi bukti uang muka', 'Periksa dokumen DP yang dirujuk serta nominal dan jurnalnya sebelum menelusuri invoice.',
                    self::referenceReason($detail, $advance));
            }
            if ($advances->contains(fn ($advance) => $advance['draws'] !== [])) {
                return self::action('Buka invoice yang memakai uang muka', "Telusuri invoice melalui DP pada rincian ini. Gunakan {$payment} sebagai bukti pembayaran bank dan periksa status pelunasan pada invoice terkait.",
                    'Pembayaran dialokasikan ke DP. Bukti SAP menunjukkan invoice yang memakai DP tersebut.', 'DP terhubung ke invoice');
            }

            return self::action('Telusuri pemakaian uang muka', "Periksa pemakaian DP pada cut-off laporan. Gunakan {$payment} sebagai pasangan Bank.",
                "Alokasi {$payment} ke DP tercatat. Pemakaian DP pada invoice belum terbukti dalam periode pilihan.", 'Alokasi pembayaran ke DP');
        }
        if ($reference = $references->first(fn ($reference) => $reference['date'] === null && ! $reference['verified'])) {
            [$title, $instruction] = match ($reference['reference_issue'] ?? 'missing') {
                'missing' => ['Cari dokumen tujuan di SAP',
                    'Cari dokumen menggunakan DocEntry yang tertera. Pastikan data yang ditarik dari SAP mencakup tanggal dokumen itu.'],
                'after_cutoff' => ['Periksa periode temuan',
                    'Periksa tanggal dokumen di SAP dan pilih rentang yang mencakup tanggal tersebut bila sesuai dengan periode rekonsiliasi.'],
                default => ['Periksa dokumen SAP yang dirujuk',
                    'Bandingkan DocEntry dan bukti pada rincian dengan dokumen pembayaran di SAP.'],
            };

            return self::action(
                $title,
                $instruction,
                self::referenceReason($detail, $reference),
                'Dokumen tujuan belum bisa dicek',
            );
        }
        if (in_array($issue['document_state'], ['WAITING_SOURCE', 'UNMATCHED'], true)) {
            $openInvoice = $detail['sap_invoice_status'] === 'OPEN'
                || $references->contains(fn ($reference) => $reference['sap_invoice_status'] === 'OPEN' && ! $reference['verified']);
            if ($openInvoice && ! $references->contains('verified', true)) {
                return self::action('Periksa pasangan invoice open', 'Periksa dokumen pembayaran, DP, credit memo, dan Internal Reconciliation untuk mencari bukti alokasi ke invoice tersebut.',
                    'Invoice tercatat Open di SAP dan belum ada alokasi terkait yang terverifikasi.', 'Invoice Open · pasangan belum terbukti', 'open_invoice');
            }
        }
        if ($detail['empty_payment_allocations'] && $references->isEmpty()) {
            return self::action('Periksa akun lawan', 'Telusuri akun lawan dan Internal Reconciliation jika transaksi berkaitan dengan invoice.',
                'Pembayaran ini tidak mencantumkan invoice atau dokumen tujuan lain di SAP.', self::NO_DOCUMENT_TARGET, 'payment_without_allocation');
        }
        if ($detail['document_date'] && $references->isEmpty()) {
            return self::action('Telusuri alokasi payment', 'Periksa baris alokasi payment dan Internal Reconciliation untuk menemukan dokumen tujuan.',
                'Dokumen SAP tersedia. Relasi alokasi yang dapat ditampilkan belum ditemukan pada periode pilihan.');
        }

        return self::action('Periksa bukti alokasi dokumen', 'Bandingkan identitas partner, dokumen, tanggal, dan nominal pada jurnal serta alokasi sebelum meneruskan review.',
            'Jurnal sudah terhubung ke mutasi. Bukti yang tersedia belum cukup untuk memverifikasi pencocokan dokumen.');
    }

    private static function statementGap(array $issue): string
    {
        $date = $issue['date'];
        $label = CarbonImmutable::parse($date)->locale('id')->translatedFormat('j M Y');
        $reason = "Tanggal jurnal {$label} belum tercakup rekening koran yang disetujui.";
        $coveredUntil = $issue['bank_covered_until'] ?? null;
        if ($coveredUntil && $coveredUntil < $date) {
            $lastDate = CarbonImmutable::parse($coveredUntil)->locale('id')->translatedFormat('j M Y');
            $reason .= " Cakupan tersedia sampai {$lastDate}.";
        }

        return $reason;
    }

    private static function candidateReason(array $candidates): string
    {
        if ($candidates && collect($candidates)->every(fn ($candidate) => ($candidate['partner_check'] ?? null) === 'conflict')) {
            return 'Kandidat sesuai arah dan nominal sisa. Identitas pihak pada kandidat yang ditampilkan berbeda dari dokumen SAP.';
        }

        return 'Ada kandidat dengan arah dan nominal sisa yang sama dalam jendela ±7 hari. Hubungannya masih perlu diperiksa.';
    }

    private static function referenceReason(array $detail, array $reference): string
    {
        $document = $detail['document']['label'] ?? 'Dokumen SAP';
        $label = $reference['label'] ?? 'dokumen terkait';

        return "{$document} mencantumkan {$label} sebagai dokumen tujuan. ".self::referenceProblem($reference);
    }

    public static function referenceProblem(array $reference): string
    {
        return match ($reference['reference_issue'] ?? 'missing') {
            'duplicate' => 'DocEntry itu muncul lebih dari sekali di snapshot SAP.',
            'partner_unknown' => 'Identitas pihak pada dokumen asal belum tersedia.',
            'partner_mismatch' => 'Identitas pihak pada dokumen yang dirujuk berbeda.',
            'currency_mismatch' => 'Mata uang dokumen yang dirujuk berbeda dari mata uang rekening.',
            'date_missing' => 'Tanggal dokumen yang dirujuk belum tersedia pada snapshot SAP.',
            'after_cutoff' => 'Tanggal dokumen tujuan melewati batas akhir periode temuan.',
            default => 'Rincian dokumen itu belum ada di data SAP yang dipilih.',
        };
    }

    private static function action(string $title, string $instruction, string $reason, ?string $status = null, string $kind = 'other'): array
    {
        return compact('title', 'instruction', 'reason', 'status', 'kind');
    }
}
