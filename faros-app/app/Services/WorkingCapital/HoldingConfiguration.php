<?php
namespace App\Services\WorkingCapital;

use App\Models\{Company, User};
use App\Services\{AccessControl, AuditTrailService};
use DomainException;
use Illuminate\Support\Facades\DB;

class HoldingConfiguration
{
    /** Explicit database choices override legacy environment defaults per company. */
    public function ids(): array
    {
        $legacy = $this->legacyIds();
        return Company::where('is_active', true)->where(function ($query) use ($legacy) {
            $query->where('is_holding', true)->orWhere(fn ($q) => $q->whereNull('is_holding')->whereIn('id', $legacy));
        })->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function isHolding(Company $company): bool
    {
        return $company->is_active && ($company->is_holding ?? in_array($company->id, $this->legacyIds(), true));
    }

    private function legacyIds(): array
    {
        return array_map('intval', array_values(array_filter((array) config('weekly_workspace.holding_company_ids', []),
            fn ($id) => (is_int($id) || is_string($id)) && filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false)));
    }

    public function set(User $actor, int $companyId, bool $holding, int $expectedVersion): void
    {
        app(AccessControl::class)->authorize($actor, 'admin.companies');
        DB::transaction(function () use ($actor, $companyId, $holding, $expectedVersion) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.companies');
            $company = Company::whereKey($companyId)->lockForUpdate()->firstOrFail();
            if ($company->holding_version !== $expectedVersion) {
                throw new DomainException('Pengaturan holding sudah berubah. Muat ulang halaman sebelum menyimpan kembali.');
            }
            if (!$company->is_active) {
                throw new DomainException('Aktifkan perusahaan terlebih dahulu sebelum mengubah penetapan holding.');
            }
            if ($company->is_holding === $holding) {
                return;
            }
            $before = ['company_id' => $company->id, 'status' => $this->isHolding($company) ? 'holding' : 'operating', 'version' => $company->holding_version];
            $company->is_holding = $holding;
            $company->holding_version++;
            $company->save();
            app(AuditTrailService::class)->append('security', 'company.holding_changed', 'company', (string) $company->id,
                actorId: $actor->id, companyId: $company->id, before: $before,
                after: ['company_id' => $company->id, 'status' => $holding ? 'holding' : 'operating', 'version' => $company->holding_version, 'changed_fields' => ['holding_designation']]);
        });
    }
}
