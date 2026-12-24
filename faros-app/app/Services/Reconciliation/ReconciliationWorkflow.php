<?php

namespace App\Services\Reconciliation;

use App\Models\AuditEvent;
use App\Models\BankAccount;
use App\Models\BankMatchCurrent;
use App\Models\BankTransaction;
use App\Models\ReconciliationCase;
use App\Models\ReconciliationSnapshot;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\ApprovalPolicy;
use App\Services\AuditTrailService;
use App\Services\WorkflowIndependence;
use App\Support\Decimal;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ReconciliationWorkflow
{
    public function documentEngine(string $module): DocumentSettlement
    {
        return match ($module) {
            'ar' => app(ArReconciliation::class),'ap' => app(ApReconciliation::class),default => throw new DomainException('RECON_MODULE_NOT_IMPLEMENTED')
        };
    }

    public function createDocument(User $actor, string $module, array $input): ReconciliationCase
    {
        $engine = $this->documentEngine($module);
        $d = Validator::make($input, ['sap_snapshot_id' => ['required', 'uuid'], 'cutoff' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'currency' => ['required', 'regex:/^[A-Z]{3}$/D'], 'control_account' => ['required', 'string', 'max:64'], 'card_code' => ['nullable', 'string', 'max:64'], 'request_key' => ['required', 'uuid']])->validate();
        $d['card_code'] = $d['card_code'] ?? null;
        $handoffId = Validator::make($input, ['handoff_id' => 'nullable|uuid'])->validate()['handoff_id'] ?? null;
        if ($handoffId) {
            $d['handoff_id'] = $handoffId;
        }
        $snapshot = SapSnapshot::findOrFail($d['sap_snapshot_id']);
        app(AccessControl::class)->authorize($actor, $module.'.reconcile', $snapshot->company_id);
        $request = $d;
        unset($request['request_key']);
        $requestHash = app(SnapshotEvidence::class)->hash($request);

        return $this->creation($actor, function () use ($actor, $module, $d, $snapshot, $engine, $requestHash) {
            $this->locks($actor, $module.'.reconcile', [$snapshot->company_id]);
            SapDataSource::whereKey($snapshot->sap_data_source_id)->lockForUpdate()->firstOrFail();
            $key = hash('sha256', $d['request_key']);
            if ($old = ReconciliationCase::where('maker_id', $actor->id)->where('module', $module)->where('request_key', $key)->first()) {
                $this->integrity($old);
                if (($old->payload['request_hash'] ?? null) !== $requestHash) {
                    throw new DomainException('RECON_IDEMPOTENCY_CONFLICT');
                }

                return $old;
            }
            $p = $engine->prepare($snapshot->id, $d['cutoff'], $d['currency'], $d['control_account'], $d['card_code']);
            $p['request_hash'] = $requestHash;
            $p['namespace'] = ['module' => $module, 'company_id' => $snapshot->company_id, 'sap_data_source_id' => $snapshot->sap_data_source_id, 'environment' => $snapshot->environment, 'company_db' => $snapshot->company_db, 'sap_snapshot_id' => $snapshot->id, 'bank_account_id' => null, 'cutoff' => $d['cutoff'], 'currency_code' => $d['currency'], 'maker_id' => $actor->id];
            $case = ReconciliationCase::create($p['namespace'] + ['id' => (string) Str::uuid(), 'payload' => $p, 'content_hash' => app(SnapshotEvidence::class)->hash($p), 'request_key' => $key, 'status' => 'draft', 'version' => 1]);
            $this->event($case, $actor, 'created');
            app(ApprovalPolicy::class)->bind($case, $actor);
            if (isset($d['handoff_id'])) {
                app(BankDocumentHandoff::class)->link($actor, $d['handoff_id'], $case);
            }

            return $case;
        }, 3);
    }

    public function createHolding(User $actor, array $input): ReconciliationCase
    {
        $d = Validator::make($input, ['ap_snapshot_id' => ['required', 'uuid'], 'bank_transaction_id' => ['required', 'uuid'], 'invoice_key' => ['required', 'string', 'max:128'], 'application_key' => ['required', 'string', 'max:191'], 'amount' => ['required', 'string', 'max:64'], 'request_key' => ['required', 'uuid']])->validate();
        $d['amount'] = Decimal::of($d['amount'], 'plain', false);
        $ap = ReconciliationSnapshot::where('module', 'ap')->findOrFail($d['ap_snapshot_id']);
        $bank = BankTransaction::findOrFail($d['bank_transaction_id']);
        $companies = array_values(array_unique([$ap->company_id, $bank->company_id]));
        sort($companies);
        foreach ($companies as $company) {
            app(AccessControl::class)->authorize($actor, 'ap.reconcile', $company);
        }$this->holdingReadAccess($actor, $bank->company_id);
        $request = $d;
        unset($request['request_key']);
        $requestHash = app(SnapshotEvidence::class)->hash($request);

        return $this->creation($actor, function () use ($actor, $d, $ap, $bank, $companies, $requestHash) {
            $this->locks($actor, 'ap.reconcile', $companies);
            $this->holdingReadAccess($actor, $bank->company_id);
            $account = BankAccount::findOrFail($bank->bank_account_id);
            $sourceIds = [$ap->sap_data_source_id, $account->sap_data_source_id];
            SapDataSource::whereIn('id', $sourceIds)->orderBy('id')->lockForUpdate()->get();
            BankAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            $key = hash('sha256', $d['request_key']);
            if ($old = ReconciliationCase::where('maker_id', $actor->id)->where('module', 'ap_hold')->where('request_key', $key)->first()) {
                $this->integrity($old);
                if (($old->payload['request_hash'] ?? null) !== $requestHash) {
                    throw new DomainException('RECON_IDEMPOTENCY_CONFLICT');
                }

                return $old;
            }
            $p = app(HoldingReconciliation::class)->prepare($ap->id, $bank->id, $d['invoice_key'], $d['application_key'], $d['amount']);
            $p['request_hash'] = $requestHash;
            $p['namespace'] = ['module' => 'ap_hold', 'company_id' => $ap->company_id, 'sap_data_source_id' => $ap->sap_data_source_id, 'environment' => $ap->environment, 'company_db' => $ap->company_db, 'sap_snapshot_id' => $ap->sap_snapshot_id, 'bank_account_id' => null, 'cutoff' => $ap->cutoff, 'currency_code' => $ap->currency_code, 'maker_id' => $actor->id];
            $c = ReconciliationCase::create($p['namespace'] + ['id' => (string) Str::uuid(), 'payload' => $p, 'content_hash' => app(SnapshotEvidence::class)->hash($p), 'request_key' => $key, 'status' => 'draft', 'version' => 1]);
            $this->event($c, $actor, 'created');
            app(ApprovalPolicy::class)->bind($c, $actor);

            return $c;
        }, 3);
    }

    public function createBank(User $actor, array $input, array $claimReservationIds = [], bool $submitManual = false, bool $completeMatching = false): ReconciliationCase
    {
        $manual = array_key_exists('manual_allocations', $input);
        $d = Validator::make($input, [
            'kind' => ['required', Rule::in($manual ? ['matching'] : ['matching', 'transfer'])],
            'bank_account_id' => ['required', 'integer', 'min:1'],
            'sap_snapshot_id' => ['required', 'uuid'],
            'cutoff' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'request_key' => ['required', 'uuid'],
            'allocations' => [$manual ? 'prohibited' : Rule::requiredIf(($input['kind'] ?? '') === 'matching' && ! isset($input['document_allocations'])), 'array', 'max:100'],
            'document_allocations' => [$manual ? 'prohibited' : 'sometimes', 'array', 'min:1', 'max:100'],
            'allocation_bank_transaction_id' => ['required_with:document_allocations', 'uuid'],
            'manual_allocations' => ['sometimes', 'required', 'array', 'min:1', 'max:100'],
            'manual_allocations.*' => ['required', 'array:bank_transaction_id,document_id,amount'],
            'manual_allocations.*.bank_transaction_id' => ['required', 'uuid'],
            'manual_allocations.*.document_id' => ['required', 'regex:/^[a-f0-9]{64}$/D'],
            'manual_allocations.*.amount' => ['required', 'regex:/^\d{1,16}(?:\.\d{1,4})?$/D'],
            'manual_evidence' => [$manual ? 'sometimes' : 'prohibited', 'array:reference,note'],
            'manual_evidence.reference' => ['nullable', 'string', 'max:120'],
            'manual_evidence.note' => [$manual ? 'nullable' : 'prohibited', 'string', 'max:800'],
            'left' => ['required_if:kind,transfer', 'uuid'],
            'right' => ['required_if:kind,transfer', 'uuid'],
        ])->validate();
        $account = BankAccount::findOrFail($d['bank_account_id']);
        $companies = [$account->company_id];
        if ($d['kind'] === 'transfer') {
            foreach ([$d['left'], $d['right']] as $id) {
                $companies[] = BankTransaction::findOrFail($id)->company_id;
            }
        }
        $companies = array_values(array_unique($companies));
        sort($companies);
        foreach ($companies as $company) {
            app(AccessControl::class)->authorize($actor, 'bank.match.create', $company);
        }
        $completeMatching = $d['kind'] === 'matching' && $completeMatching;
        $submitManual = $manual && ! $completeMatching && $submitManual && app(AccessControl::class)->allows($actor, 'bank.match.submit', $account->company_id);
        $request = $d;
        unset($request['request_key']);
        $requestHash = app(SnapshotEvidence::class)->hash($request);

        return $this->creation($actor, function () use ($actor, $d, $account, $companies, $requestHash, $claimReservationIds, $submitManual, $completeMatching) {
            $this->locks($actor, 'bank.match.create', $companies);
            if ($submitManual) {
                $this->locks($actor, 'bank.match.submit', $companies);
            }
            if ($account->sap_data_source_id && app(BankReservations::class)->required($account->sap_data_source_id)) {
                if ($account->sap_data_source_id) { SapDataSource::whereKey($account->sap_data_source_id)->lockForUpdate()->firstOrFail(); }
                BankAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            }
            $key = hash('sha256', $d['request_key']);
            if ($old = ReconciliationCase::where('maker_id', $actor->id)->where('module', 'bank')->where('request_key', $key)->first()) {
                $this->integrity($old);
                if (($old->payload['request_hash'] ?? null) !== $requestHash) {
                    throw new DomainException('RECON_IDEMPOTENCY_CONFLICT');
                }

                return $old;
            }
            $bank = app(BankReconciliation::class);
            if ($d['kind'] === 'transfer') {
                $e = app(SnapshotEvidence::class)->readBank($d['sap_snapshot_id'], $account->id, $d['cutoff']);
                $bank->account($account->id, $e);
                $s = $e['snapshot'];
                unset($e);
                $p = $bank->transfer($d['left'], $d['right'], $d['cutoff']);
            } else {
                // prepare() authenticates the full snapshot and account before resolving the allocation.
                $p = $bank->prepare($account->id, $d['sap_snapshot_id'], $d['cutoff'], $d);
                $s = SapSnapshot::findOrFail($p['snapshot_id']);
            }
            if ($d['kind'] === 'transfer' && ! in_array($account->id, array_column($p['legs'], 'account_id'), true)) {
                throw new DomainException('BANK_TRANSFER_PRIMARY_ACCOUNT');
            }
            $documentRights = [];
            foreach ($p['document_evidence'] ?? [] as $document) {
                if (isset($documentRights[$document['family']])) { continue; }
                $documentRights[$document['family']] = true;
                if (! app(BankAllocationDocuments::class)->permission($actor, $account, $document)) { throw new AuthorizationException('BANK_DOCUMENT_PERMISSION'); }
            }
            if(\Illuminate\Support\Facades\Schema::hasTable('reconciliation_tasks')){app(ReconciliationTasks::class)->assertNotHeld($p['kind']==='transfer'?array_column($p['legs'],'id'):array_column($p['allocations'],'bank_transaction_id'));}
            if ($completeMatching) { $p['allocation_mode'] = 'direct_matching'; }
            $p['request_hash'] = $requestHash;
            $p['namespace'] = ['module' => 'bank', 'company_id' => $s->company_id, 'sap_data_source_id' => $s->sap_data_source_id, 'environment' => $s->environment, 'company_db' => $s->company_db, 'sap_snapshot_id' => $s->id, 'bank_account_id' => $account->id, 'cutoff' => $d['cutoff'], 'currency_code' => $p['currency'], 'maker_id' => $actor->id];
            $case = ReconciliationCase::create($p['namespace'] + ['id' => (string) Str::uuid(), 'payload' => $p, 'content_hash' => app(SnapshotEvidence::class)->hash($p), 'request_key' => $key, 'status' => $completeMatching ? 'matched' : 'draft', 'version' => 1]);
            $this->event($case, $actor, 'created');
            if (! $completeMatching) { app(ApprovalPolicy::class)->bind($case, $actor); }
            if ($account->sap_data_source_id && app(BankReservations::class)->required($account->sap_data_source_id)) {
                app(BankReservations::class)->case($actor, $case, $p, $claimReservationIds);
            }
            if ($completeMatching) {
                app(BankReservations::class)->workflow($actor, $case);
                $this->event($case, $actor, 'matched');
                $completed = BankMatchCurrent::where('reconciliation_case_id', $case->id)->where('matching_status', 'MATCHED')->pluck('bank_transaction_id')->all();
                if (\Illuminate\Support\Facades\Schema::hasTable('reconciliation_tasks')) { app(ReconciliationTasks::class)->closeFinalized($actor, $completed); }
            }
            if ($submitManual) {
                // Policy binding and the capacity checks above run in this same transaction.
                $case->update(['status' => 'submitted', 'version' => $case->version + 1]);
                $this->event($case, $actor, 'submitted');
                if (app(BankReservations::class)->required($case->sap_data_source_id)) {
                    app(BankReservations::class)->workflow($actor, $case);
                }
            }

            return $case;
        }, 3);
    }

    public function createBankReversal(User $actor, string $originalSnapshotId, string $reason, string $requestKey): ReconciliationCase
    {
        $data = Validator::make(['snapshot' => $originalSnapshotId, 'reason' => trim($reason), 'key' => $requestKey], [
            'snapshot' => 'required|uuid', 'reason' => 'required|string|min:5|max:500', 'key' => 'required|uuid',
        ])->validate();
        $original = ReconciliationSnapshot::where('module', 'bank')->findOrFail($data['snapshot']);
        app(AccessControl::class)->authorize($actor, 'bank.match.create', $original->company_id);
        $key = hash('sha256', $data['key']);
        $requestHash = app(SnapshotEvidence::class)->hash(['snapshot' => $original->id, 'reason' => $data['reason']]);

        return $this->creation($actor, function () use ($actor, $original, $data, $key, $requestHash) {
            $this->locks($actor, 'bank.match.create', [$original->company_id]);
            SapDataSource::whereKey($original->sap_data_source_id)->lockForUpdate()->firstOrFail();
            $originalCase = ReconciliationCase::findOrFail($original->reconciliation_case_id);
            BankAccount::whereKey($originalCase->bank_account_id)->lockForUpdate()->firstOrFail();
            $old = ReconciliationCase::where('maker_id', $actor->id)->where('module', 'bank')->where('request_key', $key)->first();
            if ($old) {
                $this->integrity($old);
                if (($old->payload['request_hash'] ?? null) !== $requestHash) {
                    throw new DomainException('RECON_IDEMPOTENCY_CONFLICT');
                }

                return $old;
            }
            $payload = app(BankAllocationReversal::class)->prepare($original, $data['reason']);
            $namespace = $originalCase->only(['module', 'company_id', 'sap_data_source_id', 'environment', 'company_db',
                'sap_snapshot_id', 'bank_account_id', 'cutoff', 'currency_code']);
            $namespace['maker_id'] = $actor->id;
            $payload += ['request_hash' => $requestHash, 'namespace' => $namespace];
            $case = ReconciliationCase::create($namespace + ['id' => (string) Str::uuid(), 'payload' => $payload,
                'content_hash' => app(SnapshotEvidence::class)->hash($payload), 'request_key' => $key, 'status' => 'draft', 'version' => 1]);
            $this->event($case, $actor, 'created');
            app(ApprovalPolicy::class)->bind($case, $actor);

            return $case;
        }, 3);
    }

    public function transition(User $actor, string $id, string $action, int $version): ?ReconciliationSnapshot
    {
        return $this->transitionCase($actor, $id, $action, $version, false);
    }

    /** Policy-authenticated machine decision, never a manual route parameter. */
    public function transitionAutomatic(User $actor, string $id, string $action, int $version): ?ReconciliationSnapshot
    {
        if (!in_array($action, ['submit','review','approve'], true)) { throw new DomainException('RECON_ACTION_INVALID'); }
        return $this->transitionCase($actor, $id, $action, $version, true);
    }

    private function transitionCase(User $actor, string $id, string $action, int $version, bool $automatic): ?ReconciliationSnapshot
    {
        if (! in_array($action, ['submit', 'review', 'return', 'reject', 'approve', 'withdraw'], true)) {
            throw new DomainException('RECON_ACTION_INVALID');
        }
        $initial = ReconciliationCase::findOrFail($id);
        if ($action === 'withdraw' && ($initial->module !== 'bank' || ($initial->payload['kind'] ?? null) !== 'matching')) {
            throw new DomainException('RECON_ACTION_INVALID');
        }
        $permission = $this->permission($initial->module, match ($action) {
            'return', 'reject' => 'review',
            'withdraw' => 'create',
            default => $action,
        });
        if ($initial->module === 'ap_hold') {
            $this->holdingReadAccess($actor, $initial->payload['holding_company_id']);
        }
        $companies = $initial->payload['company_ids'] ?? [$initial->company_id];
        foreach ($companies as $company) {
            app(AccessControl::class)->authorize($actor, $permission, $company);
        }
        try {
            return DB::transaction(function () use ($actor, $id, $action, $version, $permission, $companies, $automatic) {
                $this->locks($actor, $permission, $companies);
                $c = ReconciliationCase::whereKey($id)->lockForUpdate()->firstOrFail();
                $this->integrity($c);
                if ($c->module === 'bank' && $c->status === 'matched') {
                    throw new DomainException('BANK_ALLOCATION_RECORDED');
                }
                $reversal = $c->module === 'bank' && ($c->payload['kind'] ?? null) === 'reversal';
                if ($reversal && in_array($action, ['review', 'return', 'reject', 'approve'], true)
                    && ($actor->id === $c->maker_id || ($action === 'approve' && $actor->id === $c->reviewer_id))) {
                    throw new DomainException('RECON_INDEPENDENCE_REQUIRED');
                }
                if ($c->module === 'ap_hold') {
                    $this->holdingReadAccess($actor, $c->payload['holding_company_id']);
                }
                if ($c->status === 'approved') {
                    $old = ReconciliationSnapshot::where('reconciliation_case_id', $id)->sole();
                    if ($action === 'approve' && $old->approver_id === $actor->id && $old->request_version === $version) {
                        return $old;
                    }throw new DomainException('RECON_ALREADY_APPROVED');
                }
                if ($c->version !== $version) {
                    throw new DomainException('RECON_STALE_VERSION');
                }
                if($c->status==='rejected'){throw new DomainException('RECON_TERMINAL_CASE');}
                if ($action === 'withdraw') {
                    if ($c->maker_id !== $actor->id || ! in_array($c->status, ['draft', 'changes_requested'], true)) {
                        throw new DomainException('RECON_MAKER_DRAFT_REQUIRED');
                    }
                    $this->resourceLocks($c);
                    $c->update(['status' => 'rejected', 'reviewer_id' => null, 'version' => $c->version + 1]);
                    if (app(BankReservations::class)->required($c->sap_data_source_id)) {
                        app(BankReservations::class)->releaseCase($actor, $c);
                        app(BankReservations::class)->workflow($actor, $c);
                    }
                    $this->event($c, $actor, 'withdrawn');

                    return null;
                }
                $automation = $automatic ? ($c->module==='ar' ? app(ArMatchedApproval::class) : app(BankMatchingAutomation::class)) : null;
                $automaticAuthority = $automation?->authorizeAutomaticCase($actor, $c);
                if($action==='reject'){
                    if(!in_array($c->status,['submitted','reviewed'],true)||app(WorkflowIndependence::class)->overlaps($actor, [$c->maker_id])){throw new DomainException('RECON_INDEPENDENCE_REQUIRED');}
                    app(ApprovalPolicy::class)->enforce($c,$actor,'reviewer');$this->resourceLocks($c);
                    $c->update(['status'=>'rejected','reviewer_id'=>$actor->id,'version'=>$c->version+1]);
                    if($c->module==='bank'&&app(BankReservations::class)->required($c->sap_data_source_id)){app(BankReservations::class)->releaseCase($actor,$c);app(BankReservations::class)->workflow($actor,$c);}
                    $this->event($c,$actor,'rejected');
                    if(($c->payload['kind']??null)==='ar_allocation'){app(ArProposals::class)->claims($actor,$c,'RELEASED');}
                    if(($c->payload['kind']??null)==='ap_allocation'){app(ApProposals::class)->claims($actor,$c,'RELEASED');}
                    return null;
                }
                if ($action === 'return') {
                    if (! in_array($c->status, ['submitted', 'reviewed'], true) || app(WorkflowIndependence::class)->overlaps($actor, [$c->maker_id])) {
                        throw new DomainException('RECON_INDEPENDENCE_REQUIRED');
                    }$c->update(['status' => 'changes_requested', 'reviewer_id' => null, 'version' => $c->version + 1]);
                    if ($c->module === 'bank' && app(BankReservations::class)->required($c->sap_data_source_id)) {
                        $this->resourceLocks($c);
                        app(BankReservations::class)->releaseCase($actor, $c);
                        app(BankReservations::class)->workflow($actor, $c);
                    }
                    $this->event($c, $actor, 'returned');
                    if(($c->payload['kind']??null)==='ar_allocation'){$this->resourceLocks($c);app(ArProposals::class)->claims($actor,$c,'RELEASED');}
                    if(($c->payload['kind']??null)==='ap_allocation'){$this->resourceLocks($c);app(ApProposals::class)->claims($actor,$c,'RELEASED');}

                    return null;
                }
                if ($action === 'submit' && ($c->maker_id !== $actor->id || ! in_array($c->status, ['draft', 'changes_requested'], true))) {
                    throw new DomainException('RECON_MAKER_DRAFT_REQUIRED');
                }
                if ($action === 'review' && ($c->status !== 'submitted' || (!$automatic && app(WorkflowIndependence::class)->overlaps($actor, [$c->maker_id])))) {
                    throw new DomainException('RECON_INDEPENDENCE_REQUIRED');
                }
                if ($action === 'approve' && ($c->status !== 'reviewed' || (!$automatic && app(WorkflowIndependence::class)->overlaps($actor, [$c->maker_id, $c->reviewer_id])))) {
                    throw new DomainException('RECON_INDEPENDENCE_REQUIRED');
                }
                app(ApprovalPolicy::class)->enforce($c, $actor, match ($action) {
                    'submit' => 'preparer','approve' => 'approver',default => 'reviewer'
                });
                // Lock sources/accounts in consistent order, also serializing canonical capacities across snapshots.
                $this->resourceLocks($c);
                if ($c->module === 'bank' && \Illuminate\Support\Facades\Schema::hasTable('reconciliation_tasks')) {
                    app(ReconciliationTasks::class)->assertNotHeld(($c->payload['kind']??null)==='transfer'?array_column($c->payload['legs'],'id'):array_column($c->payload['allocations'] ?? [], 'bank_transaction_id'));
                }
                $fresh = $this->revalidate($c);
                if ($c->module === 'bank' && ! $reversal) { app(BankReferenceException::class)->assertCase($c); }
                if (! hash_equals($c->content_hash, app(SnapshotEvidence::class)->hash($fresh))) {
                    throw new DomainException('RECON_EVIDENCE_CHANGED');
                }
                if(($c->payload['kind']??null)==='ar_allocation'){app(ArProposals::class)->claims($actor,$c,'RESERVED');}
                if(($c->payload['kind']??null)==='ap_allocation'){app(ApProposals::class)->claims($actor,$c,'RESERVED');}
                if ($c->module === 'bank' && ! $reversal && app(BankReservations::class)->required($c->sap_data_source_id)) {
                    app(BankReservations::class)->case($actor, $c, $fresh);
                }
                if ($action !== 'approve') {
                    $c->update(['status' => $action === 'submit' ? 'submitted' : 'reviewed', 'reviewer_id' => $action === 'review' ? $actor->id : null, 'version' => $c->version + 1]);
                    $this->event($c, $actor, $action === 'submit' ? 'submitted' : 'reviewed');
                    if ($automatic) { $automation->recordAutomaticStage($actor, $c, $automaticAuthority); }
                    if ($c->module === 'bank' && app(BankReservations::class)->required($c->sap_data_source_id)) { app(BankReservations::class)->workflow($actor, $c); }

                    return null;
                }
                $review = AuditEvent::where('action', 'recon.reviewed')->where('entity_id', $c->id)->where('actor_id', $c->reviewer_id)->where('after_data->version', $c->version)->first();
                $reviewer = User::find($c->reviewer_id);
                if (! $review || ($review->after_data['checksum'] ?? null) !== $c->content_hash || ! $reviewer) {
                    throw new DomainException('RECON_REVIEW_MISSING');
                }
                foreach ($companies as $company) {
                    try {
                        app(AccessControl::class)->lockForMutation($reviewer, $this->permission($c->module, 'review'), $company);
                    } catch (AuthorizationException) {
                        throw new DomainException('RECON_REVIEWER_REVOKED');
                    }
                }
                if ($c->module === 'ap_hold') {
                    try {
                        $this->holdingReadAccess($reviewer, $c->payload['holding_company_id']);
                    } catch (AuthorizationException) {
                        throw new DomainException('RECON_REVIEWER_REVOKED');
                    }
                }
                if (! app(AuditTrailService::class)->verify()) {
                    throw new DomainException('RECON_AUDIT_INVALID');
                }
                $s = ReconciliationSnapshot::create(['id' => (string) Str::uuid(), 'reconciliation_case_id' => $c->id, 'module' => $c->module, 'company_id' => $c->company_id, 'sap_data_source_id' => $c->sap_data_source_id, 'environment' => $c->environment, 'company_db' => $c->company_db, 'sap_snapshot_id' => $c->sap_snapshot_id, 'cutoff' => $c->cutoff, 'currency_code' => $c->currency_code, 'request_version' => $version, 'version' => $version + 1, 'payload' => $fresh, 'content_hash' => $c->content_hash, 'maker_id' => $c->maker_id, 'reviewer_id' => $c->reviewer_id, 'approver_id' => $actor->id, 'approved_at' => now('UTC')]);
                if ($c->module === 'bank' && ! $reversal) {
                    app(BankReconciliation::class)->publish($s);
                } elseif ($c->module === 'ap_hold') {
                    app(HoldingReconciliation::class)->publish($s);
                } elseif (! $reversal) {
                    $this->documentEngine($c->module)->publish($s);
                }
                $c->update(['status' => 'approved', 'approver_id' => $actor->id, 'version' => $version + 1]);
                $this->event($c, $actor, 'approved');
                if(($c->payload['kind']??null)==='ar_allocation'){app(ArProposals::class)->claims($actor,$c,'APPROVED_ATTRIBUTION');}
                if(($c->payload['kind']??null)==='ap_allocation'){app(ApProposals::class)->claims($actor,$c,'APPROVED_ATTRIBUTION');}
                app(AuditTrailService::class)->append('reconciliation', 'recon.snapshot_completed', 'reconciliation_snapshot', $s->id, $actor->id, $c->company_id, after: ['checksum' => $s->content_hash, 'version' => $s->version, 'status' => 'approved']);
                if ($reversal) {
                    app(BankAllocationReversal::class)->publish($actor, $s);
                } elseif ($c->module === 'bank' && app(BankReservations::class)->required($c->sap_data_source_id)) {
                    app(BankReservations::class)->finalize($actor, $c, $s);
                }
                if ($automatic) { $automation->recordAutomaticStage($actor, $c, $automaticAuthority); }

                return $s;
            }, 3);
        } catch (DomainException|AuthorizationException $e) {
            app(AuditTrailService::class)->append('reconciliation', 'recon.action_denied', 'reconciliation_case', $id, $actor->id, $initial->company_id, after: ['reason_code' => $e instanceof DomainException && preg_match('/^(RECON|BANK|DECIMAL|SETTLEMENT|PAYMENT|CREDIT|IR|DOCUMENT|HOLDING)_[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'RECON_POLICY_REJECTED', 'status' => $action]);
            throw $e;
        }
    }

    private function creation(User $actor, callable $callback, int $attempts = 3): mixed
    {
        try {
            return DB::transaction($callback, $attempts);
        } catch (DomainException|AuthorizationException $e) {
            if ($e instanceof DomainException && $e->getMessage() === 'BANK_ALLOCATION_EVIDENCE_PENDING') {
                throw $e;
            }
            app(AuditTrailService::class)->append('security', 'approval.creation_refused', 'policy_checkpoint', actorId: $actor->id, after: ['reason_code' => 'CREATION_POLICY_OR_EVIDENCE_REFUSED']);
            throw $e;
        }
    }

    public function integrity(ReconciliationCase $c): void
    {
        if ($c->status === 'matched' && ($c->module !== 'bank' || ($c->payload['kind'] ?? null) !== 'matching' || ! isset($c->payload['allocations'])
            || ($c->payload['allocation_mode'] ?? null) !== 'direct_matching' || $c->reviewer_id !== null || $c->approver_id !== null)) {
            throw new DomainException('RECON_CASE_INTEGRITY');
        }
        foreach ($c->payload['namespace'] ?? [] as $field => $value) {
            if ($c->getAttribute($field) !== $value) {
                throw new DomainException('RECON_CASE_INTEGRITY');
            }
        }
        $hash = app(SnapshotEvidence::class)->hash($c->payload);
        $events = AuditEvent::where('entity_id', $c->id)->whereIn('action', ['recon.created', 'recon.matched', 'recon.submitted', 'recon.reviewed', 'recon.returned', 'recon.rejected', 'recon.withdrawn', 'recon.approved'])->orderByDesc('sequence')->first();
        if (! hash_equals($c->content_hash, $hash) || ! $events || ($events->after_data['checksum'] ?? null) !== $hash || ($events->after_data['version'] ?? null) !== $c->version || ($events->after_data['status'] ?? null) !== $c->status || ! app(AuditTrailService::class)->authenticate($events->id)) {
            throw new DomainException('RECON_CASE_INTEGRITY');
        }
    }

    private function revalidate(ReconciliationCase $c): array
    {
        $p = $c->payload;
        if ($c->module === 'bank' && ($p['kind'] ?? null) === 'reversal') {
            $original = ReconciliationSnapshot::findOrFail($p['original_snapshot_id']);

            return app(BankAllocationReversal::class)->prepare($original, $p['reason'])
                + ['request_hash' => $p['request_hash'], 'namespace' => $p['namespace']];
        }
        if($c->module==='ar'&&($p['kind']??null)==='ar_matched_review')return app(ArMatchedReviewEvidence::class)->revalidate($c);
        if($c->module==='ar'&&($p['kind']??null)==='ar_allocation'){
            $fresh=app(ArProposals::class)->revalidate($c);$fresh['request_hash']=$p['request_hash'];$fresh['namespace']=$p['namespace'];return $fresh;
        }
        if($c->module==='ap'&&($p['kind']??null)==='ap_allocation'){
            $fresh=app(ApProposals::class)->revalidate($c);$fresh['request_hash']=$p['request_hash'];$fresh['namespace']=$p['namespace'];return $fresh;
        }
        if ($c->module === 'bank' && isset($p['manual_allocations'])) {
            return app(BankReconciliation::class)->prepare($c->bank_account_id, $c->sap_snapshot_id, $c->cutoff,
                array_intersect_key($p, array_flip(['manual_allocations', 'manual_evidence'])),
            ) + ['request_hash' => $p['request_hash'], 'namespace' => $p['namespace']];
        }
        $fresh = $c->module === 'ap_hold' ? app(HoldingReconciliation::class)->prepare($p['ap_snapshot_id'], $p['bank_transaction_id'], $p['invoice_key'], $p['application_key'], $p['amount']) : ($c->module !== 'bank' ? $this->documentEngine($c->module)->prepare($c->sap_snapshot_id, $c->cutoff, $c->currency_code, $p['control_account'], $p['card_code']) : ($p['kind'] === 'transfer' ? app(BankReconciliation::class)->transfer($p['legs'][0]['id'], $p['legs'][1]['id'], $c->cutoff) : app(BankReconciliation::class)->prepare($c->bank_account_id, $c->sap_snapshot_id, $c->cutoff, (isset($p['document_allocations']) ? ['document_allocations' => $p['document_allocations'], 'allocation_bank_transaction_id' => $p['allocation_bank_transaction_id']] : ['allocations' => array_map(fn ($a) => array_intersect_key($a, array_flip(['bank_transaction_id', 'gl_key', 'amount'])), $p['allocations'])]))));
        $fresh['request_hash'] = $p['request_hash'];
        $fresh['namespace'] = $p['namespace'];

        return $fresh;
    }

    private function locks(User $actor, string $permission, array $companies): void
    {
        sort($companies);
        foreach ($companies as $company) {
            app(AccessControl::class)->lockForMutation($actor, $permission, $company);
        }
    }

    private function resourceLocks(ReconciliationCase $c): void
    {
        if ($c->module === 'ap_hold') {
            $p = $c->payload;
            SapDataSource::whereIn('id', [$p['subsidiary_source_id'], $p['holding_source_id']])->orderBy('id')->lockForUpdate()->get();
            BankAccount::whereKey($p['bank']['account_id'])->lockForUpdate()->firstOrFail();

            return;
        }
        if ($c->module !== 'bank') {
            SapDataSource::whereKey($c->sap_data_source_id)->lockForUpdate()->firstOrFail();

            return;
        }
        $ids = $c->payload['kind'] === 'transfer' ? array_column($c->payload['legs'], 'account_id') : [$c->bank_account_id];
        sort($ids);
        $sources = BankAccount::whereIn('id', $ids)->pluck('sap_data_source_id')->filter()->unique()->sort()->values()->all();
        SapDataSource::whereIn('id', $sources)->orderBy('id')->lockForUpdate()->get();
        BankAccount::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
    }

    private function permission(string $module, string $action): string
    {
        if (in_array($module, ['ar', 'ap', 'ap_hold'], true)) {
            return ($module === 'ap_hold' ? 'ap' : $module).'.'.($action === 'create' ? 'reconcile' : $action);
        }
        if ($module !== 'bank') {
            throw new DomainException('RECON_MODULE_NOT_IMPLEMENTED');
        }

        return 'bank.match.'.$action;
    }

    private function event(ReconciliationCase $c, User $actor, string $action): void
    {
        app(AuditTrailService::class)->append('reconciliation', 'recon.'.$action, 'reconciliation_case', $c->id, $actor->id, $c->company_id, after: ['checksum' => $c->content_hash, 'version' => $c->version, 'status' => $c->status, 'environment' => $c->environment, 'company_db' => $c->company_db]);
    }

    private function holdingReadAccess(User $actor, int $company): void
    {
        foreach (['bank.match.view', 'bank.statement.view'] as $permission) {
            app(AccessControl::class)->authorize($actor, $permission, $company);
        }
    }
}
