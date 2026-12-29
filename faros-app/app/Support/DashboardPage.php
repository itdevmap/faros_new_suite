<?php

namespace App\Support;

/** One presentation contract. Providers supply data, never select a different page. */
class DashboardPage
{
    public const VIEW = 'workspace.pages.dashboard';

    public function bankMovements(?array $movements, array $input): array
    {
        return ['schema' => 'faros.dashboard.bank-movements.v1', 'page' => 'dashboard',
            'metrics' => ['bank_movements' => $movements], 'input' => $input,
            'meta' => ['details_url' => route('workspace.show', ['module' => 'bank',
                'period_start' => $input['period_start'], 'period_end' => $input['cutoff'],
                'environment' => $input['environment'], 'source_id' => $input['source_id'] ?? null])]];
    }

    public function operational(array $dashboard, array $input): array
    {
        foreach ($dashboard['alerts'] as &$alert) {
            if (isset($alert['display_reason'])) { continue; }
            $alert['display_reason'] = match ($alert['reason']) {
                'CONTROL_NOT_SELECTED' => 'Pilih akun kontrol dari bukti sumber',
                'BANK_MASTER_MISSING' => 'Lengkapi rekening bank dalam scope',
                default => preg_match('/^[A-Z][A-Z0-9_]+$/D', $alert['reason']) ? 'Lengkapi bukti pada modul terkait' : $alert['reason'],
            };
        }
        unset($alert);

        $notes=[];foreach(['ar','ap'] as $module){$p=$dashboard['document_portfolio'][$module]??null;$notes[$module]=$p&&$p['enabled']?($p['partial']?'Subtotal diketahui; total belum final':'Saldo invoice SAP saat snapshot').($p['as_of']?' · '.implode(', ',$p['as_of']):' · menunggu analisis terverifikasi'):($module==='ar'?'Piutang (AR)':'Utang (AP)').' · cut-off terpilih';}
        $bank = $dashboard['bank_difference_evidence'] ?? null;
        return $this->contract($dashboard, $input, [
            'label' => 'OPERASIONAL FAROS', 'badge' => 'FAROS', 'provenance' => $input['environment'].' · '.$input['currency'].' · cut-off '.$input['cutoff'],
            'bank_card' => $this->bankCard($bank, $dashboard['bank_difference'], $input), 'ar_note' => $notes['ar'], 'ap_note' => $notes['ap'],
            'cash_note' => $dashboard['cash_balance'] === null ? 'Saldo terverifikasi belum tersedia pada cut-off; periksa cakupan rekening koran.' : 'Bukti saldo bank pada cut-off terpilih', 'average' => null, 'average_note' => 'Memerlukan rangkaian minggu aktual lengkap',
            'progress_note' => isset($dashboard['document_portfolio'])?'Closed SAP yang perlu dicek ikut dihitung dalam progres AR/AP. Approval Bank diperiksa terpisah.':'Bank: hasil matching dalam periode; approval final terpisah. AR/AP: cakupan control, bukan persentase invoice settled.',
            'activity_note' => 'Jejak review FAROS; bukan ilustrasi atau klaim aktivitas SAP.', 'details_url' => route('management.findings', ManagementPage::query($input, 'Ringkasan')),
            'alerts_url' => route('management.findings', ManagementPage::query($input)),
            'activity_url' => route('management.findings', ManagementPage::query($input, 'SLA')),
        ]);
    }

    public function bankCard(?array $bank, ?string $value, array $input): array
    {
        $note = 'Selisih Bank vs GL · bukti dalam scope';
        if (($bank['status'] ?? null) === 'NOT_AUTHORIZED') {
            $note = 'Akses bukti bank belum tersedia untuk cakupan ini.';
        } elseif ($bank !== null) {
            $note = ($bank['partial'] ? 'Parsial: ' : '').$bank['paired'].' / '.$bank['accounts'].' rekening · '.$bank['date'];
            if (!empty($bank['historical'])) {
                $note .= ' · saldo terakhir tersedia; batas SAP '.($bank['requested_date'] ?? $input['cutoff']);
            }
            if (!empty($bank['pending'])) {
                $note .= ' · memeriksa saldo GL secara otomatis';
            } elseif ($value === null) {
                $note .= ' · belum ada pasangan saldo bank–GL';
            }
        }

        return [
            'value' => app(OperationalDashboard::class)->money($value, $input['currency']),
            'note' => $note,
            'badge' => !empty($bank['partial']) ? 'Parsial' : 'FAROS',
            'pending' => !empty($bank['pending']),
            'detail_url' => $bank['detail_url'] ?? route('workspace.show', [
                'module' => 'bank', 'cutoff' => $input['cutoff'], 'currency' => $input['currency'],
                'source_id' => $input['source_id'] ?? null, 'environment' => $input['environment'],
            ]),
        ];
    }

    private function contract(array $dashboard, array $input, array $meta): array
    {
        return ['schema' => 'faros.dashboard.v3.1', 'page' => 'dashboard', 'metrics' => $dashboard, 'input' => $input, 'meta' => $meta];
    }
}
