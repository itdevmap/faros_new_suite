<?php

namespace App\Services\WorkingCapital;

use App\Models\ApprovedStatementSnapshot;
use App\Models\AuditEvent;
use App\Models\BankAccount;
use App\Models\BankAllocation;
use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\CashSnapshot;
use App\Models\CashWorkflow;
use App\Models\ReconciliationCase;
use App\Models\ReconciliationSnapshot;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Services\AuditTrailService;
use App\Services\Parsing\StatementEvidence;
use App\Services\Reconciliation\BankReconciliation;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Support\Decimal as D;
use DomainException;
use Illuminate\Support\Facades\DB;

class CashEvidence
{
    public function account(int $id): BankAccount
    {
        $a = BankAccount::whereKey($id)->where('is_active', true)->firstOrFail();
        $s = SapDataSource::find($a->sap_data_source_id);
        if (! $s || ! $s->is_active || $s->company_id !== $a->company_id || $s->environment !== $a->environment || ! $a->gl_account) {
            throw new DomainException('CASH_INVALID_MASTER');
        }

        if (BankAccount::where('company_id', $a->company_id)->where('sap_data_source_id', $a->sap_data_source_id)->where('environment', $a->environment)->where('gl_account', $a->gl_account)->where('is_active', true)->whereKeyNot($a->id)->exists()) {
            throw new DomainException('CASH_BANK_GL_MAPPING_AMBIGUOUS');
        }

        return $a;
    }

    public function target(array $namespace, array $data): BankAccount
    {
        $primary = $this->account($namespace['bank_account_id']);
        $primarySource = SapDataSource::findOrFail($primary->sap_data_source_id);
        if ($primary->company_id !== $namespace['company_id'] || $primary->sap_data_source_id !== $namespace['sap_data_source_id'] || $primary->environment !== $namespace['environment'] || $primary->currency_code !== $namespace['currency_code'] || $primarySource->company_db !== $namespace['company_db'] || $primary->version !== $data['account_version'] || $primarySource->version !== $data['source_version']) {
            throw new DomainException('CASH_MASTER_CHANGED');
        }
        $a = $this->account((int) $data['target_account_id']);
        $source = SapDataSource::findOrFail($a->sap_data_source_id);
        if ($a->company_id !== ($data['target_company_id'] ?? null) || $a->sap_data_source_id !== ($data['target_source_id'] ?? null) || $a->environment !== ($data['target_environment'] ?? null) || $source->company_db !== ($data['target_company_db'] ?? null) || $a->version !== $data['target_account_version'] || $source->version !== $data['target_source_version'] || $a->environment !== $namespace['environment'] || $a->currency_code !== $namespace['currency_code']) {
            throw new DomainException('CASH_MASTER_CHANGED');
        }
        $ids = [$namespace['company_id'], $a->company_id];
        sort($ids);
        if ($ids !== $data['company_ids']) {
            throw new DomainException('CASH_NAMESPACE_INTEGRITY');
        }

        return $a;
    }

    public function event(string $action, string $id, string $hash): void
    {
        $e = AuditEvent::where('action', $action)->where('entity_id', $id)->orderByDesc('sequence')->first();
        if (! $e || ! hash_equals($hash, $e->after_data['checksum'] ?? '') || ! app(AuditTrailService::class)->authenticate($e->id)) {
            throw new DomainException('CASH_EVIDENCE_INTEGRITY');
        }
    }

