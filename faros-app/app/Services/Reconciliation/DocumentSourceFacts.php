<?php

namespace App\Services\Reconciliation;

use App\Support\Decimal;
use DomainException;

/** Authenticated SAP header facts at extraction time, never historical settlement proof. */
class DocumentSourceFacts
{
    public function cancellation(array $document): string
    {
        if (($document['CancelStatus'] ?? null) === 'csCancellation') return 'CANCELLATION_DOCUMENT';
        if (($document['Cancelled'] ?? null) === 'tYES' || ($document['CancelStatus'] ?? null) === 'csYes') return 'CANCELED';
        if (isset($document['Cancelled']) && $document['Cancelled'] !== 'tNO') return 'UNKNOWN';
        if (isset($document['CancelStatus']) && $document['CancelStatus'] !== 'csNo') return 'UNKNOWN';
        return ($document['Cancelled'] ?? null) === 'tNO' || ($document['CancelStatus'] ?? null) === 'csNo' ? 'ACTIVE' : 'UNKNOWN';
    }

    public function excluded(array $document): bool
    {
        return in_array($this->cancellation($document), ['CANCELED', 'CANCELLATION_DOCUMENT'], true);
    }

    public function invoice(array $document, string $currency, ?string $local): array
    {
        $total = null;
        if ($local && preg_match('/^[A-Z]{3}$/D', $local) && ($document['DocCurrency'] ?? null) === $currency) {
            try { $total = Decimal::of($document[$currency === $local ? 'DocTotal' : 'DocTotalFc'] ?? null, 'sap'); }
            catch (DomainException) { /* Missing/invalid native totals stay unknown. */ }
        }
        $due = is_string($document['DocDueDate'] ?? null) ? substr($document['DocDueDate'], 0, 10) : '';
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $due);
        return [
            'basis' => 'SAP_EXTRACT_DOCUMENT_HEADER',
            'total' => $total,
            'total_basis' => app(DocumentExposure::class)->hasDrawnAdvance($document) ? 'SAP_NET_DOCUMENT_TOTAL' : 'SAP_DOCUMENT_TOTAL',
            'due_date' => $date && $date->format('Y-m-d') === $due ? $due : null,
            'document_status' => match ($document['DocumentStatus'] ?? null) { 'bost_Open' => 'OPEN', 'bost_Close' => 'CLOSED', default => 'UNKNOWN' },
            'cancellation_status' => $this->cancellation($document),
        ];
    }

    public static function portfolioReason(string $reason): string
    {
        $code = str_replace('AP_PORTFOLIO_', 'AR_PORTFOLIO_', $reason);
        return match ($code) {
            'AR_PORTFOLIO_DP_CONTRACT' => 'Invoice memakai uang muka. Nilai neto SAP terbaca, tetapi dasar saldo bruto/neto belum terbukti; uang muka tidak dikurangi ulang.',
            'AR_PORTFOLIO_PAID_OVER_TOTAL' => 'PaidToDate melebihi nilai dokumen. Perlu pemeriksaan dasar nilai dan aplikasi SAP; saldo tidak dianggap nol.',
            'AR_PORTFOLIO_CLOSED_WITH_BALANCE' => 'SAP menutup dokumen, tetapi nilai dokumen dikurangi PaidToDate masih bersaldo. Status Closed saja tidak membuktikan pelunasan.',
            'AR_PORTFOLIO_INSTALLMENTS_MISSING', 'AR_PORTFOLIO_INSTALLMENTS_CONFLICT' => 'Rincian nilai, pembayaran atau tanggal cicilan belum lengkap/konsisten. Saldo diketahui tetap tersedia; aging belum final.',
            'AR_PORTFOLIO_DUE_DATE_MISSING' => 'Tanggal jatuh tempo SAP belum dapat dibuktikan. Saldo tidak diubah menjadi nol.',
            'AR_PORTFOLIO_CANCELLATION_UNKNOWN' => 'Status pembatalan SAP belum lengkap atau tidak konsisten.',
            'AR_PORTFOLIO_LOCAL_CURRENCY_UNKNOWN', 'AR_PORTFOLIO_CURRENCY' => 'Mata uang dokumen atau mata uang lokal belum dapat dibuktikan.',
            'DECIMAL_NEGATIVE_NOT_ALLOWED' => 'Nilai dokumen/pembayaran SAP bertanda negatif; jenis dokumen dan dasar saldonya perlu diperiksa.',
            default => 'Field nominal SAP belum tersedia atau format desimalnya belum dapat diverifikasi.',
        };
    }
}
