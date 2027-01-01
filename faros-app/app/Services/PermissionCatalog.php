<?php

namespace App\Services;

use DomainException;

/** One registry drives menu and action views. Unknown actions never create backend capabilities. */
class PermissionCatalog
{
    public const ACTIONS = ['view', 'create', 'update', 'delete', 'review', 'approve', 'export', 'manage'];

    public function module(string $code): string
    {
        return match (true) {
            str_starts_with($code, 'reports.') => 'Management Reports',
            str_starts_with($code, 'bank.statement.') => 'Dokumen Bank',
            str_starts_with($code, 'bank.match.') => 'Rekonsiliasi Bank',
            str_starts_with($code, 'credit_card.master.') => 'Master Kartu Kredit',
            str_starts_with($code, 'credit_card.statement.') => 'Dokumen Kartu Kredit',
            str_starts_with($code, 'master_bank.') => 'Master Bank',
            str_starts_with($code, 'working_capital.') => 'Working Capital & Budget Mingguan',
            str_starts_with($code, 'ar.') => 'Rekonsiliasi AR',
            str_starts_with($code, 'ap.') => 'Rekonsiliasi AP',
            $code === 'admin.email' => 'Email Inbox',
            $code === 'admin.companies' => 'Perusahaan & Rekening Bank',
            in_array($code, ['admin.audit', 'audit.view'], true) => 'Audit Trail',
            str_starts_with($code, 'sap.') => 'SAP & CoA',
            default => 'Otorisasi & Administrasi',
        };
    }

    public function description(string $code): string
    {
        return config('permission_descriptions')[$code] ?? $code;
    }

    public function action(string $code): string
    {
        $last = substr($code, strrpos($code, '.') + 1);

        return match ($last) {
            'upload', 'reconcile', 'plan', 'classify', 'capture', 'request_funding' => 'create',
            'submit' => 'update', 'override_provisional' => 'manage',
            default => in_array($last, self::ACTIONS, true) ? $last : 'manage',
        };
    }

    public function validate(array $codes): void
    {
        foreach ($codes as $code) {
            if (str_starts_with($code, 'closing.') && $code !== 'closing.view' && ! in_array('closing.view', $codes, true)) {
                throw new DomainException('Permission tab/detail Closing memerlukan closing.view dalam role.');
            }
            if (preg_match('/^reports\.(bank|ar|ap|working_capital|consolidated|audit_closing)\.export$/D', $code, $m) && ! in_array('reports.'.$m[1].'.view', $codes, true)) {
                throw new DomainException('Permission export memerlukan view jenis laporan yang sama dalam role.');
            }
        }
    }
}
