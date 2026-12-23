<?php

namespace App\Services\Reconciliation;

use App\Models\AuditEvent;
use App\Models\BankAccount;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSnapshotRow;
use App\Models\SapSyncRun;
use App\Services\Sap\SapCoaAccount;
use DomainException;
use Illuminate\Support\Collection;

class SnapshotEvidence
{
    public function documentSnapshots(Collection $sources, array $objects, ?string $cutoff, ?string $selectedId): Collection
    {
        $query = SapSnapshot::whereIn('sap_data_source_id', $sources->pluck('id'));
        if ($selectedId !== null) {
            $snapshot = $query->findOrFail($selectedId);
            $source = $sources->firstWhere('id', $snapshot->sap_data_source_id);
            abort_unless($source && $snapshot->company_id === $source->company_id
                && $snapshot->environment === $source->environment && $snapshot->company_db === $source->company_db, 404);

            return collect([$snapshot]);
        }

        return $query->withRequiredObjects($objects)->inPublicationOrder()
            ->when($cutoff, fn ($query, $date) => $query->where('period_start', '<=', $date)->where('period_end', '>=', $date))
            ->limit(500)->get();
    }

    /** Fresh publication context for a display projection; never a substitute for readFinancial(). */
    public function publishedContext(string $id, array $objects, string $cutoff): array
    {
        $context=app(BankDisplayReadScope::class)->remember('publication:'.hash('sha256',json_encode([$id,$objects,$cutoff])),fn()=>$this->publishedContextRead($id,$objects,$cutoff));
        // Consumers receive independent model values; they cannot mutate the memo.
        foreach(['snapshot','source','run'] as $key)$context[$key]=clone $context[$key];
        return $context;
    }

    private function publishedContextRead(string $id, array $objects, string $cutoff): array
    {
        $s = SapSnapshot::findOrFail($id);
        $source = SapDataSource::findOrFail($s->sap_data_source_id);
        $run = SapSyncRun::findOrFail($s->sap_sync_run_id);
        if (! $source->is_active || $source->company_id !== $s->company_id || $source->environment !== $s->environment || $source->company_db !== $s->company_db || $run->status !== 'completed' || $run->source_version !== $source->version || $run->sap_data_source_id !== $source->id || $run->company_id !== $s->company_id || $run->environment !== $s->environment || $run->company_db !== $s->company_db || $run->period_start !== $s->period_start || $run->period_end !== $s->period_end || $cutoff < $s->period_start || $cutoff > $s->period_end) {
            throw new DomainException('RECON_SOURCE_OR_CUTOFF');
        }
        if (array_diff($objects, $run->object_types)) { throw new DomainException('RECON_OBJECT_COVERAGE_MISSING'); }
        $audit = AuditEvent::where('action', 'sync.completed')->where('entity_id', $s->id)->first();
        if (! $audit || ($audit->after_data['checksum'] ?? null) !== $s->content_hash || ! app(\App\Services\AuditTrailService::class)->authenticate($audit->id)) {
            throw new DomainException('RECON_SNAPSHOT_INTEGRITY');
        }
        $this->assertCurrent($s, $audit, $objects);
        $coverage = $s->coverage ?? [];
        $ca = AuditEvent::where('action', 'sync.coverage')->where('entity_id', $s->id)->first();
        if ($coverage && (! $ca || ($ca->after_data['checksum'] ?? null) !== $this->hash($coverage) || ! app(\App\Services\AuditTrailService::class)->authenticate($ca->id))) { throw new DomainException('RECON_COVERAGE_INTEGRITY'); }

        return ['snapshot' => $s, 'source' => $source, 'run' => $run, 'coverage' => $coverage];
    }

    /** Mutation fences must query fresh state even inside a memoized display request. */
    public function freshContext(string $id, array $objects, string $cutoff): array
    {
        return $this->publishedContextRead($id, $objects, $cutoff);
    }

    public function readFinancial(string $id, array $objects, string $cutoff, bool $current = true): array
    {
        return $this->read($id, $objects, $cutoff, $current, financial: true);
    }

    public function readCoaForDiscovery(string $id, string $cutoff): array
    {
        // The discovery service checks freshness against CoA-bearing runs for the selected source.
        return $this->read($id, ['ChartOfAccounts'], $cutoff, current: false, financial: true, coaDiscovery: true);
    }

