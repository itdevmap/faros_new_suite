<?php

namespace App\Services\Reconciliation;

use App\Services\Sap\SapLocalCurrency;
use App\Models\BankAccount;
use App\Models\SapSnapshotRow;
use App\Models\User;
use App\Services\AccessControl;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/** Immutable display evidence only. Draft/approval capacity never comes from this cache. */
class BankWorkspaceProjection
{
    private const MAX_AGE = 900;
    private const LAST_VERIFIED_RETENTION = 86400;

    private const MAX_WARM_LINE_BYTES = 512 * 1024;

    public function read(User $actor, int $accountId, string $snapshotId, string $cutoff, bool $dailyOnly = false, bool $deferBuild = false, bool $partnerOnly = false, bool $documentsOnly = false, bool $linesOnly = false, ?string $expectedScope = null): array
    {
        $deferBuild = $deferBuild && ! \App\Support\InlineDisplayRead::active();
        $account = BankAccount::whereKey($accountId)->where('is_active', true)->firstOrFail();
        app(AccessControl::class)->authorize($actor, 'bank.match.view', $account->company_id);
        $reader = app(SnapshotEvidence::class);
        $context = $reader->publishedContext($snapshotId, ['JournalEntries', 'ChartOfAccounts'], $cutoff);
        app(BankReconciliation::class)->account($accountId, $context);
        $scope = $this->projectionScope($account, $context, $cutoff);
        if ($expectedScope !== null && !hash_equals($scope, $expectedScope)) { throw new \DomainException('BANK_DISPLAY_SUPERSEDED'); }
        $cache = Cache::store('file');
        $key = 'faros:bank:workspace:'.$scope;
        $suffix = $linesOnly ? ':lines' : ($documentsOnly ? ':documents' : ($partnerOnly ? ':partners' : ($dailyOnly ? ':daily' : '')));
        $payload = $this->cached($key.$suffix, $scope);
        $snapshotEnd = $context['snapshot']->period_end;
        if (! $payload && $suffix === ':lines' && $expectedScope === null && $cutoff < $snapshotEnd) {
            // A verified wider publication already covers this cut-off. Slice its GL rows before comparing.
            $fullScope = $this->projectionScope($account, $context, $snapshotEnd);
            if ($payload = $this->cached('faros:bank:workspace:'.$fullScope.':lines', $fullScope)) {
                $payload['lines'] = array_filter($payload['lines'], fn ($line) => $line['date'] <= $cutoff);
            }
        }
        if (! $payload && $suffix === ':daily' && ($linePayload = $this->cached($key.':lines', $scope))) {
            $payload = $this->daily($linePayload);
            $cache->put($key.$suffix, Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)), self::LAST_VERIFIED_RETENTION);
        }
        if (! $payload && \App\Support\InlineDisplayRead::cacheOnly()) {
            throw new DomainException('BANK_PROJECTION_PENDING');
        }
        $refreshing = false;
        if (! $payload) {
            if ($deferBuild) {
                if ($suffix !== '' && ($full = $this->cached($key, $scope))) {
                    $payload = $linesOnly ? $this->linePayload($full) : ($documentsOnly ? $this->documentPayload($full) : ($partnerOnly ? $this->partnerPayload($full) : $this->daily($full)));
                    $cache->put($key.$suffix, Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)), $this->retention($suffix));
                } else {
                    if (config('queue.default') === 'sync') { throw new \DomainException('BANK_PROJECTION_WORKER_REQUIRED'); }
                    $dispatch = function () use ($actor, $accountId, $snapshotId, $cutoff, $scope, $suffix) {
                        \App\Jobs\WarmBankWorkspaceProjection::dispatch($actor->id, $accountId, $snapshotId, $cutoff, $scope, $suffix === '' ? 'full' : ltrim($suffix, ':'))
                            ->onQueue($suffix === ':daily' ? config('v2.dashboard_queue', 'reconciliation_dashboard') : config('v2.display_queue', 'reconciliation_display'))->afterCommit();
                        app($suffix === ':daily' ? DashboardRuntime::class : DisplayRuntime::class)->ensure();
                        return true;
                    };
                    if ($suffix === ':daily') {
                        app(BankDisplayReadScope::class)->remember('bank-daily-dispatch:'.$snapshotId.':'.$cutoff, $dispatch);
                    } else {
                        $dispatch();
                    }
                    // Last verified display only, never accepted by the synchronous
                    // worker/financial readers. Current ACL/publication/entire row
                    // digest/code scope above must still match before this lookup.
                    $payload = $this->cached($key.$suffix, $scope, lastVerified: true);
                    if (! $payload) { throw new \DomainException('BANK_PROJECTION_PENDING'); }
                    $refreshing = true;
                }
            }
        }
        if (! $payload) {
            $payload = $cache->lock($key.':build'.$suffix, 600)->block(30, function () use ($key, $scope, $context, $snapshotId, $cutoff, $account, $cache, $partnerOnly, $documentsOnly, $linesOnly, $suffix) {
                if ($old = $this->cached($key.$suffix, $scope)) { return $old; }
                if ($suffix !== '' && ($full = $this->cached($key, $scope))) {
                    $companion = $linesOnly ? $this->linePayload($full) : ($documentsOnly ? $this->documentPayload($full) : ($partnerOnly ? $this->partnerPayload($full) : $this->daily($full)));
                    $cache->put($key.$suffix, Crypt::encryptString(json_encode($companion, JSON_THROW_ON_ERROR)), $this->retention($suffix));
                    return $companion;
                }
                $evidence = $suffix === ':daily'
                    ? app(SnapshotEvidence::class)->readBank($snapshotId, $account->id, $cutoff)
                    : app(BankIssueSnapshot::class)->read($account, $context['snapshot'], $cutoff);
                $engine = app(BankReconciliation::class);
                $engine->account($account->id, $evidence);
                $lines = $engine->lines($evidence, $account, $cutoff);
                // A movement card needs signed daily totals, not the candidate catalog.
                // Keep the same complete source authentication and scoped journal lines.
                if (in_array($suffix, [':lines', ':daily'], true)) {
                    $linePayload = $this->linePayload(['scope' => $scope, 'verified_at' => time(), 'lines' => $lines]);
                    $daily = $this->daily($linePayload);
                    $cache->put($key.':daily', Crypt::encryptString(json_encode($daily, JSON_THROW_ON_ERROR)), self::LAST_VERIFIED_RETENTION);
                    if ($suffix === ':daily') { return $daily; }
                    $lineJson = json_encode($linePayload, JSON_THROW_ON_ERROR);
                    if (strlen($lineJson) <= 8 * 1024 * 1024) {
                        $cache->put($key.':lines', Crypt::encryptString($lineJson), self::LAST_VERIFIED_RETENTION);
                    }
                    return $linePayload;
                }
                $payload = ['scope' => $scope, 'verified_at' => time(), 'projection_kind' => 'full',
                    'lines' => $lines,
                    'partners' => app(BankBusinessPartnerEvidence::class)->forLines($evidence, $account, $lines, $cutoff),
                    'documents' => app(BankAllocationDocuments::class)->index($evidence, $account, $lines, $cutoff),
                    'payments' => array_merge($evidence['objects']['IncomingPayments'] ?? [], $evidence['objects']['VendorPayments'] ?? [])];
                $json = json_encode($payload, JSON_THROW_ON_ERROR);
                if (strlen($json) <= 8 * 1024 * 1024) {
                    $cache->put($key, Crypt::encryptString($json), self::MAX_AGE);
                }
                $linePayload = $this->linePayload($payload);
                $lineJson = json_encode($linePayload, JSON_THROW_ON_ERROR);
                if (strlen($lineJson) <= 8 * 1024 * 1024) { $cache->put($key.':lines', Crypt::encryptString($lineJson), self::LAST_VERIFIED_RETENTION); }
                $daily = $this->daily($payload);
                $dailyJson = json_encode($daily, JSON_THROW_ON_ERROR);
                if (strlen($dailyJson) <= 8 * 1024 * 1024) { $cache->put($key.':daily', Crypt::encryptString($dailyJson), self::LAST_VERIFIED_RETENTION); }
                $partners = $this->partnerPayload($payload);
                $partnerJson = json_encode($partners, JSON_THROW_ON_ERROR);
                if (strlen($partnerJson) <= 8 * 1024 * 1024) { $cache->put($key.':partners', Crypt::encryptString($partnerJson), self::MAX_AGE); }
                $documents = $this->documentPayload($payload);
                $documentJson = $this->encodeDocuments($documents);
                if (strlen($documentJson) > 8 * 1024 * 1024) { throw new \DomainException('RECON_SNAPSHOT_MEMORY_BUDGET'); }
                $cache->put($key.':documents', Crypt::encryptString($documentJson), self::MAX_AGE);
                return $documentsOnly ? $documents : ($partnerOnly ? $partners : $payload);
            });
        }

        if (isset($payload['unavailable'])) {
            throw new DomainException($payload['unavailable']);
        }
        return ['evidence' => $context, 'lines' => $payload['lines'], 'payments' => $payload['payments'], 'documents' => $payload['documents'], 'partners' => $payload['partners'] ?? [], 'prepared_at'=>gmdate('c',$payload['verified_at']), 'refreshing' => $refreshing];
    }

    /** Verify one SAP publication, then prepare each account's own currency and daily movement. */
    public function warmDaily(User $actor, int $accountId, string $snapshotId, string $cutoff, ?string $expectedScope): array
    {
        return app(BankDisplayReadScope::class)->run(function () use ($actor, $accountId, $snapshotId, $cutoff, $expectedScope) {
            $account = BankAccount::whereKey($accountId)->where('is_active', true)->firstOrFail();
            app(AccessControl::class)->authorize($actor, 'bank.match.view', $account->company_id);
            $reader = app(SnapshotEvidence::class);
            $context = $reader->publishedContext($snapshotId, ['JournalEntries', 'ChartOfAccounts'], $cutoff);
            $engine = app(BankReconciliation::class);
            $account = $engine->account($accountId, $context);
            if ($expectedScope !== null && ! hash_equals($this->projectionScope($account, $context, $cutoff), $expectedScope)) {
                throw new DomainException('BANK_DISPLAY_SUPERSEDED');
            }
            $accounts = BankAccount::where('company_id', $account->company_id)->where('sap_data_source_id', $account->sap_data_source_id)
                ->where('environment', $account->environment)->where('is_active', true)->whereNotNull('gl_account')->orderBy('id')->get();
            $cache = Cache::store('file');
            $targets = [];
            $prepared = 0;
            $lineCount = 0;
            foreach ($accounts as $mapped) {
                $scope = $this->projectionScope($mapped, $context, $cutoff);
                $key = 'faros:bank:workspace:'.$scope;
                if ($this->cached($key.':daily', $scope)) {
                    continue;
                }
                $lines = $this->cached($key.':lines', $scope);
                if ($lines !== null && ! isset($lines['unavailable'])) {
                    $daily = $this->daily($lines);
                    $cache->put($key.':daily', Crypt::encryptString(json_encode($daily, JSON_THROW_ON_ERROR)), self::LAST_VERIFIED_RETENTION);
                    $prepared++;
                    $lineCount += count($lines['lines']);

                    continue;
                }
                $targets[] = [$mapped, $scope, $key];
            }
            if ($targets) {
                $glAccounts = array_values(array_unique(array_map(fn ($target) => $target[0]->gl_account, $targets)));
                $balances = null;
                try {
                    $balances = $reader->readBankBalances($snapshotId, $cutoff, $glAccounts);
                } catch (DomainException $error) {
                    if ($error->getMessage() !== 'RECON_SNAPSHOT_MEMORY_BUDGET') { throw $error; }
                }
                foreach ($targets as [$mapped, $scope, $key]) {
                    $rows = [];
                    $unavailable = null;
                    try {
                        $evidence = $balances ?? $reader->readBank($snapshotId, $mapped->id, $cutoff);
                        if ($balances !== null) {
                            $evidence['objects']['JournalEntries'] = $balances['balance_journals'][$mapped->gl_account] ?? [];
                        }
                        $rows = $engine->lines($evidence, $mapped, $cutoff);
                        $prepared++;
                        $lineCount += count($rows);
                    } catch (DomainException $error) {
                        if (! in_array($error->getMessage(), ['BANK_GL_CURRENCY_UNPROVEN', 'BANK_JOURNAL_AMBIGUOUS', 'BANK_JOURNAL_DUPLICATE', 'BANK_JOURNAL_INCOMPLETE', 'BANK_JOURNAL_LINE_LIMIT', 'RECON_SNAPSHOT_MEMORY_BUDGET'], true)) { throw $error; }
                        $unavailable = $error->getMessage();
                    }
                    $verified = ['scope' => $scope, 'verified_at' => time(), 'lines' => $rows];
                    $payload = $this->daily($verified);
                    if ($unavailable !== null) { $payload['unavailable'] = $unavailable; }
                    $cache->put($key.':daily', Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)), $unavailable === null ? self::LAST_VERIFIED_RETENTION : 300);
                    if ($unavailable === null) {
                        // Bank-to-GL can use these authenticated journal rows without a second source scan.
                        $lineJson = json_encode($this->linePayload($verified), JSON_THROW_ON_ERROR);
                        if (strlen($lineJson) <= self::MAX_WARM_LINE_BYTES) {
                            $cache->put($key.':lines', Crypt::encryptString($lineJson), self::LAST_VERIFIED_RETENTION);
                        }
                    }
                }
            }

            return ['evidence' => $context, 'counts' => ['bank_lines' => $lineCount, 'accounts_prepared' => $prepared]];
        });
    }

    private function projectionScope(BankAccount $account, array $context, string $cutoff): string
    {
        $snapshot = $context['snapshot'];
        $publication = app(BankDisplayReadScope::class)->remember('bank-projection-publication:'.$snapshot->id.':'.$cutoff, fn () => [
            'schema' => 'bank-workspace-projection-v3-docnums',
            'runtime' => [app()->environment(), config('database.connections.mysql.host'), config('database.connections.mysql.port'), config('database.connections.mysql.database')],
            'snapshot' => $snapshot->getAttributes(), 'run' => $context['run']->getAttributes(),
            'source_version' => $context['source']->version, 'cutoff' => $cutoff,
            'rows' => app(BankDisplayReadScope::class)->fingerprint($snapshot->id),
            'storage_generation' => app(BankIssueSnapshot::class)->storageGeneration($snapshot->sap_data_source_id),
            'local_currency' => app(SapLocalCurrency::class)->resolve($context['source']),
            'code' => array_map(fn ($class) => hash_file('sha256', (new \ReflectionClass($class))->getFileName()), [self::class, BankDisplayReadScope::class, SnapshotEvidence::class, FinancialEvidenceProjection::class, BankFinancialProjection::class, BankReconciliation::class, BankAllocationDocuments::class, BankBusinessPartnerEvidence::class]),
        ]);

        return app(MatchingEvidence::class)->hash($publication + ['account' => $account->only(['id', 'company_id', 'sap_data_source_id', 'environment', 'currency_code', 'gl_account', 'version'])]);
    }

    private function linePayload(array $full): array
    {
        return ['scope' => $full['scope'], 'verified_at' => $full['verified_at'], 'projection_kind' => 'lines',
            'lines' => $full['lines'], 'documents' => [], 'payments' => [], 'partners' => []];
    }

    private function documentPayload(array $full): array
    {
        return ['scope' => $full['scope'], 'verified_at' => $full['verified_at'], 'projection_kind' => 'documents',
            'lines' => $full['lines'], 'documents' => $full['documents'], 'payments' => [], 'partners' => []];
    }

    /** Lossless shared-column encoding removes repeated JSON keys, never documents or values. */
    private function encodeDocuments(array $payload): string
    {
        $fields = $payload['documents'] ? array_keys($payload['documents'][0]) : [];
        if ($fields && count($fields) <= 64 && count(array_filter($fields, 'is_string')) === count($fields)) {
            $packed = [];
            foreach ($payload['documents'] as $row) {
                // A future heterogeneous schema falls back to the complete original representation.
                if (array_keys($row) !== $fields) { return json_encode($payload, JSON_THROW_ON_ERROR); }
                $packed[] = array_values($row);
            }
            $payload['document_fields'] = $fields;
            $payload['documents'] = $packed;
        }

        return json_encode($payload, JSON_THROW_ON_ERROR);
    }

    private function partnerPayload(array $full): array
    {
        return ['scope' => $full['scope'], 'verified_at' => $full['verified_at'], 'projection_kind' => 'partners',
            'lines' => [], 'payments' => [], 'documents' => [], 'partners' => $full['partners'] ?? []];
    }

    /** Exact signed daily movements only; no payment/partner/document metadata in this sibling cache. */
    private function daily(array $full): array
    {
        $lines = [];
        foreach ($full['lines'] as $line) {
            $date = $line['date'];
            $lines[$date] ??= ['date' => $date, 'signed' => '0.0000'];
            $lines[$date]['signed'] = \App\Support\Decimal::add($lines[$date]['signed'], $line['signed']);
        }
        ksort($lines);
        return ['scope' => $full['scope'], 'verified_at' => $full['verified_at'], 'projection_kind' => 'daily', 'lines' => $lines, 'payments' => [], 'documents' => []];
    }

    private function retention(string $suffix): int
    {
        return in_array($suffix, [':daily', ':lines'], true) ? self::LAST_VERIFIED_RETENTION : self::MAX_AGE;
    }

    private function cached(string $key, string $scope, bool $lastVerified = false): ?array
    {
        $value = Cache::store('file')->get($key);
        if (! is_string($value)) { return null; }
        try {
            $payload = json_decode(Crypt::decryptString($value), true, 512, JSON_THROW_ON_ERROR);
            $kind = str_ends_with($key, ':lines') ? 'lines' : (str_ends_with($key, ':documents') ? 'documents' : (str_ends_with($key, ':partners') ? 'partners' : (str_ends_with($key, ':daily') ? 'daily' : 'full')));
            if ($lastVerified && !in_array($kind, ['daily', 'lines'], true)) { return null; }
            $maxAge = $lastVerified || $kind === 'daily' ? self::LAST_VERIFIED_RETENTION : self::MAX_AGE;
            if (! is_array($payload) || ($payload['scope'] ?? null) !== $scope || ($payload['projection_kind'] ?? null) !== $kind || ! is_int($payload['verified_at'] ?? null) || $payload['verified_at'] > time() || time() - $payload['verified_at'] >= $maxAge || ! is_array($payload['lines'] ?? null) || ! is_array($payload['payments'] ?? null) || ($kind === 'partners' && !is_array($payload['partners'] ?? null))) { return null; }
            if (array_key_exists('document_fields', $payload)) {
                $fields = $payload['document_fields'];
                if ($kind !== 'documents' || !is_array($fields) || !array_is_list($fields) || !$fields || count($fields) > 64 || count(array_filter($fields, 'is_string')) !== count($fields) || count(array_unique($fields)) !== count($fields) || !is_array($payload['documents'] ?? null)) { return null; }
                foreach ($payload['documents'] as $index => $row) {
                    if (!is_array($row) || !array_is_list($row) || count($row) !== count($fields)) { return null; }
                    $payload['documents'][$index] = array_combine($fields, $row);
                }
                unset($payload['document_fields']);
            }
            return $payload;
        } catch (DecryptException|\JsonException $e) {
            return null;
        }
    }
}
