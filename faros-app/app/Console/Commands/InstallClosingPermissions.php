<?php

namespace App\Console\Commands;

use App\Models\Permission;
use App\Services\AuditTrailService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class InstallClosingPermissions extends Command
{
    protected $signature = 'faros:closing:install-permissions';

    protected $description = 'Add Closing permission definitions only; preserve every role and company grant';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Gunakan runbook deployment yang disetujui untuk Production.');

            return self::FAILURE;
        }
        DB::transaction(function () {
            $created = 0;
            foreach (config('security.permissions') as $code => $global) {
                if (! str_starts_with($code, 'closing.')) {
                    continue;
                }
                $p = Permission::firstOrCreate(['code' => $code], ['label' => $code, 'is_global' => false]);
                if ($p->is_global) {
                    throw new \DomainException('CLOSING_PERMISSION_MUST_BE_COMPANY_SCOPED');
                }
                $created += (int) $p->wasRecentlyCreated;
            }
            if ($created) {
                app(AuditTrailService::class)->append('closing', 'closing.permissions_installed', 'permission_catalog', after: ['counts' => ['created' => $created]]);
            }
        });
        $this->info('Definisi permission Closing tersedia. Tetapkan role dan Company Access lewat Administrasi; tidak ada grant otomatis.');

        return self::SUCCESS;
    }
}
