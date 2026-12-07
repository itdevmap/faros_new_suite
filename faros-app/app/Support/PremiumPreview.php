<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

/** Local presentation data only. Never a SAP client, matching service, or database seed. */
class PremiumPreview
{
    public function data(): ?array
    {
        if (! app()->environment(['local', 'testing'])) {
            return null;
        }

        try {
            $data = json_decode(file_get_contents(resource_path('data/premium-preview.json')), true, flags: JSON_THROW_ON_ERROR);
            if (($data['fixture_type'] ?? '') !== 'synthetic_ui_preview_only') {
                return null;
            }
            $data['summary'] = [
                'total' => count($data['transactions']),
                'matched' => count(array_filter($data['transactions'], fn ($row) => $row['status'] === 'Matched')),
                'review' => count(array_filter($data['transactions'], fn ($row) => $row['status'] === 'Review')),
                'unmatched' => count(array_filter($data['transactions'], fn ($row) => $row['status'] === 'Unmatched')),
                'transfer' => count(array_filter($data['transactions'], fn ($row) => $row['status'] === 'Transfer')),
            ];

            return $data;
        } catch (\Throwable) {
            Log::warning('Local UI preview fixture unavailable. Showing the foundation empty state.');

            return null;
        }
    }

    public static function money(?int $amount): string
    {
        return $amount === null ? 'Belum tersedia' : ($amount < 0 ? '−' : '').'Rp '.number_format(abs($amount), 0, ',', '.');
    }

    public static function compact(int $amount): string
    {
        $divisor = abs($amount) >= 1000000000 ? 1000000000 : 1000000;

        return 'Rp '.number_format($amount / $divisor, 2, ',', '.').($divisor === 1000000000 ? ' M' : ' jt');
    }
}