    public function workflow(CashWorkflow $w): void
    {
        $p = $w->payload;
        if (! hash_equals($w->content_hash, app(SnapshotEvidence::class)->hash($p))) {
            throw new DomainException('CASH_EVIDENCE_INTEGRITY');
        }
        foreach (['id', 'kind', 'company_id', 'counterparty_company_id', 'bank_account_id', 'sap_data_source_id', 'environment', 'company_db', 'currency_code', 'week_start', 'cutoff', 'revision', 'revision_of_id', 'maker_id', 'request_key'] as $key) {
            if (($p['namespace'][$key] ?? null) !== $w->$key) {
                throw new DomainException('CASH_NAMESPACE_INTEGRITY');
            }
        }
        $e = AuditEvent::where('action', 'cash.created')->where('entity_id', $w->id)->first();
        $this->event('cash.created', $w->id, $w->content_hash);
        if (! $e || $e->actor_id !== $w->maker_id || $e->company_id !== $w->company_id) {
            throw new DomainException('CASH_EVIDENCE_INTEGRITY');
        }
        if ($w->status !== 'draft' || $w->version !== 1) {
            $last = AuditEvent::where('action', 'cash.transitioned')->where('entity_id', $w->id)->orderByDesc('sequence')->first();
            if (! $last || ($last->after_data['version'] ?? null) !== $w->version || ($last->after_data['status'] ?? null) !== $w->status || ! app(AuditTrailService::class)->authenticate($last->id)) {
                throw new DomainException('CASH_WORKFLOW_STATE_INTEGRITY');
            }
            if (($w->status === 'reviewed' && $last->actor_id !== $w->reviewer_id) || ($w->status === 'approved' && $last->actor_id !== $w->approver_id) || ($w->status === 'submitted' && $last->actor_id !== $w->maker_id)) {
                throw new DomainException('CASH_WORKFLOW_ACTOR_INTEGRITY');
            }
        }
    }

    public function source(string $id, array $objects, string $cutoff, bool $current = true): array
    {
        $e = app(SnapshotEvidence::class)->readFinancial($id, $objects, $cutoff, $current);
        $this->event('sync.completed', $id, $e['snapshot']->content_hash);
        if ($e['coverage']) {
            $this->event('sync.coverage', $id, app(SnapshotEvidence::class)->hash($e['coverage']));
        }

        return $e;
    }

    public function latestSource(int $source, string $start, string $end, array $objects = ['JournalEntries', 'ChartOfAccounts']): ?SapSnapshot
    {
        return SapSnapshot::query()->select('sap_snapshots.*')->join('audit_events as cash_sync', function ($join) {
            $join->on('cash_sync.entity_id', '=', 'sap_snapshots.id')->where('cash_sync.action', 'sync.completed');
        })->where('sap_snapshots.sap_data_source_id', $source)->where('sap_snapshots.period_start', '<=', $start)
            ->where('sap_snapshots.period_end', '>=', $end)->withRequiredObjects($objects)->orderByDesc('cash_sync.sequence')->first();
    }

    public function snapshot(CashSnapshot $s): array
    {
        $w = CashWorkflow::findOrFail($s->cash_workflow_id);
        $this->workflow($w);
        $p = $s->payload;
        if ($w->status !== 'approved' || $w->approver_id !== $s->approver_id || ! hash_equals($s->content_hash, app(SnapshotEvidence::class)->hash($p)) || ($p['input_hash'] ?? null) !== $w->content_hash || ($p['input'] ?? null) !== $w->payload) {
            throw new DomainException('CASH_EVIDENCE_INTEGRITY');
        }
        foreach (['kind', 'company_id', 'counterparty_company_id', 'bank_account_id', 'sap_data_source_id', 'environment', 'company_db', 'currency_code', 'week_start', 'cutoff', 'revision'] as $key) {
            if ($w->$key !== $s->$key) {
                throw new DomainException('CASH_NAMESPACE_INTEGRITY');
            }
        }
        $this->event('cash.snapshot_completed', $s->id, $s->content_hash);

        return $p;
    }

    public function statement(ApprovedStatementSnapshot $s): array
    {
        $a = $this->account($s->bank_account_id);
        $b = BankStatement::findOrFail($s->bank_statement_id);
        if ($b->status !== 'approved' || $s->company_id !== $a->company_id || $s->environment !== $a->environment || $s->currency_code !== $a->currency_code || ! hash_equals($s->content_hash, app(SnapshotEvidence::class)->hash($s->payload))) {
            throw new DomainException('CASH_STATEMENT_INTEGRITY');
        }
        $this->event('statement.snapshot_completed', $s->id, $s->content_hash);
        if (! app(StatementEvidence::class)->check($b)['validation']['validated']) {
            throw new DomainException('CASH_STATEMENT_INTEGRITY');
        }

        return $s->payload;
    }

