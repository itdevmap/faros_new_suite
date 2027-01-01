<?php

namespace App\Services\Closing;

use App\Models\ClosingCompositeSnapshot;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSnapshotRow;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Services\Sap\CurrentSapDocuments;
use App\Services\Closing\ClosingDecimal as D;
use DomainException;
use Illuminate\Support\Facades\Schema;

/** Uses existing SAP publication only. Does not own an HTTP client or sync action. */
class ClosingSource
{
    public function load(array $scope, string $start, string $end, string $currency, ?string $tab = null): array
    {
        $selection = app(ClosingSelection::class)->load($scope, $start, $end, $currency, $tab);
        $members = [];
        $issues = $selection['issues'];
        foreach ($selection['members'] as $selected) {
            $company = $selected['company'];
            $source = $selected['source'];
            $snapshot = $selected['snapshot'];
            $profile = $selected['profile'];
            try {
                $definition = app(ClosingDefinition::class);
                $proof = $snapshot instanceof ClosingCompositeSnapshot ? app(ClosingComposite::class)->integrity($snapshot, in_array($tab, ['cash-flow', 'coa-trend'], true))
                    : app(SnapshotEvidence::class)->readIntegrity($snapshot->id, ['JournalEntries', 'ChartOfAccounts'], $end);
                if (($proof['coverage']['journal_collection_checked'] ?? false) !== true) {
                    throw new DomainException('JOURNAL_COVERAGE_UNPROVEN');
                }
                [$accounts, $profile] = $this->accounts($snapshot, $source, $profile);
                $profile['cash_flow'] = app(ClosingCounterpartCashFlow::class)->resolve($profile['cash_flow'] ?? [], $accounts);
                $members[] = compact('company', 'source', 'snapshot', 'profile', 'accounts', 'proof');
            } catch (DomainException $e) {
                if (in_array($e->getMessage(), ['CLOSING_DISPLAY_SUPERSEDED', 'CLOSING_PREPARATION_TIMEOUT', 'QUEUE_LEASE_LOST'], true)) { throw $e; }
                $issues[] = ['company' => $company->company_code, 'code' => $e->getMessage()];
            }
        }

        return compact('members', 'issues');
    }

    /** Shared authenticated COA normalization; caller must establish publication proof first. */
    public function accounts(SapSnapshot $snapshot, SapDataSource $source, array $profile): array
    {
        $definition = app(ClosingDefinition::class);
        $accounts = [];
        foreach ($this->rows($snapshot, 'ChartOfAccounts') as $p) {
            if (! is_string($p['Code'] ?? null) || $p['Code'] === '' || ! array_key_exists('Name', $p)
                || $p['Name'] !== null && ! is_string($p['Name'])) {
                throw new DomainException('COA_SHAPE_INVALID');
            }
            if (isset($accounts[$p['Code']])) {
                throw new DomainException('COA_DUPLICATE');
            }
            $mapping = $definition->account($p, $profile);
            // Materialize once so report and drill-down use identical resolved signs.
            $profile['accounts'][$p['Code']] = $mapping;
            $type = $p['AccountType'] ?? null;
            $basis = $mapping['basis'] ?? (in_array($type, ['at_Revenues', 'at_Expenses'], true) ? 'movement' : null);
            $sign = $mapping['sign'] ?? ($type === 'at_Revenues' ? -1 : ($type === 'at_Expenses' ? 1 : null));
            $accounts[$p['Code']] = ['code' => $p['Code'], 'name' => $p['Name'] === null || trim($p['Name']) === '' ? $p['Code'] : $p['Name'], 'name_missing' => $p['Name'] === null || trim($p['Name']) === '', 'parent' => $p['FatherAccountKey'] ?? null,
                'basis' => $basis, 'sign' => $sign, 'group' => $mapping['pl_group'] ?? null,
                'key' => isset($mapping['consolidation_key']) ? 'mapped:'.$mapping['consolidation_key'] : 'source:'.$source->id.':'.$p['Code'],
                'mapped' => isset($mapping['consolidation_key']), 'type' => $type, 'udf' => app(ClosingUdf::class)->facts($p),
                'cash_account' => $p['CashAccount'] ?? null, 'cash_group' => $p[config('closing.automatic_cash_flow.group_field')] ?? null];
        }
        if (! empty($profile['pl_name_policy'])) {
            [$accounts, $profile] = app(ClosingPnlNamePolicy::class)->resolve($accounts, $profile);
        }
        return [$accounts, $profile];
    }