    /** Authenticate the entire ordered publication, retaining no business payload arrays. */
    public function readIntegrity(string $id, array $objects, string $cutoff): array
    {
        return $this->read($id, $objects, $cutoff, financial: true, retain: false);
    }

    /** Complete source authentication; preserve every sibling line of module-related journals. */
    public function readDocuments(string $id, string $module, string $cutoff): array
    {
        $scope = new DocumentEvidenceScope($module);
        $service = app($module === 'ar' ? ArReconciliation::class : ApReconciliation::class);
        return $this->read($id, $service->requiredObjects(), $cutoff, financial: true, documentScope: $scope);
    }

    /** Authenticate the ENTIRE source; retain complete journals only for this bank GL.
     * Supporting documents and every line of a retained journal remain available.
     * This is account evidence, never a company-wide ledger projection.
     */
    public function readBank(string $id, int $accountId, string $cutoff, bool $current = true): array
    {
        $account = BankAccount::where('is_active', true)->findOrFail($accountId);
        return $this->read($id, ['JournalEntries', 'ChartOfAccounts'], $cutoff, $current, financial: true, bankAccount: $account);
    }

    /** Authenticate one publication and retain the journals needed by its bank GLs. */
    public function readBankBalances(string $id, string $cutoff, array $glAccounts): array
    {
        return $this->read($id, ['JournalEntries', 'ChartOfAccounts'], $cutoff, financial: true, balanceAccounts: array_fill_keys($glAccounts, true));
    }

