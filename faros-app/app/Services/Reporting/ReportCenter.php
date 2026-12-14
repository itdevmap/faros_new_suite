<?php

namespace App\Services\Reporting;

use App\Models\AuditEvent;
use App\Models\BankAccount;
use App\Models\Company;
use App\Models\ManagementReport;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Services\WorkingCapital\CashReportService;
use Carbon\CarbonImmutable as C;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ReportCenter
{
    private function scopeIds(array $input): array
    {
        if (is_array($input['company_ids'] ?? null) && count($input['company_ids']) > 100) {
            throw new DomainException('REPORT_COMPANY_LIMIT');
        }
        $v = Validator::make($input, ['company_ids' => ['required', 'array', 'min:1', 'max:100'], 'company_ids.*' => ['required', 'integer', 'min:1', 'distinct']])->validate();

        return array_map('intval', $v['company_ids']);
    }

    /** Same canonical validation, with no financial calculation or capture. */
    public function parameters(User $user, string $kind, array $input): array
    {
        if ($kind !== 'working_capital') {
            return app(ManagementReports::class)->scopedParameters($user, $kind, $input);
        }
        app(ReportRegistry::class)->authorize($user, $kind, $this->scopeIds($input));
        foreach (['source_id', 'card_code', 'status', 'include_provisional'] as $key) {
            if (!empty($input[$key])) { throw new DomainException('REPORT_FILTER_NOT_APPLICABLE'); }
        }
        $p = app(CashReportService::class)->parameters($user, $input + ['as_of'=>C::now('Asia/Jakarta')->toDateString(), 'weeks'=>4]);
        $p['authorized_company_ids'] = app(ReportRegistry::class)->companyIds($user, $kind);
        if ($p['bank_account_id']) {
            abort_unless(BankAccount::whereKey($p['bank_account_id'])->whereIn('company_id',$p['company_ids'])->where('environment',$p['environment'])->where('currency_code',$p['currency'])->where('is_active',true)->exists(),404);
        }
        return $p + ['period_start'=>$p['cutoff']];
    }

    public function calculate(User $user, string $kind, array $input): array
    {
        app(ReportRegistry::class)->authorize($user, $kind, $this->scopeIds($input));
        if ($kind !== 'working_capital') {
            $p = app(ManagementReports::class)->calculateScoped($user, $kind, $input);
        } else {
            foreach (['source_id', 'card_code', 'status', 'include_provisional'] as $key) {
                if (! empty($input[$key])) {
                    throw new DomainException('REPORT_FILTER_NOT_APPLICABLE');
                }
            }
            $cash = app(CashReportService::class);
            $parameters = $cash->parameters($user, $input + ['as_of' => C::now('Asia/Jakarta')->toDateString(), 'weeks' => 4]);
            // Do not query unrelated companies merely because the user has other WC grants.
            $parameters['authorized_company_ids'] = app(ReportRegistry::class)->companyIds($user, $kind);
            $wc = DB::transaction(fn () => $cash->calculate($parameters));
            $members = $parameters['company_ids'];
            foreach ($wc['funding'] as $fund) {
                foreach (['source_company_id', 'target_company_id'] as $key) {
                    if (isset($fund[$key])) {
                        $members[] = (int) $fund[$key];
                    }
                }
            }
            // The complete service-authorized funding namespace is required on reopen too.
            foreach ($wc['funding'] as $fund) {
                foreach (['source_account_id', 'target_account_id'] as $key) {
                    $id = BankAccount::whereKey($fund[$key])->value('company_id');
                    if ($id) {
                        $members[] = (int) $id;
                    }
                }
            }
            $members = array_values(array_unique($members));
            sort($members);
            app(ReportRegistry::class)->authorize($user, $kind, $members);
            $parameters['authorized_company_ids'] = $members;
            $wc['parameters']['authorized_company_ids'] = $members;
            $p = ['parameters' => $parameters + ['period_start' => $parameters['cutoff']], 'access_company_ids' => $members, 'captured_at' => C::now('UTC')->format('Y-m-d H:i:s.u'), 'working_capital' => $wc, 'banks' => [], 'documents' => [], 'companies' => [], 'exceptions' => [], 'sla' => [], 'totals' => [], 'ready_companies' => 0];
        }
        $p['company_labels'] = array_column($p['companies'], 'company_code', 'company_id');
        if ($kind === 'working_capital') {
            $p['company_labels'] = Company::whereIn('id', $p['access_company_ids'])->pluck('company_code', 'id')->all();
        }
        $p['source_labels'] = array_column(array_merge($p['banks'], $p['documents']), 'company_db', 'source_id');
        if ($kind === 'working_capital') {
            $p['source_labels'] = SapDataSource::whereIn('company_id', $p['access_company_ids'])->whereIn('id', array_column($wc['rows'], 'source_id'))->where('environment', $parameters['environment'])->pluck('company_db', 'id')->all();
        }
        $p['version'] = 'MGMTCR1';
        $p['report_kind'] = $kind;
        $p['required_permission_codes'] = app(ReportRegistry::class)->rights($kind);

        return $p;
    }

    public function capture(User $user, string $kind, array $input, string $requestKey): ManagementReport
    {
        Validator::make(['key' => $requestKey], ['key' => ['required', 'uuid']])->validate();
        try {
            return DB::transaction(function () use ($user, $kind, $input, $requestKey) {
                $ids = $this->scopeIds($input);
                app(ReportRegistry::class)->authorize($user, $kind, $ids, 'capture', true);
                $hash = hash('sha256', $requestKey);
                if ($old = ManagementReport::where('creator_id', $user->id)->where('request_key', $hash)->first()) {
                    $prior = $this->open($user, $old->id);
                    if (($prior['report_kind'] ?? null) !== $kind || ! $this->sameRequest($prior['parameters'], $input, $kind)) {
                        throw new DomainException('REPORT_IDEMPOTENCY_CONFLICT');
                    }
                    app(ReportRegistry::class)->authorize($user, $kind, $prior['access_company_ids'], 'capture', true);

                    return $old;
                }
                $p = $this->calculate($user, $kind, $input);
                app(ReportRegistry::class)->authorize($user, $kind, $p['access_company_ids'], 'capture', true);
                if (! app(AuditTrailService::class)->verify()) {
                    throw new DomainException('REPORT_AUDIT_INTEGRITY');
                }
                $r = ManagementReport::create(['id' => (string) Str::uuid(), 'creator_id' => $user->id, 'report_kind' => $kind, 'schema_version' => 'MGMTCR1', 'environment' => $p['parameters']['environment'], 'currency_code' => $p['parameters']['currency'], 'period_start' => $p['parameters']['period_start'], 'cutoff' => $p['parameters']['cutoff'], 'member_company_ids' => $p['access_company_ids'], 'payload' => $p, 'content_hash' => app(SnapshotEvidence::class)->hash($p), 'request_key' => $hash, 'captured_at' => $p['captured_at']]);
                app(AuditTrailService::class)->append('reports', 'report_center.captured', 'management_report', $r->id, $user->id, after: ['checksum' => $r->content_hash, 'status' => $kind, 'version' => 'MGMTCR1', 'entity_ids' => $r->member_company_ids, 'permission_codes' => $p['required_permission_codes']]);

                return $r;
            }, 3);
        } catch (\Throwable $e) {
            app(ManagementReports::class)->rejected($user, 'REPORT_CENTER_CAPTURE_REFUSED');
            throw $e;
        }
    }

    private function sameRequest(array $stored, array $input, string $kind): bool
    {
        $defaults = ['sla_hours' => 48, 'weeks' => 4, 'as_of' => C::now('Asia/Jakarta')->toDateString(), 'include_provisional' => false];
        foreach ($stored as $key => $expected) {
            if ($key === 'authorized_company_ids') {
                continue;
            }
            $value = $input[$key] ?? ($defaults[$key] ?? null);
            if ($key === 'period_start' && $kind === 'working_capital') {
                $value = $input['period_start'] ?? ($input['cutoff'] ?? null);
            }
            if ($key === 'company_ids') {
                $value = $this->scopeIds($input);
                sort($value);
            } elseif (in_array($key, ['sla_hours', 'weeks', 'bank_account_id', 'source_id'], true)) {
                $value = $value === null || $value === '' ? null : (is_numeric($value) ? (int) $value : $value);
            } elseif ($key === 'include_provisional') {
                $value = (bool) $value;
            } elseif ($value === '') {
                $value = null;
            } elseif (in_array($key, ['ar_control', 'ap_control', 'card_code'], true) && is_string($value)) {
                $value = trim($value) ?: null;
            }
            if ($value !== $expected) {
                return false;
            }
        }

        return ! isset($input['period_end']) || $input['period_end'] === $stored['cutoff'];
    }

    public function open(User $user, string $id, string $action = 'view'): array
    {
        // No encrypted payload is selected until signed header + all member permissions are checked.
        $r = ManagementReport::select('id', 'creator_id', 'report_kind', 'schema_version', 'member_company_ids', 'content_hash', 'environment', 'currency_code', 'period_start', 'cutoff', 'captured_at')->findOrFail($id);
        if ($r->report_kind === 'legacy_management' && $r->schema_version === 'MGMT10.1') {
            return app(ManagementReports::class)->open($user, $id, $action === 'export' ? 'reports.export' : 'reports.view');
        }
        $registry = app(ReportRegistry::class);
        $registry->authorize($user, $r->report_kind, $r->member_company_ids, $action);
        $proof = AuditEvent::where('entity_id', $id)->where('action', 'report_center.captured')->first();
        if (! $proof || ! app(AuditTrailService::class)->authenticate($proof->id) || $proof->actor_id !== $r->creator_id || $proof->after_data != ['checksum' => $r->content_hash, 'status' => $r->report_kind, 'version' => 'MGMTCR1', 'entity_ids' => $r->member_company_ids, 'permission_codes' => $registry->rights($r->report_kind)] || $r->schema_version !== 'MGMTCR1') {
            throw new DomainException('REPORT_HEADER_INTEGRITY');
        }
        $p = ManagementReport::findOrFail($id)->payload;
        if (! hash_equals($r->content_hash, app(SnapshotEvidence::class)->hash($p)) || $p['version'] !== $r->schema_version || $p['report_kind'] !== $r->report_kind || $p['access_company_ids'] !== $r->member_company_ids || $p['required_permission_codes'] !== $registry->rights($r->report_kind) || $p['parameters']['environment'] !== $r->environment || $p['parameters']['currency'] !== $r->currency_code || $p['parameters']['period_start'] !== $r->period_start || $p['parameters']['cutoff'] !== $r->cutoff || $p['captured_at'] !== $r->captured_at) {
            throw new DomainException('REPORT_SNAPSHOT_INTEGRITY');
        }
        app(AuditTrailService::class)->append('reports', 'report_center.'.($action === 'export' ? 'export_requested' : $action), 'management_report', $id, $user->id, after: ['checksum' => $r->content_hash, 'status' => $r->report_kind]);

        return $p;
    }

    public function rows(array $p): array
    {
        $rows = match ($p['report_kind'] ?? 'legacy_management') {
            'bank' => $p['banks'], 'ar', 'ap' => array_merge([], ...array_map(fn ($d) => array_map(fn ($row) => $row + ['company_id' => $d['company_id'], 'source_id' => $d['source_id'], 'control' => $d['control'], 'snapshot_id' => $d['snapshot_id'], 'complete' => $d['complete']], $d['detail_rows'] ?? []), $p['documents'])),
            'working_capital' => $p['working_capital']['rows'],
            'audit_closing' => array_merge($p['exceptions'], $p['sla']),
            default => $p['companies'],
        };
        $labels = $p['company_labels'] ?? array_column($p['companies'] ?? [], 'company_code', 'company_id');
        $sourceLabels = $p['source_labels'] ?? [];
        $rows = array_map(fn ($row) => $row + ['company_code' => $labels[$row['company_id'] ?? 0] ?? ('#'.($row['company_id'] ?? '—')), 'source_label' => $sourceLabels[$row['source_id'] ?? 0] ?? ('#'.($row['source_id'] ?? '—')), 'account_label' => $row['bank'] ?? ('Rekening #'.($row['account_id'] ?? '—'))], $rows);
        $status = $p['parameters']['status'] ?? null;

        return $status ? array_values(array_filter($rows, fn ($r) => (bool) ($r['complete'] ?? (($r['status'] ?? '') === 'READY_IN_SELECTED_SCOPE')) === ($status === 'complete'))) : $rows;
    }
}
