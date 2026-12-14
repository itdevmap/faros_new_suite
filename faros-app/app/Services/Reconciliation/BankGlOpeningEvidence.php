<?php

namespace App\Services\Reconciliation;

use App\Services\Sap\SapLocalCurrency;
use App\Jobs\PrepareBankGlOpening;
use App\Models\{AuditEvent, BankAccount, User};
use App\Services\{AccessControl, AuditTrailService, Sap\SapBankOpeningCollector, Sap\SapClient};
use App\Support\Decimal as D;
use DomainException;
use Illuminate\Support\Facades\{Cache, Crypt, DB, Storage};
use Illuminate\Support\Str;

/** Signed sidecar for existing immutable snapshots. Never rewrites their coverage or business state. */
class BankGlOpeningEvidence
{
    private array $proofs = [];

    public function closing(array $e, BankAccount $a, array $lines, string $cutoff): ?string
    {
        if ($a->company_id!==$e['snapshot']->company_id || $a->sap_data_source_id!==$e['snapshot']->sap_data_source_id || $a->environment!==$e['snapshot']->environment) { throw new DomainException('BANK_ACCOUNT_MAPPING_REQUIRED'); }
        $start = app(SapActivityWindow::class)->start($e);
        if ($cutoff < $start || $cutoff > $e['snapshot']->period_end) { throw new DomainException('BANK_COMPARISON_WINDOW'); }
        $full = ($e['coverage']['journal_collection_checked'] ?? false) === true
            && (($e['coverage']['first_journal_date'] ?? null) === null || $e['snapshot']->period_start <= $e['coverage']['first_journal_date']);
        $opening = $full ? '0.0000' : $this->opening($e, $a, $cutoff);
        return $opening === null ? null : D::add($opening, D::sum(array_column(array_filter($lines, fn ($l) => $l['date'] >= $start && $l['date'] <= $cutoff), 'signed')));
    }

    private function key(string $id): string
    {
        return 'faros:bank-gl-opening:'.hash('sha256', json_encode([app()->environment(), config('database.connections.mysql.host'), config('database.connections.mysql.port'), config('database.connections.mysql.database'), $id]));
    }

    public function state(string $id): array
    {
        $state = Cache::store('file')->get($this->key($id).':state');
        if (is_array($state) && in_array($state['status'] ?? '', ['queued', 'running'], true)
            && time() - ($state['updated_at'] ?? 0) > 900) {
            return array_replace($state, ['status' => 'failed', 'reason' => 'SAP_BANK_GL_WORKER_STOPPED']);
        }
        return $state ?? ['status' => 'idle', 'progress' => 0];
    }

    public function request(User $actor, string $id, ?string $verifiedThrough = null): array
    {
        $context = app(SnapshotEvidence::class)->publishedContext($id, ['JournalEntries', 'ChartOfAccounts'], \App\Models\SapSnapshot::findOrFail($id)->period_end);
        $this->authorize($actor, $context);
        $verifiedThrough ??= $context['snapshot']->period_end;
        $this->assertComparisonDate($context, $verifiedThrough);
        if (config('queue.default') === 'sync') { throw new DomainException('SAP_BANK_GL_WORKER_REQUIRED'); }
        return Cache::store('file')->lock($this->key($id).':request', 20)->block(5, function () use ($actor, $id, $context, $verifiedThrough) {
            $state = Cache::store('file')->get($this->key($id).':state') ?? $this->state($id);
            if (in_array($state['status'], ['queued', 'running'], true)) { return $state; }
            $run = (string) Str::uuid();
            $this->put($id, ['status' => 'queued', 'progress' => 0, 'run_id' => $run, 'actor_id' => $actor->id, 'verified_through' => $verifiedThrough]);
            app(AuditTrailService::class)->append('bank', 'bank.gl_opening_queued', 'sap_snapshot', $id, $actor->id, $context['snapshot']->company_id,
                after: ['source_id' => $context['source']->id, 'entity_ids' => ['run_id' => $run], 'checksum' => $context['snapshot']->content_hash, 'label' => $verifiedThrough]);
            PrepareBankGlOpening::dispatch($actor->id, $id, $run)->onQueue('sap')->afterCommit();
            return $this->state($id);
        });
    }

    private function authorize(User $actor, array $e): void
    {
        app(AccessControl::class)->authorize($actor, 'bank.match.view', $e['snapshot']->company_id);
        app(AccessControl::class)->authorize($actor, 'sap.sync.execute', $e['snapshot']->company_id);
        if ($e['source']->environment !== config('faros.data_partition')) { throw new DomainException('SAP_SOURCE_OUTSIDE_RUNTIME'); }
        app(\App\Services\Sap\SapPolicy::class)->assertEnvironment($e['source']->environment);
    }