    public function read(string $id, array $objects, string $cutoff, bool $current = true, bool $financial = false, ?BankAccount $bankAccount = null, ?DocumentEvidenceScope $documentScope = null, bool $retain = true, bool $coaDiscovery = false, ?array $balanceAccounts = null): array
    {
        $s = SapSnapshot::findOrFail($id);
        $source = SapDataSource::findOrFail($s->sap_data_source_id);
        $run = SapSyncRun::findOrFail($s->sap_sync_run_id);
        if (! $source->is_active || $source->company_id !== $s->company_id || $source->environment !== $s->environment || $source->company_db !== $s->company_db || $run->status !== 'completed' || $run->source_version !== $source->version || $run->sap_data_source_id !== $source->id || $run->company_id !== $s->company_id || $run->environment !== $s->environment || $run->company_db !== $s->company_db || $run->period_start !== $s->period_start || $run->period_end !== $s->period_end || $cutoff < $s->period_start || $cutoff > $s->period_end) {
            throw new DomainException('RECON_SOURCE_OR_CUTOFF');
        }
        if ($bankAccount) {
            if (! $financial) { throw new DomainException('BANK_ACCOUNT_MAPPING_REQUIRED'); }
            $bankAccount = app(BankReconciliation::class)->account($bankAccount->id, ['snapshot' => $s]);
        }
        if ($current && $this->pendingPublication($s)) {
            throw new DomainException('RECON_SNAPSHOT_STALE');
        }
        $all = array_fill_keys($run->object_types, []);
        foreach ($objects as $object) {
            if (! array_key_exists($object, $all)) {
                throw new DomainException('RECON_OBJECT_COVERAGE_MISSING');
            }
        }
        $rowQuery = SapSnapshotRow::where('sap_snapshot_id', $s->id);
        // Read encrypted-size metadata once, rather than rereading large payload
        // pages for SUM, MAX and every object family before the authenticated scan.
        // A small reference is not a small decoded document. Preserve decoder
        // and aggregate memory guards using the original plaintext size plus
        // conservative ciphertext/JSON overhead for compressed versions.
        if (app(\App\Services\EvidencePayloadStore::class)->schemaReady()) {
            $inlineSize=\App\Services\EvidencePayloadCodec::budgetSql('sap_snapshot_rows.payload');
            $size="CASE WHEN sap_snapshot_rows.payload LIKE 'FAROS:EPV1:%' THEN COALESCE(evidence_payload_size.plain_bytes * 2 + 512,2147483647) ELSE ($inlineSize) END";
            $sizes=(clone $rowQuery)->leftJoin('evidence_payload_versions as evidence_payload_size',function($join){
                $join->on('evidence_payload_size.id','=',\Illuminate\Support\Facades\DB::raw('SUBSTRING(sap_snapshot_rows.payload,12,64)'))
                    ->where('sap_snapshot_rows.payload', 'like', \App\Services\EvidencePayloadStore::PREFIX.'%');
            })->selectRaw("sap_snapshot_rows.object_type, SUM($size) AS encrypted_bytes, MAX($size) AS largest, MAX(CASE WHEN sap_snapshot_rows.payload LIKE 'FAROS:EPV1:%' THEN COALESCE(OCTET_LENGTH(evidence_payload_size.payload),2147483647) ELSE OCTET_LENGTH(sap_snapshot_rows.payload) END) AS stored_largest")
                ->groupBy('sap_snapshot_rows.object_type')->toBase()->get()->keyBy('object_type');
        } else {
            // A reference cannot be trusted until the storage migrations are complete.
            $inlineSize = \App\Services\EvidencePayloadCodec::budgetSql('payload');
            $size = "CASE WHEN payload LIKE 'FAROS:EPV1:%' THEN 2147483647 ELSE ($inlineSize) END";
            $sizes = (clone $rowQuery)->selectRaw("object_type, SUM($size) AS encrypted_bytes, MAX($size) AS largest")
                ->groupBy('object_type')->toBase()->get()->keyBy('object_type');
        }
        $encryptedBytes = (int) $sizes->sum('encrypted_bytes');
        // Encrypted input, decrypted arrays and canonical JSON coexist during integrity checks.
        // Refuse before PDO buffers a payload larger than the web process can hold.
        $limit = $this->memoryLimit();
        $available = $limit === null ? PHP_INT_MAX : max(0, $limit - memory_get_usage(false) - 16 * 1024 * 1024);
        $budget = min((int) config('sap.snapshot_read_max_bytes', 32 * 1024 * 1024), intdiv($available, 8));
        if (! $financial && $encryptedBytes > max(0, $budget)) {
            throw new DomainException('RECON_SNAPSHOT_MEMORY_BUDGET');
        }
        $largest = (int) $sizes->max('largest');
        if ($largest * 32 > $available || (clone $rowQuery)->whereNotIn('object_type', $run->object_types)->exists()) {
            throw new DomainException($largest * 32 > $available ? 'RECON_SNAPSHOT_MEMORY_BUDGET' : 'RECON_SNAPSHOT_INTEGRITY');
        }
        if ($documentScope) {
            // Identify all native document control/partner/JE keys before the ordered hash scan.
            // This is independent of the family's position in the signed publication order.
            foreach (array_diff($documentScope->families(), ['JournalEntries', 'ChartOfAccounts', 'InternalReconciliations']) as $family) {
            $identities = (clone $rowQuery)->where('object_type', $family);
            if (!app(\App\Services\Sap\CurrentSapDocuments::class)->ready() && \Illuminate\Support\Facades\Schema::hasIndex('sap_snapshot_rows', 'sap_rows_snapshot_object_id')) { $identities->forceIndex('sap_rows_snapshot_object_id'); }
            $identityRows = app(\App\Services\Sap\CurrentSapDocuments::class)->ready()
                ? app(\App\Services\Sap\CurrentSapDocuments::class)->orderedRows($s, $family, 25) : $identities->lazyById(25);
            foreach ($identityRows as $row) {
                $p = $row->payload;
                if ($row->company_id !== $s->company_id || $row->sap_data_source_id !== $source->id || $row->environment !== $s->environment || $row->company_db !== $s->company_db || !hash_equals($row->version_hash, $this->hash($p))) {
                    throw new DomainException('RECON_SNAPSHOT_INTEGRITY');
                }
                $documentScope->identify($p, $family, retainReferencedJournals: true);
                unset($p);
            }
            }
        }
        $hash = hash_init('sha256');
        $projection = $financial && ! $coaDiscovery ? app($bankAccount ? BankFinancialProjection::class : FinancialEvidenceProjection::class) : null;
        $coaFields = $coaDiscovery ? array_flip(SapCoaAccount::METADATA) : [];
        $projectedBytes = 0;
        $balanceJournals = [];
        $orderedIndex = \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'mysql'
            && !app(\App\Services\Sap\CurrentSapDocuments::class)->ready()
            && \Illuminate\Support\Facades\Schema::hasIndex('sap_snapshot_rows', 'sap_rows_snapshot_object_id');
        // Bank projections retain only the mapped journal subset. A larger PDO
        // batch cuts round trips. The per-family byte limit still applies.
        $bufferBytes = min(($bankAccount ? 24 : 8) * 1024 * 1024, intdiv($available, 8));
        $batchLimit = $bankAccount ? 256 : 100;
        hash_update($hash, '{');
        $firstObject = true;
        foreach ($run->object_types as $object) {
            $objectLargest = (int) ($sizes->get($object)->largest ?? 0);
            // PDO buffers encrypted rows only; decrypt/JSON-check one row at a time.
            $storedLargest=(int)($sizes->get($object)->stored_largest??$objectLargest);
            $batch = max(1, min($batchLimit, intdiv($bufferBytes, max(1, $storedLargest * 2))));
            hash_update($hash, ($firstObject ? '' : ',').json_encode($object, JSON_THROW_ON_ERROR).':[');
            $firstObject = false;
            $firstRow = true;
            $objectRows = (clone $rowQuery)->where('object_type', $object);
            // MySQL can prefer a PRIMARY scan across earlier snapshots for a small
            // LIMIT. This range index keeps the identical ascending-id hash order.
            if ($orderedIndex) { $objectRows->forceIndex('sap_rows_snapshot_object_id'); }
            $orderedRows = app(\App\Services\Sap\CurrentSapDocuments::class)->ready()
                ? app(\App\Services\Sap\CurrentSapDocuments::class)->orderedRows($s, $object, $batch) : $objectRows->lazyById($batch);
            foreach ($orderedRows as $row) {
                // Reserve decoder headroom for the current family, not a large
                // invoice row while processing small journal/payment records.
                if ($limit !== null && memory_get_usage(false) + $objectLargest * 32 + 16 * 1024 * 1024 > $limit) {
                    throw new DomainException('RECON_SNAPSHOT_MEMORY_BUDGET');
                }
                $p = $row->payload;
                $json = json_encode($p, JSON_THROW_ON_ERROR);
                if ($row->company_id !== $s->company_id || $row->sap_data_source_id !== $source->id || $row->environment !== $s->environment || $row->company_db !== $s->company_db || ! hash_equals($row->version_hash, hash('sha256', $json))) {
                    throw new DomainException('RECON_SNAPSHOT_INTEGRITY');
                }
                hash_update($hash, ($firstRow ? '' : ',').$json);
                $firstRow = false;
                if (! $retain) {
                    unset($p, $json);
                    continue;
                }
                // Filtering occurs AFTER row authentication and canonical hashing.
                if ($documentScope && (!in_array($object, $documentScope->families(), true) || ($object === 'JournalEntries' && !$documentScope->keepJournal($p)))) {
                    unset($p, $json);
                    continue;
                }
                // Unknown journal shape is retained so the original validator fails closed.
                if ($bankAccount && $object === 'JournalEntries' && $this->unrelatedJournal($p, $bankAccount->gl_account)) {
                    unset($p, $json);
                    continue;
                }
                if ($coaDiscovery && $object !== 'ChartOfAccounts') {
                    unset($p, $json);
                    continue;
                }
                $journalAccounts = [];
                if ($balanceAccounts !== null && $object !== 'ChartOfAccounts') {
                    $journalAccounts = $object === 'JournalEntries' ? $this->bankJournalAccounts($p, $balanceAccounts) : [];
                    if ($journalAccounts === []) {
                        unset($p, $json);
                        continue;
                    }
                }
                $view = $coaDiscovery
                    ? array_intersect_key($p, $coaFields)
                    : ($documentScope ? $projection->documentRow($object, $p) : ($projection?->row($object, $p) ?? $p));
                if ($financial) {
                    $projectedBytes += strlen(json_encode($view, JSON_THROW_ON_ERROR));
                    if ($projectedBytes > (int) config('sap.snapshot_financial_max_bytes', 16 * 1024 * 1024)) {
                        throw new DomainException('RECON_SNAPSHOT_MEMORY_BUDGET');
                    }
                }
                if ($journalAccounts === []) {
                    $all[$object][] = $view;
                } else {
                    foreach (array_keys($journalAccounts) as $account) {
                        $balanceJournals[$account][] = $view;
                    }
                }
                unset($p, $json);
            }
            hash_update($hash, ']');
        }
        hash_update($hash, '}');
        $audit = AuditEvent::where('action', 'sync.completed')->where('entity_id', $s->id)->first();
        if (! hash_equals($s->content_hash, hash_final($hash)) || ! $audit || ($audit->after_data['checksum'] ?? null) !== $s->content_hash || ! app(\App\Services\AuditTrailService::class)->authenticate($audit->id)) {
            throw new DomainException('RECON_SNAPSHOT_INTEGRITY');
        }
        if ($current) {
            $this->assertCurrent($s, $audit, $objects);
        }
        $coverage = $s->coverage ?? [];
        $ca = AuditEvent::where('action', 'sync.coverage')->where('entity_id', $s->id)->first();
        if ($coverage && (! $ca || ($ca->after_data['checksum'] ?? null) !== $this->hash($coverage) || ! app(\App\Services\AuditTrailService::class)->authenticate($ca->id))) {
            throw new DomainException('RECON_COVERAGE_INTEGRITY');
        }

        if ($bankAccount) {
            $fresh = app(BankReconciliation::class)->account($bankAccount->id, ['snapshot' => $s]);
            $fields = ['company_id', 'sap_data_source_id', 'environment', 'gl_account', 'currency_code', 'version'];
            if ($fresh->only($fields) !== $bankAccount->only($fields)) { throw new DomainException('BANK_MATCH_SOURCE_CHANGED'); }
        }

        return ['snapshot' => $s, 'source' => $source, 'run' => $run, 'objects' => $all, 'coverage' => $coverage]
            + ($balanceAccounts !== null ? ['balance_journals' => $balanceJournals] : [])
            + ($bankAccount ? ['bank_projection' => ['account_id' => $bankAccount->id, 'gl_account' => $bankAccount->gl_account, 'retained_bytes' => $projectedBytes]] : [])
            + ($documentScope ? ['document_projection' => ['module' => $documentScope->module, 'retained_bytes' => $projectedBytes, 'scope' => 'Module documents and complete related journals; not a company-wide ledger']] : []);
    }