    public function cutoff(int $account, string $cutoff): array
    {
        $out = ['account_id' => $account, 'cutoff' => $cutoff, 'quality' => 'MISSING', 'balance' => null, 'last_known_balance' => null, 'statement_snapshot_id' => null, 'sap_snapshot_id' => null, 'reason' => 'CASH_STATEMENT_MISSING'];
        try {
            $a = $this->account($account);
            $out += ['company_id' => $a->company_id, 'currency' => $a->currency_code, 'source_id' => $a->sap_data_source_id];
            $s = ApprovedStatementSnapshot::where('bank_account_id', $a->id)->where('environment', $a->environment)->where('period_end', '<=', $cutoff)->orderByDesc('period_end')->orderByDesc('approved_at')->first();
            if (! $s) {
                return $out;
            }
            $p = $this->statement($s);
            $out['statement_snapshot_id'] = $s->id;
            $out['evidence_date'] = $s->period_end;
            $out['last_known_balance'] = $p['closing_balance'];
            $out['quality'] = 'PROVISIONAL';
            $out['reason'] = 'CASH_LAST_KNOWN_ONLY';
            if ($s->period_end !== $cutoff) {
                return $out;
            }
            $sap = $this->latestSource($a->sap_data_source_id, $s->period_start, $cutoff);
            if (! $sap) {
                return $out;
            }
            $out['sap_snapshot_id'] = $sap->id;
            $this->source($sap->id, ['JournalEntries', 'ChartOfAccounts'], $cutoff);
            $comparison = app(BankReconciliation::class)->compare($a->id, $sap->id, $s->id, $cutoff);
            $out['comparison'] = $comparison;
            if ($comparison['status'] === 'balanced') {
                $out['quality'] = 'VERIFIED';
                $out['balance'] = $p['closing_balance'];
                $out['reason'] = null;
            }
        } catch (DomainException $e) {
            $out['quality'] = in_array($e->getMessage(), ['CASH_INVALID_MASTER', 'CASH_BANK_GL_MAPPING_AMBIGUOUS', 'BANK_GL_CURRENCY_UNPROVEN'], true) ? 'INVALID_MASTER' : 'MISSING';
            $out['last_known_balance'] = null;
            $out['reason'] = $e->getMessage();
        }

        return $out;
    }

    public function matched(BankTransaction $tx, string $cutoff): array
    {
        $bank = app(BankReconciliation::class);
        $b = $bank->bank($tx, $cutoff);
        if (D::cmp($bank->bankConsumed($tx->id), $b['amount']) !== 0) {
            throw new DomainException('CASH_BANK_NOT_FULLY_MATCHED');
        }
        $rows = BankAllocation::where('bank_transaction_id', $tx->id)->get();
        $ids = app(\App\Services\Reconciliation\BankAllocationReversal::class)->active($rows)->pluck('reconciliation_snapshot_id')->unique()->sort()->values()->all();
        foreach ($ids as $id) {
            $s = ReconciliationSnapshot::findOrFail($id);
            app(ReconciliationWorkflow::class)->integrity(ReconciliationCase::findOrFail($s->reconciliation_case_id));
            if ($s->cutoff > $cutoff) {
                throw new DomainException('CASH_MATCH_AFTER_ASOF');
            }
            $this->event('recon.snapshot_completed', $s->id, $s->content_hash);
            $original = $this->source($s->sap_snapshot_id, ['JournalEntries', 'ChartOfAccounts'], $s->cutoff, false);
            $latest = $this->latestSource($s->sap_data_source_id, $original['snapshot']->period_start, $s->cutoff) ?? throw new DomainException('CASH_SOURCE_MISSING');
            $e = $this->source($latest->id, ['JournalEntries', 'ChartOfAccounts'], $s->cutoff);
            $a = $bank->account($tx->bank_account_id, $e);
            $lines = $bank->lines($e, $a, $s->cutoff);
            foreach ($s->payload['allocations'] as $allocation) {
                if ($allocation['bank_transaction_id'] === $tx->id) {
                    $original = $s->payload['gl_evidence'][$allocation['gl_key']] ?? null;
                    if (! $original || ($lines[$allocation['gl_key']] ?? null) !== $original) {
                        throw new DomainException('CASH_MATCH_SOURCE_CHANGED');
                    }
                }
            }
        }

        return $b + ['matching_snapshots' => $ids];
    }

