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


    private function contract(array $dashboard, array $input, array $meta): array
    {
        return ['schema' => 'faros.dashboard.v3.1', 'page' => 'dashboard', 'metrics' => $dashboard, 'input' => $input, 'meta' => $meta];
    }
}