    private function unrelatedJournal(array $journal, string $glAccount): bool
    {
        return $this->bankJournalAccounts($journal, [$glAccount => true]) === [];
    }

    private function bankJournalAccounts(array $journal, array $accounts): array
    {
        if (! isset($journal['JdtNum'], $journal['ReferenceDate']) || ! is_array($journal['JournalEntryLines'] ?? null)) {
            return $accounts;
        }
        $matching = [];
        foreach ($journal['JournalEntryLines'] as $line) {
            if (! is_array($line) || ! isset($line['AccountCode'])) {
                return $accounts;
            }
            $code = $line['AccountCode'];
            if (is_string($code) && isset($accounts[$code])) {
                $matching[$code] = true;
            }
        }

        return $matching;
    }

    private function pendingPublication(SapSnapshot $snapshot): bool
    {
        return SapSyncRun::where('sap_data_source_id', $snapshot->sap_data_source_id)
            ->whereIn('status', ['queued', 'running'])->exists();
    }

    private function assertCurrent(SapSnapshot $snapshot, AuditEvent $publication, array $objects): void
    {
        $sameScope = SapSnapshot::select('sap_snapshots.id')
            ->where('sap_data_source_id', $snapshot->sap_data_source_id)
            ->where('company_id', $snapshot->company_id)->where('environment', $snapshot->environment)
            ->where('company_db', $snapshot->company_db)->withRequiredObjects($objects);

        // A replacement must cover the same evidence domain and complete period.
        $superseding = AuditEvent::where('action', 'sync.completed')->where('sequence', '>', $publication->sequence)
            ->whereIn('entity_id', $sameScope->where('period_start', '<=', $snapshot->period_start)
                ->where('period_end', '>=', $snapshot->period_end))->orderByDesc('sequence')->first();
        $superseded = $superseding !== null;
        if ($superseding) {
            $latest = SapSnapshot::findOrFail($superseding->entity_id);
            if (app(PublicationIdentity::class)->same($snapshot, $latest)) {
                app(PublicationIdentity::class)->authenticate($latest);
                $superseded = false;
            }
        }
        if ($superseded || $this->pendingPublication($snapshot)) {
            throw new DomainException('RECON_SNAPSHOT_STALE');
        }
    }

    private function memoryLimit(): ?int
    {
        $value = trim(ini_get('memory_limit'));
        if ($value === '-1') {
            return null;
        }
        $multiplier = match (strtolower(substr($value, -1))) {
            'g' => 1024 ** 3, 'm' => 1024 ** 2, 'k' => 1024, default => 1,
        };

        return (int) $value * $multiplier;
    }

    public function hash(array $p): string
    {
        return hash('sha256', json_encode($p, JSON_THROW_ON_ERROR));
    }
}