    /** Report-only batch. Proofs live only inside this call, never across requests or mutations. */
    public function matchedBatch(iterable $transactions, string $cutoff): array
    {
        $transactions = collect($transactions)->keyBy('id');
        if ($transactions->count() > 10000) {
            throw new DomainException('REPORT_TRANSACTION_LIMIT');
        }
        if ($transactions->isEmpty()) {
            return [];
        }
        $bank = app(BankReconciliation::class);
        $out = $info = $consumed = [];
        // A bad statement must not conceal valid transactions from another statement.
        foreach ($transactions->groupBy('approved_statement_snapshot_id') as $group) {
            try {
                $info += $bank->bankBatch($group, $cutoff);
            } catch (DomainException) {
                foreach ($group as $tx) {
                    try { $info[$tx->id] = $bank->bank($tx, $cutoff); }
                    catch (DomainException $e) { $out[$tx->id] = ['match' => null, 'reason' => $e->getMessage()]; }
                }
            }
        }
        try {
            $consumed = $bank->bankConsumedBatch(array_keys($info));
        } catch (DomainException) {
            foreach (array_keys($info) as $id) {
                try { $consumed[$id] = $bank->bankConsumed($id); }
                catch (DomainException $e) { $out[$id] = ['match' => null, 'reason' => $e->getMessage()]; }
            }
        }
        $rows = BankAllocation::whereIn('bank_transaction_id', $transactions->keys())->get();
        $allocations = app(\App\Services\Reconciliation\BankAllocationReversal::class)->active($rows)->groupBy('bank_transaction_id');
        $snapshots = $sources = $latestSources = $proofs = [];
        $readSource = function (string $id, string $asOf, bool $current) use (&$sources): array {
            // Financial projection rows do not depend on cutoff. Keep the original
            // snapshot date gate even when reusing an already authenticated scan.
            $key = $id.'|'.($current ? 'current' : 'original');
            $cached = $sources[$id.'|current'] ?? $sources[$key] ?? null;
            if ($cached) {
                if ($asOf < $cached['snapshot']->period_start || $asOf > $cached['snapshot']->period_end) {
                    throw new DomainException('RECON_SOURCE_OR_CUTOFF');
                }
                return $cached;
            }
            $verified = $this->source($id, ['JournalEntries', 'ChartOfAccounts'], $asOf, $current);
            // A superseded original must be authenticated, but its rows are not
            // needed for comparison with the latest source. Release that copy.
            return $sources[$key] = $current ? $verified : ['snapshot' => $verified['snapshot']];
        };
        foreach ($transactions as $tx) {
            if (isset($out[$tx->id])) { continue; }
            try {
                $b = $info[$tx->id];
                if (D::cmp($consumed[$tx->id], $b['amount']) !== 0) {
                    throw new DomainException('CASH_BANK_NOT_FULLY_MATCHED');
                }
                $ids = $allocations->get($tx->id, collect())->pluck('reconciliation_snapshot_id')->unique()->sort()->values()->all();
                foreach ($ids as $id) {
                    $key = $id.'|'.$tx->bank_account_id;
                    if (!isset($proofs[$key])) {
                        try {
                            $s = $snapshots[$id] ??= ReconciliationSnapshot::findOrFail($id);
                            app(ReconciliationWorkflow::class)->integrity(ReconciliationCase::findOrFail($s->reconciliation_case_id));
                            if ($s->cutoff > $cutoff) { throw new DomainException('CASH_MATCH_AFTER_ASOF'); }
                            $this->event('recon.snapshot_completed', $s->id, $s->content_hash);
                            $originalSnapshot = SapSnapshot::findOrFail($s->sap_snapshot_id);
                            $latestKey = $s->sap_data_source_id.'|'.$originalSnapshot->period_start.'|'.$s->cutoff;
                            $latest = $latestSources[$latestKey] ??= $this->latestSource($s->sap_data_source_id, $originalSnapshot->period_start, $s->cutoff);
                            if (!$latest) { throw new DomainException('CASH_SOURCE_MISSING'); }
                            if ($latest->id !== $originalSnapshot->id) { $readSource($originalSnapshot->id, $s->cutoff, false); }
                            $e = $readSource($latest->id, $s->cutoff, true);
                            $a = $bank->account($tx->bank_account_id, $e);
                            $proofs[$key] = ['payload' => $s->payload, 'lines' => $bank->lines($e, $a, $s->cutoff)];
                        } catch (DomainException $e) {
                            $proofs[$key] = ['error' => $e->getMessage()];
                        }
                    }
                    $proof = $proofs[$key];
                    if (isset($proof['error'])) { throw new DomainException($proof['error']); }
                    foreach ($proof['payload']['allocations'] as $allocation) {
                        if ($allocation['bank_transaction_id'] === $tx->id) {
                            $original = $proof['payload']['gl_evidence'][$allocation['gl_key']] ?? null;
                            if (!$original || ($proof['lines'][$allocation['gl_key']] ?? null) !== $original) {
                                throw new DomainException('CASH_MATCH_SOURCE_CHANGED');
                            }
                        }
                    }
                }
                $out[$tx->id] = ['match' => $b + ['matching_snapshots' => $ids], 'reason' => null];
            } catch (DomainException $e) {
                $out[$tx->id] = ['match' => null, 'reason' => $e->getMessage()];
            }
        }
        return $out;
    }

