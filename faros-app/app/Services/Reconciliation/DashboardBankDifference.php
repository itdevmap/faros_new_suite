<?php

namespace App\Services\Reconciliation;

use App\Models\{AuditEvent, BankAccount, SapDataSource, SapSnapshot, User};
use App\Services\{AccessControl, AuditTrailService};
use App\Support\Decimal;
use DomainException;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\Rule;

/** Display only; a paired subtotal never establishes WC readiness or company-wide balance. */
class DashboardBankDifference
{
    public function read(User $actor, array $input): array
    {
        $f = Validator::make($input, [
            'company_ids' => 'required|array|min:1|max:100', 'company_ids.*' => 'required|integer|min:1|distinct',
            'source_id' => 'nullable|integer|min:1', 'environment' => ['required', Rule::in(['Testing', 'Production'])],
            'currency' => 'required|regex:/^[A-Z]{3}$/D', 'cutoff' => 'required|date_format:Y-m-d|before_or_equal:today',
            'balance_date_mode' => ['sometimes',Rule::in(['exact','latest_available'])],
        ])->validate();
        $empty = ['value' => null, 'total' => null, 'paired' => 0, 'accounts' => 0, 'partial' => false,
            'complete' => false, 'pending' => false, 'date' => $f['cutoff'], 'requested_date' => $f['cutoff'],
            'historical' => false, 'on_requested_date' => true, 'status' => 'UNAVAILABLE', 'detail_url' => null];
        foreach ($f['company_ids'] as $id) {
            foreach (['reports.view', 'bank.match.view', 'bank.statement.view'] as $right) {
                if (!app(AccessControl::class)->allows($actor, $right, (int) $id)) {
                    return array_replace($empty, ['status' => 'NOT_AUTHORIZED']);
                }
            }
        }
        return DB::transaction(function () use ($actor, $f, $empty) {
            $out = $empty;
            $accounts = BankAccount::whereIn('company_id', $f['company_ids'])->where('environment', $f['environment'])
                ->where('currency_code', $f['currency'])->where('is_active', true)
                ->when($f['source_id'] ?? null, fn ($q, $id) => $q->where('sap_data_source_id', $id))->limit(101)->get();
            if ($accounts->count() > 100) { throw new DomainException('REPORT_MASTER_LIMIT'); }
            $out['accounts'] = $accounts->count();
            $balanceDate=$f['cutoff'];
            if (($f['balance_date_mode']??'exact')==='latest_available') {
                // One common date for this scope. Never combine last-known balances of different dates.
                $latest=\App\Models\ApprovedStatementSnapshot::whereIn('bank_account_id',$accounts->modelKeys())
                    ->whereIn('company_id',$f['company_ids'])->where('environment',$f['environment'])
                    ->where('currency_code',$f['currency'])->where('period_end','<=',$f['cutoff'])->max('period_end');
                if($latest!==null)$balanceDate=$latest;
            }
            $out['date']=$balanceDate;$out['historical']=$balanceDate!==$f['cutoff'];$out['on_requested_date']=!$out['historical'];
            $sources = SapDataSource::whereIn('company_id', $f['company_ids'])->where('environment', $f['environment'])
                ->where('is_active', true)->whereIn('id', $accounts->pluck('sap_data_source_id'))->get();
            $seen = []; $amounts = []; $failed = false;
            foreach ($sources as $source) {
                $snapshot = SapSnapshot::where('sap_data_source_id', $source->id)->where('company_id', $source->company_id)
                    ->where('environment', $f['environment'])->where('company_db', $source->company_db)
                    ->where('period_start', '<=', $f['cutoff'])->where('period_end', '>=', $f['cutoff'])
                    ->select('sap_snapshots.*')->selectSub(AuditEvent::select('sequence')->whereColumn('entity_id', 'sap_snapshots.id')
                        ->where('action', 'sync.completed')->orderByDesc('sequence')->limit(1), 'publication_sequence')
                    ->orderByDesc('period_end')->orderByDesc('publication_sequence')->orderByDesc('captured_at')->first();
                if (!$snapshot) { $failed = true; continue; }
                // No same-date approved bank closing means no pair can contribute.
                // Do not queue GL preparation for accounts this KPI cannot use.
                if (!\App\Models\ApprovedStatementSnapshot::whereIn('bank_account_id',$accounts->where('sap_data_source_id',$source->id)->pluck('id'))->where('period_end',$balanceDate)->exists()) { continue; }
                try {
                    $overview = app(BankBalanceOverview::class)->read($actor, $snapshot->id, $f['cutoff'], $balanceDate, pairedOnly: true);
                } catch (DomainException) { $failed = true; continue; }
                foreach ($overview['groups'] as $group) {
                    if ($group['currency'] !== $f['currency']) { continue; }
                    foreach ($group['rows'] as $row) {
                        $account = $accounts->firstWhere('id', $row['id']);
                        if (!$account || $account->company_id !== $source->company_id || $account->sap_data_source_id !== $source->id || isset($seen[$row['id']])) { continue; }
                        $seen[$row['id']] = true;
                        $out['pending'] = $out['pending'] || (!empty($row['pending']) && $row['bank_balance'] !== null);
                        if ($row['shared_coa'] || $row['difference'] === null) { continue; }
                        $amounts[] = $row['difference']; $out['paired']++;
                        $out['detail_url'] ??= route('workspace.show', ['module' => 'bank', 'mode' => 'operational',
                            'tab' => 'Bank-to-GL', 'account_id' => $row['id'], 'snapshot_id' => $snapshot->id,
                            'environment' => $f['environment'], 'cutoff' => $f['cutoff'], 'statement_snapshot_id'=>$row['statement_id']]);
                    }
                }
            }
            $out['complete'] = !$failed && $out['accounts'] > 0 && $out['paired'] === $out['accounts'];
            $out['value'] = $out['paired'] ? Decimal::sum($amounts) : null;
            $out['total'] = $out['complete'] ? $out['value'] : null;
            $out['partial'] = $out['value'] !== null && !$out['complete'];
            $out['status'] = $out['complete'] ? 'COMPLETE' : ($out['partial'] ? 'PARTIAL' : ($out['pending'] ? 'PREPARING' : 'UNAVAILABLE'));
            if($out['historical'] && $out['value']!==null)$out['status']='HISTORICAL_'.$out['status'];
            app(AuditTrailService::class)->append('reports', 'reports.bank_difference_viewed', 'dashboard', actorId: $actor->id,
                after: ['environment' => $f['environment'], 'status' => $out['status'],
                    'counts' => ['paired' => $out['paired'], 'accounts' => $out['accounts']], 'description' => 'Bank/GL balance date '.$balanceDate.'; requested cutoff '.$f['cutoff']]);
            return $out;
        }, 3);
    }
}