    private function assertComparisonDate(array $context, string $date): void
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (! $parsed || $parsed->format('Y-m-d') !== $date || $date < app(SapActivityWindow::class)->start($context) || $date > $context['snapshot']->period_end) {
            throw new DomainException('SAP_BANK_GL_COMPARISON_DATE');
        }
    }

    private function put(string $id, array $state): void
    {
        Cache::store('file')->put($this->key($id).':state', $state + ['updated_at' => time()], 86400);
    }

    public function execute(int $actorId, string $id, string $run): void
    {
        $lock = Cache::store('file')->lock($this->key($id).':execute', 850);
        if (! $lock->get()) { return; }
        try {
            $state = Cache::store('file')->get($this->key($id).':state') ?? $this->state($id);
            if (($state['run_id'] ?? null) !== $run || !in_array($state['status'], ['queued','running'],true)) { return; }
            $actor = User::findOrFail($actorId);
            $snapshot = \App\Models\SapSnapshot::findOrFail($id);
            $context = app(SnapshotEvidence::class)->readIntegrity($id, ['JournalEntries', 'ChartOfAccounts'], $snapshot->period_end);
            $context['opening_actor_id']=$actorId; $context['opening_run_id']=$run;
            $this->authorize($actor, $context);
            $verifiedThrough = $state['verified_through'] ?? $snapshot->period_end;
            $this->assertComparisonDate($context, $verifiedThrough);
            $context['opening_verified_through'] = $verifiedThrough;
            $queued = AuditEvent::where('action', 'bank.gl_opening_queued')->where('entity_id', $id)->orderByDesc('sequence')->first();
            if (! $queued || $queued->actor_id !== $actorId || ($queued->after_data['entity_ids']['run_id'] ?? null) !== $run
                || ($queued->after_data['checksum'] ?? null) !== $snapshot->content_hash
                || ($queued->after_data['label'] ?? $snapshot->period_end) !== $verifiedThrough
                || ! app(AuditTrailService::class)->authenticate($queued->id)) { throw new DomainException('SAP_BANK_GL_REQUEST_INVALID'); }
            $lease=$lock->owner();
            $this->put($id, ['status' => 'running', 'progress' => max(1,$state['progress']??0), 'run_id' => $run, 'actor_id' => $actorId, 'lease_owner'=>$lease, 'verified_through'=>$verifiedThrough]);
            $prefix = 'sap-bank-gl/'.hash('sha256', $this->key($id)).'/'.$run;
            $proof = app(SapClient::class)->session($context['source'], fn ($client) => app(SapBankOpeningCollector::class)->collect($client, $context, $prefix.'/journals.enc', function ($date, $first, $end, $count) use ($id, $run, $actorId, $lease, $verifiedThrough) {
                $percent = max(1, min(95, (int) ((strtotime($date)-strtotime($first)+86400) / max(86400, strtotime($end)-strtotime($first)+86400) * 95)));
                $this->put($id, ['status' => 'running', 'progress' => $percent, 'records' => $count, 'through' => $date, 'run_id' => $run, 'actor_id' => $actorId, 'lease_owner'=>$lease, 'verified_through'=>$verifiedThrough]);
            }));
            DB::transaction(function () use ($actor, $id, $proof, $run, $prefix) {
                app(AccessControl::class)->lockForMutation($actor, 'sap.sync.execute', $proof['company_id']);
                app(AccessControl::class)->lockForMutation($actor, 'bank.match.view', $proof['company_id']);
                $context = app(SnapshotEvidence::class)->publishedContext($id, ['JournalEntries', 'ChartOfAccounts'], $proof['cutoff']);
                $this->authorize($actor, $context);
                if ($context['source']->version !== $proof['source_version']) { throw new DomainException('SAP_SOURCE_CHANGED'); }
                $encrypted = Crypt::encryptString(json_encode($proof, JSON_THROW_ON_ERROR));
                if (! Storage::disk('local')->put($prefix.'/proof.enc', $encrypted)) { throw new DomainException('SAP_BUFFER_UNAVAILABLE'); }
                app(AuditTrailService::class)->append('bank', 'bank.gl_opening_completed', 'sap_snapshot', $id, $actor->id, $proof['company_id'],
                    after: ['source_id' => $proof['source_id'], 'checksum' => hash('sha256', $encrypted), 'entity_ids' => ['run_id' => $run], 'label' => $proof['period_verified_through'], 'counts' => ['journals' => $proof['records'], 'coa' => count($proof['balances'])]]);
            });
            $this->put($id, ['status' => 'completed', 'progress' => 100, 'run_id' => $run, 'records' => $proof['records'], 'verified_through' => $proof['period_verified_through']]);
        } catch (\Throwable $e) {
            if ($e instanceof DomainException && $e->getMessage()==='SAP_BANK_GL_CONTINUE') {
                $state=$this->state($id); unset($state['updated_at']); $state['status']='queued'; $this->put($id,$state); return;
            }
            $this->failed($actorId, $id, $run, $e instanceof DomainException && preg_match('/^[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'SAP_BANK_GL_PREPARATION_FAILED');
        } finally { $lock->release(); }
    }

    public function failed(int $actorId, string $id, string $run, string $reason = 'SAP_BANK_GL_WORKER_FAILED'): void
    {
        $prior=$this->state($id);
        if (($prior['run_id'] ?? null) !== $run) { return; }
        $this->put($id, ['status' => 'failed', 'progress' => 0, 'run_id' => $run, 'reason' => $reason]);
        if (is_string($prior['lease_owner']??null)) { Cache::store('file')->restoreLock($this->key($id).':execute',$prior['lease_owner'])->release(); }
        app(AuditTrailService::class)->append('bank', 'bank.gl_opening_failed', 'sap_snapshot', $id, $actorId,
            after: ['reason_code' => $reason, 'entity_ids' => ['run_id' => $run]]);
    }

    public function opening(array $e, BankAccount $a, ?string $through = null): ?string
    {
        $s = $e['snapshot'];
        if ($a->company_id !== $s->company_id || $a->sap_data_source_id !== $s->sap_data_source_id || $a->environment !== $s->environment) { throw new DomainException('BANK_ACCOUNT_MAPPING_REQUIRED'); }
        if (! array_key_exists($s->id, $this->proofs)) {
            $event = AuditEvent::where('action', 'bank.gl_opening_completed')->where('entity_id', $s->id)->orderByDesc('sequence')->first();
            $p = null;
            if ($event) {
                $run = $event->after_data['entity_ids']['run_id'] ?? '';
                if (! Str::isUuid($run) || $event->company_id !== $s->company_id || ! app(AuditTrailService::class)->authenticate($event->id)) { throw new DomainException('SAP_BANK_GL_PROOF_INVALID'); }
                $prefix = 'sap-bank-gl/'.hash('sha256', $this->key($s->id)).'/'.$run;
                $encrypted = Storage::disk('local')->get($prefix.'/proof.enc');
                if (! is_string($encrypted) || ! hash_equals($event->after_data['checksum'] ?? '', hash('sha256', $encrypted))) { throw new DomainException('SAP_BANK_GL_PROOF_INVALID'); }
                $p = json_decode(Crypt::decryptString($encrypted), true, 512, JSON_THROW_ON_ERROR);
                $archiveName=match($p['basis']??null) {
                    'native_local_coa_less_all_later_journals'=>'anchor-journals.enc',
                    'first_journal_through_cutoff'=>'journals.enc',
                    default=>throw new DomainException('SAP_BANK_GL_PROOF_INVALID'),
                };
                foreach (['company_id' => $s->company_id, 'source_id' => $s->sap_data_source_id, 'source_version' => $e['source']->version,
                    'environment' => $s->environment, 'company_db' => $s->company_db, 'snapshot_id' => $s->id, 'snapshot_hash' => $s->content_hash,
                    'activity_start' => app(SapActivityWindow::class)->start($e), 'local_currency'=>app(SapLocalCurrency::class)->resolve($e['source']), 'cutoff' => $p['period_verified_through'] ?? $s->period_end, 'period_verified' => true, 'archive' => $prefix.'/'.$archiveName] as $key => $value) {
                    if (($p[$key] ?? null) !== $value) { throw new DomainException('SAP_BANK_GL_PROOF_INVALID'); }
                }
                if (($p['snapshot_cutoff'] ?? $s->period_end) !== $s->period_end) { throw new DomainException('SAP_BANK_GL_PROOF_INVALID'); }
                $this->assertComparisonDate($e, $p['cutoff']);
                $file = Storage::disk('local')->path($p['archive']);
                if (! is_file($file) || ! hash_equals($p['archive_sha256'], hash_file('sha256', $file))) { throw new DomainException('SAP_BANK_GL_PROOF_INVALID'); }
            }
            $this->proofs[$s->id] = $p;
        }
        $proof = $this->proofs[$s->id];
        if ($proof !== null && ($through ?? $s->period_end) > ($proof['period_verified_through'] ?? $proof['cutoff'])) { return null; }
        $item = $proof['balances'][$a->currency_code.'|'.$a->gl_account] ?? null;
        return $item === null ? null : D::of($item['opening']);
    }
}