    public function invoice(BankAccount $a, array $line, string $cutoff): array
    {
        if($line['module']==='ar'&&$a->sap_data_source_id!==null){app(\App\Services\Reconciliation\ArReceiptPlanning::class)->assertFutureReceipt($a->sap_data_source_id,$line['invoice_key'],$a->currency_code);}
        if($line['module']==='ap'&&$a->sap_data_source_id!==null){app(\App\Services\Reconciliation\ApPaymentPlanning::class)->assertFuturePayment($a->sap_data_source_id,$line['invoice_key'],$a->currency_code);}
        $s = ReconciliationSnapshot::where('module', $line['module'])->findOrFail($line['reconciliation_snapshot_id']);
        $c = ReconciliationCase::findOrFail($s->reconciliation_case_id);
        app(ReconciliationWorkflow::class)->integrity($c);
        if ($c->status !== 'approved' || $s->cutoff !== $cutoff || $s->company_id !== $a->company_id || $s->sap_data_source_id !== $a->sap_data_source_id || $s->environment !== $a->environment || $s->currency_code !== $a->currency_code || ! hash_equals($s->content_hash, app(SnapshotEvidence::class)->hash($s->payload))) {
            throw new DomainException('CASH_PLAN_SOURCE_SCOPE');
        }
        $this->event('recon.snapshot_completed', $s->id, $s->content_hash);
        $engine = app(ReconciliationWorkflow::class)->documentEngine($line['module']);
        $this->source($s->sap_snapshot_id, $engine->requiredObjects(), $cutoff);
        $p = $engine->prepare($s->sap_snapshot_id, $cutoff, $a->currency_code, $s->payload['control_account'], $s->payload['card_code'] ?? null);
        $row = collect($p['rows'])->firstWhere('invoice_key', $line['invoice_key']);
        if (! $row || $row['open_amount'] === null || D::cmp($row['open_amount'], '0') <= 0) {
            throw new DomainException('CASH_PLAN_OUTSTANDING_UNKNOWN');
        }

        return ['review_snapshot_id' => $s->id, 'sap_snapshot_id' => $s->sap_snapshot_id, 'invoice_key' => $line['invoice_key'], 'open_amount' => $row['open_amount'], 'source_id' => $a->sap_data_source_id, 'module' => $line['module'], 'row_hash' => app(SnapshotEvidence::class)->hash($row)];
    }

    public function transfer(BankTransaction $tx): ?array
    {
        $leg = DB::table('bank_transfer_legs')->where('bank_transaction_id', $tx->id)->first();
        if (! $leg) {
            return null;
        }
        $s = ReconciliationSnapshot::findOrFail($leg->reconciliation_snapshot_id);
        app(ReconciliationWorkflow::class)->integrity(ReconciliationCase::findOrFail($s->reconciliation_case_id));
        $this->event('recon.snapshot_completed', $s->id, $s->content_hash);
        if (! hash_equals($s->content_hash, app(SnapshotEvidence::class)->hash($s->payload)) || ($s->payload['kind'] ?? null) !== 'transfer') {
            throw new DomainException('CASH_TRANSFER_INTEGRITY');
        }
        $found = collect($s->payload['legs'])->firstWhere('id', $tx->id);
        if (! $found || $found['amount'] !== $leg->amount || $found['company_id'] !== $tx->company_id || $found['currency'] !== $tx->currency_code) {
            throw new DomainException('CASH_TRANSFER_INTEGRITY');
        }

        return ['snapshot_id' => $s->id, 'company_ids' => $s->payload['company_ids'], 'legs' => $s->payload['legs']];
    }
}
