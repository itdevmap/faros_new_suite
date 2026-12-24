<?php

namespace App\Services;

use DomainException;

/** One registry drives menu and action views. Unknown actions never create backend capabilities. */
class PermissionCatalog
{
    public const ACTIONS = ['view', 'create', 'update', 'delete', 'review', 'approve', 'export', 'manage'];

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
