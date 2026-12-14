<?php

namespace App\Support;

/** One presentation contract. Providers supply data, never select a different page. */
class DashboardPage
{
    public const VIEW = 'workspace.pages.dashboard';

    public function operational(array $dashboard, array $input): array
    {
        foreach ($dashboard['alerts'] as &$alert) {
            $alert['display_reason'] = match ($alert['reason']) {
                'CONTROL_NOT_SELECTED' => 'Pilih akun kontrol dari bukti sumber',
                'BANK_MASTER_MISSING' => 'Lengkapi rekening bank dalam scope',
                default => preg_match('/^[A-Z][A-Z0-9_]+$/D', $alert['reason']) ? 'Lengkapi bukti pada modul terkait' : $alert['reason'],
            };
        }
        unset($alert);

        $notes=[];foreach(['ar','ap'] as $module){$p=$dashboard['document_portfolio'][$module]??null;$notes[$module]=$p&&$p['enabled']?($p['partial']?'Subtotal diketahui; total belum final':'Saldo invoice SAP saat snapshot').($p['as_of']?' · '.implode(', ',$p['as_of']):' · menunggu analisis terverifikasi'):($module==='ar'?'Piutang (AR)':'Utang (AP)').' · cut-off terpilih';}
        $bank = $dashboard['bank_difference_evidence'] ?? null;
        $bankNote = $bank ? ($bank['partial'] ? 'Parsial: ' : '').$bank['paired'].' / '.$bank['accounts'].' rekening · '.$bank['date']
            .($bank['value'] === null ? (!empty($bank['pending']) ? ' · menyiapkan saldo GL; muat ulang setelah selesai' : ' · belum ada pasangan saldo bank–GL') : '') : 'Selisih Bank vs GL · bukti dalam scope';
        if (!empty($bank['historical'])) { $bankNote .= ' · saldo terakhir tersedia; batas SAP '.($bank['requested_date']??$input['cutoff']); }
        return $this->contract($dashboard, $input, [
            'label' => 'OPERASIONAL FAROS', 'badge' => 'FAROS', 'provenance' => $input['environment'].' · '.$input['currency'].' · cut-off '.$input['cutoff'],
            'bank_note' => $bankNote, 'ar_note' => $notes['ar'], 'ap_note' => $notes['ap'],
            'cash_note' => $dashboard['cash_balance'] === null ? 'Saldo terverifikasi belum tersedia pada cut-off; periksa cakupan rekening koran.' : 'Bukti saldo bank pada cut-off terpilih', 'average' => null, 'average_note' => 'Memerlukan rangkaian minggu aktual lengkap',
            'progress_note' => isset($dashboard['document_portfolio'])?'Bank: hasil matching terakhir dalam periode; approval final terpisah. AR/AP: invoice matched dari analisis sumber; saldo dan approval terpisah.':'Bank: hasil matching dalam periode; approval final terpisah. AR/AP: cakupan control, bukan persentase invoice settled.',
            'activity_note' => 'Jejak review FAROS; bukan ilustrasi atau klaim aktivitas SAP.', 'details_url' => route('dashboard', array_merge($input, ['mode' => 'operational', 'monitoring'=>0, 'details' => 1])),
            'alerts_url' => route('dashboard', array_merge($input, ['mode' => 'operational', 'monitoring'=>0, 'tab' => 'Exceptions'])),
            'activity_url' => route('dashboard', array_merge($input, ['mode' => 'operational', 'monitoring'=>0, 'tab' => 'SLA'])),
        ]);
    }

