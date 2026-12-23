<?php

namespace App\Services\Sap;

use App\Models\AuditEvent;
use App\Models\Bank;
use App\Models\BankAccount;
use App\Models\Company;
use App\Models\CreditCardAccount;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSnapshotRow;
use App\Models\SapSyncRun;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\GlobalSourceContext;
use App\Services\Intake\CreditCardAccounts;
use App\Services\Intake\StatementIntake;
use App\Services\Reconciliation\SnapshotEvidence;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class SapAccountDiscovery
{
    private const COA = 'ChartOfAccounts';

    public function __construct(
        private AccessControl $access,
        private SnapshotEvidence $evidence,
        private SapCoaAccount $classifier,
        private StatementIntake $bankAccounts,
        private CreditCardAccounts $cards,
        private AuditTrailService $audit,
    ) {}

    public function allowed(User $actor): bool
    {
        return $this->access->allows($actor, 'admin.companies') && $this->access->allows($actor, 'sap.connection.manage');
    }

    public function kinds(User $actor, int $companyId): array
    {
        $bank = $this->allowed($actor);
        $card = $this->access->allows($actor, 'credit_card.master.view', $companyId)
            && $this->access->allows($actor, 'credit_card.master.manage', $companyId)
            && ($bank || $this->access->allows($actor, 'sap.view', $companyId));

        return array_keys(array_filter(['bank' => $bank, 'card' => $card]));
    }

    public function authorizeSource(User $actor, SapDataSource $source, ?string $kind = null, bool $lock = false): array
    {
        $context = app(GlobalSourceContext::class)->current();
        if ($source->environment !== config('faros.data_partition') || ! $source->is_active
            || ($context && ($context['environment'] !== $source->environment
                || ($context['company_id'] && $context['company_id'] !== $source->company_id)
                || ($context['source_id'] && $context['source_id'] !== $source->id)))
            || ! Company::whereKey($source->company_id)->where('is_active', true)->exists()) {
            throw new DomainException('DISCOVERY_SOURCE_UNAVAILABLE');
        }
        $kinds = $this->kinds($actor, $source->company_id);
        abort_unless($kind === null ? $kinds !== [] : in_array($kind, $kinds, true), 403);
        if ($lock) {
            if (in_array('bank', $kinds, true)) {
                $this->access->lockForMutation($actor, 'admin.companies');
                $this->access->lockForMutation($actor, 'sap.connection.manage');
            }
            if (in_array('card', $kinds, true)) {
                $this->access->lockForMutation($actor, 'credit_card.master.view', $source->company_id);
                $this->access->lockForMutation($actor, 'credit_card.master.manage', $source->company_id);
                if (! in_array('bank', $kinds, true)) {
                    $this->access->lockForMutation($actor, 'sap.view', $source->company_id);
                }
            }
        }

        return $kinds;
    }

    public function publicationFingerprint(array $coaRowHashes): string
    {
        sort($coaRowHashes, SORT_STRING);
        $banks = Bank::where('is_active', true)->orderBy('id')->get(['id', 'code', 'name']);
        $keywords = array_map(SapCoaAccount::normalize(...), config('sap.discovery_card_keywords', []));
        sort($keywords, SORT_STRING);

        return $this->evidence->hash(['schema' => 1, 'rows' => $coaRowHashes, 'banks' => $banks->toArray(), 'card_keywords' => $keywords]);
    }

    public function progress(SapSyncRun $run, array $kinds): array
    {
        if ($run->status !== 'completed') {
            return ['status' => $run->status, 'reason_code' => $run->error_code];
        }
        $snapshot = SapSnapshot::where('sap_sync_run_id', $run->id)->first();
        if ($snapshot === null) {
            return ['status' => 'failed', 'reason_code' => 'DISCOVERY_SNAPSHOT_UNAVAILABLE'];
        }
        $event = AuditEvent::where('entity_type', 'sap_data_source')->where('entity_id', (string) $run->sap_data_source_id)
            ->where('company_id', $run->company_id)->whereJsonContains('after_data->entity_ids', $snapshot->id)
            ->whereIn('action', ['sap_discovery.completed', 'sap_discovery.failed'])->orderByDesc('sequence')->first();
        if (! $event) {
            return ['status' => 'discovering'];
        }
        if (! $this->audit->authenticate($event->id)) {
            return ['status' => 'failed', 'reason_code' => 'DISCOVERY_EVIDENCE_INVALID'];
        }

        $scope = explode('_and_', $event->after_data['status'] ?? '');

        return ['status' => $event->action === 'sap_discovery.completed' ? 'completed' : 'failed',
            'reason_code' => $event->after_data['reason_code'] ?? null, 'counts' => array_diff($scope, $kinds) ? [] : ($event->after_data['counts'] ?? [])];
    }

    public function displayCodes(Collection $accounts, Collection $sources): array
    {
        $codes = [];
        foreach ($accounts->whereNotNull('sap_data_source_id')->whereNotNull('gl_account')->groupBy('sap_data_source_id') as $sourceId => $group) {
            $source = $sources->firstWhere('id', $sourceId);
            $snapshot = $source ? $this->latest($source) : null;
            if (! $snapshot) {
                continue;
            }
            $rows = SapSnapshotRow::where('sap_snapshot_id', $snapshot->id)->where('object_type', self::COA)
                ->where('sap_data_source_id', $source->id)->where('company_id', $source->company_id)
                ->where('company_db', $source->company_db)->where('environment', $source->environment)
                ->whereIn('source_key', $group->pluck('gl_account'))
                ->get(['source_key', 'payload', 'company_id', 'sap_data_source_id', 'environment', 'company_db', 'object_type'])
                ->keyBy('source_key');
            foreach ($group as $account) {
                if ($account->company_id !== $source->company_id || $account->environment !== $source->environment) {
                    continue;
                }
                try {
                    $row = $rows->get($account->gl_account)?->payload;
                } catch (DecryptException) {
                    continue;
                }
                $format = $row['FormatCode'] ?? null;
                if (($row['Code'] ?? null) === $account->gl_account && is_string($format)
                    && preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $format) && ! preg_match('/\d(?:[.-]*\d){11}/', $format)) {
                    $codes[$account->id] = $format;
                }
            }
        }

        return $codes;
    }

    /** Called during publication while holding the SAP source lock. */
    public function markForDiscovery(User $actor, SapDataSource $source, SapSnapshot $snapshot, ?string $kind = null): bool
    {
        if (($kind === null && ! $this->allowed($actor)) || ! $this->access->allows($actor, 'sap.sync.execute', $source->company_id)) {
            return false;
        }
        $last = $kind === null ? $this->lastDecision($source, bankScope: true) : null;
        if ($kind === null && $this->covers($last, $source, $actor, $snapshot)) {
            return false;
        }
        $this->audit->append('master_data', 'sap_discovery.scheduled', 'sap_data_source', $source->id, $actor->id, $source->company_id,
            after: $this->decision($source, $actor, $snapshot));

        return true;
    }

    public function run(User $actor, SapDataSource $source, bool $preview, ?string $snapshotId = null, int $page = 1, ?string $kind = null): array
    {
        if ($snapshotId !== null && $kind === null) {
            $this->access->authorize($actor, 'admin.companies');
            $this->access->authorize($actor, 'sap.connection.manage');
        }
        $kinds = $this->authorizeSource($actor, $source, $kind);
        $snapshot = $this->latest($source);
        if (! $snapshot || ($snapshotId !== null && $snapshot->id !== $snapshotId
            && ($kind !== null || ! $this->samePublicationInput($source, $snapshotId, $snapshot)))) {
            throw new DomainException('DISCOVERY_SNAPSHOT_UNAVAILABLE');
        }
        $proof = $this->evidence->readCoaForDiscovery($snapshot->id, $snapshot->period_end);
        $rows = $proof['objects'][self::COA];
        if ($preview) {
            app(SapBankGl::class)->assertSourceCurrent($source);

            return $this->evaluate($actor, $source, $snapshot->id, $rows, true, $page, $kinds);
        }

        return DB::transaction(function () use ($actor, $source, $snapshot, $rows, $page, $snapshotId, $kind) {
            if ($snapshotId !== null) {
                $this->access->lockForMutation($actor, 'sap.sync.execute', $source->company_id);
            }
            $kinds = $this->authorizeSource($actor, $source, $kind ?? ($snapshotId !== null ? 'bank' : null), lock: true);
            Company::whereKey($source->company_id)->lockForUpdate()->firstOrFail();
            $banks = Bank::where('is_active', true)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            app(SapBankGl::class)->assertSourceCurrent($source);
            $current = $this->latest($source, lock: true);
            if (! $current || ($current->id !== $snapshot->id
                && ($snapshotId === null || $kind !== null || ! $this->samePublicationInput($source, $snapshot->id, $current)))) {
                throw new DomainException('DISCOVERY_SNAPSHOT_CHANGED');
            }

            $last = $snapshotId !== null ? $this->lastDecision($source) : null;
            if ($last?->action === 'sap_discovery.completed' && $this->covers($last, $source, $actor, $current)
                && ($kind === null || in_array($current->id, $last->after_data['entity_ids'] ?? [], true))) {
                return ['counts' => $last->after_data['counts'], 'snapshot_id' => $current->id];
            }
            $result = $this->evaluate($actor, $source, $current->id, $rows, false, $page, $kinds, $banks);
            $this->audit->append('master_data', 'sap_discovery.completed', 'sap_data_source', $source->id, $actor->id, $source->company_id,
                after: $this->decision($source, $actor, $current) + ['counts' => $result['counts']]);

            return $result;
        }, 3);
    }

    private function lastDecision(SapDataSource $source, bool $bankScope = false): ?AuditEvent
    {
        return AuditEvent::where('entity_type', 'sap_data_source')->where('entity_id', (string) $source->id)
            ->where('company_id', $source->company_id)->whereIn('action', ['sap_discovery.scheduled', 'sap_discovery.completed', 'sap_discovery.failed'])
            ->when($bankScope, fn ($query) => $query->where(fn ($scope) => $scope
                ->whereIn('after_data->status', ['bank', 'bank_and_card'])->orWhereNull('after_data->status')))
            ->orderByDesc('sequence')->first();
    }

    private function covers(?AuditEvent $event, SapDataSource $source, User $actor, SapSnapshot $snapshot): bool
    {
        $decision = $this->decision($source, $actor, $snapshot);
        $after = $event?->after_data ?? [];

        return $event && $event->action !== 'sap_discovery.failed' && $decision['checksum'] !== null
            && ($after['checksum'] ?? null) === $decision['checksum']
            && ($after['version'] ?? null) === $decision['version']
            && ($after['environment'] ?? null) === $decision['environment']
            && ($after['company_db'] ?? null) === $decision['company_db']
            && (($after['status'] ?? null) === 'bank_and_card' || ($after['status'] ?? null) === $decision['status'])
            && $this->audit->authenticate($event->id);
    }

    private function decision(SapDataSource $source, User $actor, SapSnapshot $snapshot): array
    {
        return [
            'source_id' => $source->id, 'version' => $source->version, 'environment' => $source->environment,
            'company_db' => $source->company_db, 'entity_ids' => [$snapshot->id],
            'checksum' => $snapshot->coverage['coa_discovery_hash'] ?? null,
            'status' => implode('_and_', $this->kinds($actor, $source->company_id)),
        ];
    }

    private function samePublicationInput(SapDataSource $source, string $previousId, SapSnapshot $current): bool
    {
        $previous = SapSnapshot::withoutGlobalScope('workspace_source')->whereKey($previousId)
            ->where('sap_data_source_id', $source->id)->where('company_id', $source->company_id)
            ->where('environment', $source->environment)->where('company_db', $source->company_db)->first();
        $hash = $previous?->coverage['coa_discovery_hash'] ?? null;
        if (! $hash || $hash !== ($current->coverage['coa_discovery_hash'] ?? null)
            || ! SapSyncRun::withoutGlobalScope('workspace_source')->whereKey($previous->sap_sync_run_id)
                ->where('source_version', $source->version)->exists()) {
            return false;
        }
        foreach ([$previous, $current] as $snapshot) {
            $proof = AuditEvent::where('action', 'sync.coverage')->where('entity_id', $snapshot->id)->first();
            if (! $proof || ($proof->after_data['checksum'] ?? null) !== $this->evidence->hash($snapshot->coverage)
                || ! $this->audit->authenticate($proof->id)) {
                return false;
            }
        }

        return true;
    }

    private function latest(SapDataSource $source, bool $lock = false): ?SapSnapshot
    {
        if (SapSyncRun::withoutGlobalScope('workspace_source')->where('sap_data_source_id', $source->id)
            ->whereJsonContains('object_types', self::COA)->whereIn('status', ['queued', 'running'])
            ->when($lock, fn ($q) => $q->lockForUpdate())->first(['id'])) {
            return null;
        }
        $runs = SapSyncRun::withoutGlobalScope('workspace_source')->select('id')->where('sap_data_source_id', $source->id)
            ->where('company_id', $source->company_id)->where('company_db', $source->company_db)
            ->where('environment', $source->environment)->where('source_version', $source->version)->where('status', 'completed')
            ->whereJsonContains('object_types', self::COA);
        $snapshot = SapSnapshot::withoutGlobalScope('workspace_source')->withPublicationSequence()->whereIn('sap_sync_run_id', $runs)
            ->where('sap_data_source_id', $source->id)->where('company_id', $source->company_id)->where('company_db', $source->company_db)
            ->where('environment', $source->environment)->orderByDesc('publication_sequence')->orderByDesc('captured_at')
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();
        if (! $snapshot) {
            return null;
        }

        $run = SapSyncRun::withoutGlobalScope('workspace_source')->whereKey($snapshot->sap_sync_run_id)
            ->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();

        return $run->completed_objects === count($run->object_types) ? $snapshot : null;
    }

    private function evaluate(User $actor, SapDataSource $source, string $snapshotId, #[\SensitiveParameter] array $rows, bool $preview, int $page, array $kinds, ?Collection $banks = null): array
    {
        $banks ??= Bank::where('is_active', true)->orderBy('id')->get()->keyBy('id');
        $terms = $this->classifier->bankTerms($banks);
        $scope = ['company_id' => $source->company_id, 'environment' => $source->environment];
        $namespace = $scope + ['sap_data_source_id' => $source->id];

        $bankRows = BankAccount::withoutGlobalScope('workspace_source')->where($scope)->orderBy('id')
            ->when(! $preview, fn ($q) => $q->lockForUpdate())->get();
        $cardRows = CreditCardAccount::withoutGlobalScope('workspace_source')->where($scope)->orderBy('id')
            ->when(! $preview, fn ($q) => $q->lockForUpdate())->get();
        $bankHashes = $bankRows->keyBy('account_hash');
        $bankSuffixes = $bankRows->whereNotNull('bank_id')->groupBy(fn ($account) => $account->bank_id.':'.$account->last_four);
        $cardIdentities = $cardRows->groupBy(fn ($account) => $account->bank_id.':'.$account->currency_code.':'.$account->last_four);
        $mapped = $bankRows->concat($cardRows)->where('sap_data_source_id', $source->id)->whereNotNull('gl_account')
            ->groupBy(fn ($account) => strtolower($account->gl_account));

        $candidates = $identities = $codes = [];
        foreach ($rows as $row) {
            $candidate = $this->classifier->classify($row, $terms);
            $candidate['identity_key'] = null;
            if ($candidate['code'] !== null) {
                $key = strtolower($candidate['code']);
                $codes[$key] = ($codes[$key] ?? 0) + 1;
            }
            if ($candidate['reason'] === null && in_array($candidate['kind'], $kinds, true)) {
                $bank = $banks[$candidate['bank_id']];
                $candidate['identity_key'] = $candidate['kind'] === 'bank'
                    ? StatementIntake::accountHash($scope + ['bank_code' => $bank->code, 'account_number' => $candidate['identity']])
                    : $bank->id.':'.$candidate['currency'].':'.$candidate['identity'];
                $key = $candidate['identity_key'];
                $identities[$key] = ($identities[$key] ?? 0) + 1;
            }
            $candidates[] = $candidate;
        }

        $counts = array_fill_keys(['created', 'mapped', 'existing', 'review', 'skipped', 'failed', 'bank_created', 'card_created'], 0);
        $counts['checked'] = count($rows);
        $review = [];
        foreach ($candidates as $candidate) {
            $kind = $candidate['kind'];
            $bank = $banks->get($candidate['bank_id']);
            $reason = $candidate['reason'];
            if (! in_array($kind, $kinds, true) || in_array($reason, ['excluded', 'unrelated'], true)) {
                $counts['skipped']++;

                continue;
            }

            $code = $candidate['code'];
            $identity = $candidate['identity'];
            $identityKey = $candidate['identity_key'];
            $currency = $candidate['currency'];
            if ($reason === null && ($identities[$identityKey] > 1 || $codes[strtolower($code)] > 1)) {
                $reason = 'conflicting_coa';
            }
            if ($reason === null && $kind === 'card' && preg_match('/\d(?:[-.]*\d){11}/', $code)) {
                $reason = 'invalid_coa';
            }
            if ($reason === null) {
                $matches = $kind === 'bank'
                    ? $this->bankMatches($bankHashes->get($identityKey), $bankSuffixes->get($bank->id.':'.substr($identity, -4)), $identity)
                    : ($cardIdentities->get($identityKey)?->all() ?? []);
                $account = reset($matches) ?: null;
                $owners = $mapped->get(strtolower($code));
                $attributes = $namespace + ['bank_id' => $bank->id, 'gl_account' => $code, 'currency_code' => $currency];
                $reason = $this->conflict($matches, $owners, $account, $source, $bank, $code, $currency);

                if ($reason === null) {
                    if (! $account) {
                        if (! $preview) {
                            if ($kind === 'bank') {
                                $this->bankAccounts->registerVerifiedAccount($actor, $attributes + [
                                    'bank_code' => $bank->code, 'account_number' => $identity,
                                ], $source, $snapshotId);
                            } else {
                                $this->cards->save($actor, new CreditCardAccount, $attributes + [
                                    'name' => mb_substr('Kartu Kredit '.preg_replace('/\d(?:[ .-]*\d){4,}/u', '••••', $bank->name), 0, 80),
                                    'last_four' => $identity, 'is_active' => true,
                                ], $snapshotId, $source->version);
                            }
                        }
                        $counts['created']++;
                        $counts[$kind.'_created']++;

                        continue;
                    }
                    if ($account->gl_account === $code) {
                        $counts['existing']++;

                        continue;
                    }

                    if ($kind === 'bank') {
                        if (! $preview) {
                            $account->update(['sap_data_source_id' => $source->id, 'gl_account' => $code]);
                            $this->audit->append('master_data', 'sap_discovery.bank_mapped', 'bank_account', $account->id, $actor->id, $source->company_id, after: [
                                'source_id' => $source->id, 'version' => $source->version, 'entity_ids' => [$snapshotId], 'changed_fields' => ['sap_data_source_id', 'gl_account'],
                            ]);
                        }
                        $counts['mapped']++;

                        continue;
                    }
                    $reason = 'ambiguous_card';
                }
            }

            $counts['review']++;
            if ($counts['review'] > ($page - 1) * 25 && count($review) < 25) {
                $review[] = [
                    'kind' => $kind, 'bank_id' => $bank?->id, 'bank_code' => $bank?->code,
                    'matched_keyword' => $candidate['matched_keyword'] === null ? null : preg_replace('/\d(?:[ .-]*\d){4,}/u', '••••', $candidate['matched_keyword']),
                    'coa_code' => $code && ! preg_match('/\d(?:[-.]*\d){7}/', $code) ? $code : null,
                    'last_four' => $identity === null ? null : substr($identity, -4),
                    'currency' => $currency === '##' ? null : $currency, 'reason' => $reason,
                    'detection_status' => 'needs_review',
                ];
            }
        }

        return ['counts' => $counts, 'review' => $review, 'preview' => $preview, 'page' => $page, 'kinds' => $kinds,
            'source_id' => $source->id, 'source_version' => $source->version, 'company_id' => $source->company_id, 'snapshot_id' => $snapshotId];
    }

    private function bankMatches(?BankAccount $exact, ?Collection $bySuffix, #[\SensitiveParameter] string $number): array
    {
        $matches = $exact ? [$exact->id => $exact] : [];
        foreach ($bySuffix ?? [] as $account) {
            if (hash_equals($number, $account->account_number)) {
                $matches[$account->id] = $account;
            }
        }

        return $matches;
    }

    private function conflict(array $matches, ?Collection $owners, BankAccount|CreditCardAccount|null $account, SapDataSource $source, Bank $bank, string $code, string $currency): ?string
    {
        if (count($matches) > 1 || ($owners && ($owners->count() !== 1 || ! $account || ! $owners->first()->is($account)))) {
            return 'conflicting_gl';
        }
        if (! $account) {
            return null;
        }
        if (! $account->is_active) {
            return 'inactive_master';
        }
        if (($account->bank_id && $account->bank_id !== $bank->id) || $account->currency_code !== $currency
            || ($account->sap_data_source_id !== null && $account->sap_data_source_id !== $source->id)
            || ($account->gl_account !== null && ($account->gl_account !== $code || $account->sap_data_source_id !== $source->id))) {
            return 'conflicting_identity';
        }

        return null;
    }
}