    public function validateProfile(array $profile, SapDataSource $source): void
    {
        foreach (['company_id', 'source_version', 'environment', 'company_db'] as $field) {
            $expected = $field === 'source_version' ? $source->version : $source->$field;
            if (($profile[$field] ?? null) !== $expected) {
                throw new DomainException('REPORT_PROFILE_SOURCE_CHANGED');
            }
        }
        if (empty($profile['evidence_reference'])) {
            throw new DomainException('REPORT_PROFILE_EVIDENCE_REQUIRED');
        }
        foreach ($profile['accounts'] ?? [] as $mapping) {
            if (! in_array($mapping['basis'] ?? null, ['movement', 'closing'], true) || ! in_array($mapping['sign'] ?? null, [1, -1], true)
                || isset($mapping['pl_group']) && (! isset(ClosingReport::PL_GROUPS[$mapping['pl_group']]) || ! in_array($mapping['pl_sign'] ?? -1, [1, -1], true))) {
                throw new DomainException('REPORT_PROFILE_INVALID');
            }
        }
    }

    public function rows(SapSnapshot $snapshot, string $object, ?string $minimumDate = null, ?array $cashRead = null, ?array $sourceKeys = null): \Generator
    {
        ClosingDisplay::checkpoint();
        if ($snapshot instanceof ClosingCompositeSnapshot) {
            yield from app(ClosingComposite::class)->rows($snapshot, $object, $minimumDate, $cashRead);

            return;
        }
        $q = SapSnapshotRow::where('sap_snapshot_id', $snapshot->id)->where('object_type', $object);
        if ($sourceKeys !== null) {
            if (count($sourceKeys) > 500 || array_filter($sourceKeys, fn ($key) => ! is_string($key) || $key === '')) { throw new DomainException('CLOSING_INDEX_KEYS_INVALID'); }
            if (! $sourceKeys) { return; }
            $q->whereIn('source_key', $sourceKeys);
        }
        // Account drill-down supplies exact journal identities. Use the existing
        // unique key to avoid rescanning the complete monthly publication for
        // every bounded identity batch; original row order is still by id.
        $physicalRows = ! app(CurrentSapDocuments::class)->ready();
        if ($physicalRows && $sourceKeys !== null && Schema::hasIndex('sap_snapshot_rows', 'sap_rows_snapshot_object_key')) {
            $q->forceIndex('sap_rows_snapshot_object_key');
        } elseif ($physicalRows && Schema::hasIndex('sap_snapshot_rows', 'sap_rows_snapshot_object_id')) {
            $q->forceIndex('sap_rows_snapshot_object_id');
        }
        // Bound the actual decoded/version data, not only the small EPV pointer.
        // Full publication authentication remains mandatory before report reads.
        $largest = (int) (clone $q)->leftJoin('evidence_payload_versions as closing_payload_size', function ($join) {
            $join->on('closing_payload_size.id', '=', \Illuminate\Support\Facades\DB::raw('SUBSTRING(sap_snapshot_rows.payload,12)'));
        })->selectRaw("MAX(CASE WHEN sap_snapshot_rows.payload LIKE 'FAROS:EPV1:%' THEN COALESCE(closing_payload_size.plain_bytes * 2 + 512,2147483647) ELSE OCTET_LENGTH(sap_snapshot_rows.payload) END) AS largest")->toBase()->value('largest');
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        $available = $limit < 0 ? PHP_INT_MAX : max(0, $limit - memory_get_usage(false) - 16 * 1024 * 1024);
        if ($largest * 32 > $available) {
            throw new DomainException('RECON_SNAPSHOT_MEMORY_BUDGET');
        }
        $batch = max(1, min(100, intdiv(min(4 * 1024 * 1024, intdiv($available, 8)), max(1, $largest))));
        $foundKeys = [];
        foreach ($q->lazyById($batch) as $row) {
            ClosingDisplay::checkpoint();
            $p = $row->payload;
            if ($row->company_id !== $snapshot->company_id || $row->sap_data_source_id !== $snapshot->sap_data_source_id
                || $row->environment !== $snapshot->environment || $row->company_db !== $snapshot->company_db
                || ! hash_equals($row->version_hash, app(SnapshotEvidence::class)->hash($p))) {
                throw new DomainException('RECON_SNAPSHOT_INTEGRITY');
            }
            if ($sourceKeys !== null) {
                if ($object !== 'JournalEntries' || $row->source_key !== (string) ($p['JdtNum'] ?? '') || isset($foundKeys[$row->source_key])) { throw new DomainException('RECON_SNAPSHOT_INTEGRITY'); }
                $foundKeys[$row->source_key] = true;
            }
            yield $p;
        }
        if ($sourceKeys !== null && count($foundKeys) !== count(array_unique($sourceKeys))) { throw new DomainException('RECON_SNAPSHOT_INTEGRITY'); }
    }