    public function fixture(?array $fixture): array
    {
        $input = ['currency' => 'IDR', 'environment' => 'Testing', 'cutoff' => $fixture['as_of'] ?? now('Asia/Jakarta')->toDateString(), 'period_start' => '2026-11-01'];
        $dashboard = app(OperationalDashboard::class)->present(null, $input);
        if ($fixture) {
            $weeks = [];
            foreach ($fixture['weeks'] as $w) {
                $budget = Decimal::add((string) $w['budget_ar'], (string) $w['budget_ap']);
                $spent = $w['actual_ar'] !== null && $w['actual_ap'] !== null ? Decimal::add((string) $w['actual_ar'], (string) $w['actual_ap']) : null;
                $weeks[] = ['start' => $w['start'], 'label' => $w['week_id'], 'forecast' => (string) $w['projected_ending_balance'], 'planned_ar' => (string) $w['budget_ar'], 'planned_ap' => (string) $w['budget_ap'],
                    'actual_ar' => $w['actual_ar'] === null ? null : (string) $w['actual_ar'], 'actual_ap' => $w['actual_ap'] === null ? null : (string) $w['actual_ap'],
                    'actual_cash' => $spent === null ? null : Decimal::add(Decimal::sub(Decimal::add((string) $w['beginning_balance'], (string) $w['actual_ar']), (string) $w['actual_ap']), (string) $w['funding']),
                    'budget' => $budget, 'spent' => $spent, 'remaining' => $spent === null ? null : Decimal::sub($budget, $spent), 'absorption' => $spent === null || Decimal::cmp($budget, '0') <= 0 ? null : bcdiv(bcmul($spent, '100', 4), $budget, 1)];
            }
            $dashboard = array_replace($dashboard, ['bank_difference' => (string) $fixture['kpis']['bank_difference'], 'ar' => (string) $fixture['kpis']['ar_outstanding'], 'ap' => (string) $fixture['kpis']['ap_outstanding'],
                'projected' => $weeks[1]['forecast'] ?? null, 'cash_balance' => $weeks[0]['actual_cash'] ?? null, 'weeks' => $weeks, 'cash_status' => 'Data contoh W46–W50; actual mendatang tetap belum tersedia.']);
            $dashboard['progress'] = [['module' => 'bank', 'label' => 'Bank', 'icon' => 'bank', 'done' => $fixture['summary']['matched'], 'total' => $fixture['summary']['total'], 'unit' => 'trx contoh']];
            foreach (['ar', 'ap'] as $module) {
                $rows = $fixture[$module];
                $dashboard['progress'][] = ['module' => $module, 'label' => strtoupper($module), 'icon' => $module === 'ar' ? 'users' : 'coins', 'done' => count(array_filter($rows, fn ($r) => $r['status'] === 'Settled')), 'total' => count($rows), 'unit' => 'dokumen contoh'];
            }
            $dashboard['alerts'] = [['module' => 'bank', 'company_id' => 'Fixture', 'reason' => $fixture['summary']['unmatched'].' mutasi contoh belum memiliki pasangan'], ['module' => 'bank', 'company_id' => 'Fixture', 'reason' => $fixture['summary']['review'].' mutasi contoh perlu ditinjau'], ['module' => 'working-capital', 'company_id' => 'Fixture', 'reason' => 'Actual W47 belum tersedia'], ['module' => 'working-capital', 'company_id' => 'Fixture', 'reason' => 'Proposal Funding Holding Draft; di luar forecast']];
            $dashboard['alert_count'] = 4;
            $dashboard['activity'] = [['title' => 'Riwayat ilustratif · Upload rekening koran', 'detail' => 'Contoh alur intake; bukan audit pengguna', 'time' => '10:24'], ['title' => 'Validasi dokumen contoh', 'detail' => 'Ilustrasi pemeriksaan; bukan OCR riil', 'time' => '10:26'], ['title' => 'Budget Mingguan · Review baseline', 'detail' => 'Contoh alur budget; bukan approval', 'time' => '10:40'], ['title' => 'Persiapan sumber SAP B1', 'detail' => 'SAP belum terhubung; tidak ada sync SAP', 'time' => '11:02']];
        }

        return $this->contract($dashboard, $input, [
            'label' => 'SIMULASI LOKAL', 'badge' => 'Contoh', 'provenance' => 'Data contoh, bukan SAP live', 'bank_note' => 'Selisih Bank vs GL · contoh Oktober', 'ar_note' => 'Piutang (AR) · contoh Oktober', 'ap_note' => 'Utang (AP) · contoh Oktober',
            'cash_note' => 'Contoh historis, bukan cut-off verified', 'average' => null, 'average_note' => 'Rangkaian actual lengkap belum tersedia; bukan nol',
            'progress_note' => 'Status contoh; Bank Matched berbeda dari AR/AP Settled.', 'activity_note' => 'Riwayat ilustratif · bukan audit pengguna.',
            'details_url' => null, 'alerts_url' => route('workspace.show', ['module' => 'bank', 'tab' => 'Selisih & Issue']), 'activity_url' => null,
        ]);
    }

    private function contract(array $dashboard, array $input, array $meta): array
    {
        return ['schema' => 'faros.dashboard.v3.1', 'page' => 'dashboard', 'metrics' => $dashboard, 'input' => $input, 'meta' => $meta];
    }
}
