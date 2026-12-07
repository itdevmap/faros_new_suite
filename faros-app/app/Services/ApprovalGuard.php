<?php

namespace App\Services;

use App\Models\User;
use DomainException;

/** Only called with server-derived evidence/version by an owning financial service. */
class ApprovalGuard
{
    public function assertReady(User $approver, string $permission, int $companyId, int $makerId, int $expectedVersion, int $currentVersion, bool $verifiedEvidence, ?string $environment = null): void
    {
        app(AccessControl::class)->authorize($approver, $permission, $companyId);
        if (! str_ends_with($permission, '.approve') || app(TestingWorkflowAccess::class)->overlaps($approver, $environment ?? 'Production', $companyId, [$makerId])) {
            throw new DomainException('Pembuat tidak boleh menyetujui pekerjaannya sendiri.');
        }
        if ($expectedVersion !== $currentVersion) {
            throw new DomainException('Versi berubah; muat ulang sebelum approval.');
        }
        if (! $verifiedEvidence) {
            throw new DomainException('Bukti terverifikasi dan snapshot lengkap diperlukan.');
        }
    }
}