    public function lines(array $member, string $end, ?string $cashFlowStart = null, ?string $minimumDate = null, ?array $accountCodes = null): \Generator
    {
        $seen = [];
        $cashRead = $accountCodes === null || ! isset($member['proof']['ledger'], $member['proof']['ledger_rule']) ? null
            : ['accounts' => $accountCodes, 'ledger' => $member['proof']['ledger'], 'rule' => $member['proof']['ledger_rule'], 'publications' => $member['proof']['coverage']['publication_ids'] ?? []];
        foreach ($this->rows($member['snapshot'], 'JournalEntries', $minimumDate, $cashRead) as $journal) {
            $date = substr($journal['ReferenceDate'] ?? '', 0, 10);
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)) || ! isset($journal['JdtNum']) || ! is_array($journal['JournalEntryLines'] ?? null)) {
                throw new DomainException('JOURNAL_SHAPE_INVALID');
            }
            if ($date < $member['snapshot']->period_start || $date > $member['snapshot']->period_end) {
                throw new DomainException('JOURNAL_OUTSIDE_SNAPSHOT_COVERAGE');
            }
            $key = (string) $journal['JdtNum'];
            if (isset($seen[$key])) {
                throw new DomainException('JOURNAL_DUPLICATE');
            }
            $seen[$key] = true;
            if ($date > $end || $minimumDate !== null && $date < $minimumDate) {
                continue;
            }
            $lineIds = [];
            $journalHash = ! empty($member['profile']['pl_confirmed_closing']['journals'][$key])
                ? app(SnapshotEvidence::class)->hash($journal) : null;
            // Historical lines still contribute exact balances and undergo the
            // same shape/amount/journal checks. Report allocation is period-only.
            $classify = $cashFlowStart === null || $date >= $cashFlowStart;
            $internalCashTransfer = $classify && app(ClosingCashTransfers::class)->internal($journal, $member['profile']['cash_flow']['cash_accounts'] ?? []);
            $allocation = $classify && ($member['profile']['cash_flow']['allocation'] ?? null) === 'counterpart_udt'
                ? app(ClosingCounterpartCashFlow::class)->allocate($journal, $member['accounts'], $member['profile']['cash_flow']) : null;
            foreach ($journal['JournalEntryLines'] as $line) {
                if (! isset($line['Line_ID'], $line['AccountCode']) || isset($lineIds[(string) $line['Line_ID']])) {
                    throw new DomainException('JOURNAL_LINE_ID_INVALID');
                }
                $lineIds[(string) $line['Line_ID']] = true;
                // SAP reversal journals can carry negative debit/credit values.
                $debit = D::of($line['Debit'] ?? null, 'sap');
                $credit = D::of($line['Credit'] ?? null, 'sap');
                if ($accountCodes !== null && ! in_array($line['AccountCode'], $accountCodes, true)) { continue; }
                yield ['date' => $date, 'journal' => $key, 'journal_hash' => $journalHash, 'line_id' => (string) $line['Line_ID'], 'code' => $line['AccountCode'],
                    'debit' => $debit, 'credit' => $credit, 'net' => D::sub($debit, $credit),
                    'document_type' => (string) ($journal['DocumentType'] ?? ''), 'original_journal' => $journal['OriginalJournal'] ?? null, 'document' => (string) ($journal['BaseReference'] ?? $journal['Number'] ?? ''),
                    'partner' => (string) ($line['ShortName'] ?? ''), 'reference' => (string) ($line['Reference1'] ?? $journal['Reference'] ?? ''),
                    'description' => (string) ($line['LineMemo'] ?? $journal['Memo'] ?? ''), 'cash_assignments' => $line['CashFlowAssignments'] ?? [], 'internal_cash_transfer' => $internalCashTransfer,
                    'company_id' => $member['company']->id, 'company' => $member['company']->company_code, 'source_id' => $member['source']->id,
                    'cash_contributions' => $allocation !== null && $line['Line_ID'] === $allocation['anchor'] ? $allocation['contributions'] : [],
                    'cash_allocation_scope' => $allocation !== null ? 'journal_cash_net' : 'native_line'];
            }
        }
    }
}
