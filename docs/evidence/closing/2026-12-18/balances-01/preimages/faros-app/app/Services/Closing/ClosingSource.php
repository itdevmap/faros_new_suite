<?php

namespace App\Services\Closing;

use App\Models\ClosingCompositeSnapshot;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSnapshotRow;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Support\Decimal as D;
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
                $proof = $snapshot instanceof ClosingCompositeSnapshot ? app(ClosingComposite::class)->integrity($snapshot)
                    : app(SnapshotEvidence::class)->readIntegrity($snapshot->id, ['JournalEntries', 'ChartOfAccounts'], $end);
                if (($proof['coverage']['journal_collection_checked'] ?? false) !== true) {
                    throw new DomainException('JOURNAL_COVERAGE_UNPROVEN');
                }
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
                $profile['cash_flow'] = app(ClosingCounterpartCashFlow::class)->resolve($profile['cash_flow'] ?? [], $accounts);
                $members[] = compact('company', 'source', 'snapshot', 'profile', 'accounts', 'proof');
            } catch (DomainException $e) {
                $issues[] = ['company' => $company->company_code, 'code' => $e->getMessage()];
            }
        }

        return compact('members', 'issues');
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

    public function rows(SapSnapshot $snapshot, string $object): \Generator
    {
        if ($snapshot instanceof ClosingCompositeSnapshot) {
            yield from app(ClosingComposite::class)->rows($snapshot, $object);

            return;
        }
        $q = SapSnapshotRow::where('sap_snapshot_id', $snapshot->id)->where('object_type', $object);
        if (Schema::hasIndex('sap_snapshot_rows', 'sap_rows_snapshot_object_id')) {
            $q->forceIndex('sap_rows_snapshot_object_id');
        }
        foreach ($q->lazyById(25) as $row) {
            $p = $row->payload;
            if ($row->company_id !== $snapshot->company_id || $row->sap_data_source_id !== $snapshot->sap_data_source_id
                || $row->environment !== $snapshot->environment || $row->company_db !== $snapshot->company_db
                || ! hash_equals($row->version_hash, app(SnapshotEvidence::class)->hash($p))) {
                throw new DomainException('RECON_SNAPSHOT_INTEGRITY');
            }
            yield $p;
        }
    }

    public function lines(array $member, string $end): \Generator
    {
        $seen = [];
        foreach ($this->rows($member['snapshot'], 'JournalEntries') as $journal) {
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
            if ($date > $end) {
                continue;
            }
            $lineIds = [];
            $internalCashTransfer = app(ClosingCashTransfers::class)->internal($journal, $member['profile']['cash_flow']['cash_accounts'] ?? []);
            $allocation = ($member['profile']['cash_flow']['allocation'] ?? null) === 'counterpart_udt'
                ? app(ClosingCounterpartCashFlow::class)->allocate($journal, $member['accounts'], $member['profile']['cash_flow']) : null;
            foreach ($journal['JournalEntryLines'] as $line) {
                if (! isset($line['Line_ID'], $line['AccountCode']) || isset($lineIds[(string) $line['Line_ID']])) {
                    throw new DomainException('JOURNAL_LINE_ID_INVALID');
                }
                $lineIds[(string) $line['Line_ID']] = true;
                // SAP reversal journals can carry negative debit/credit values.
                $debit = D::of($line['Debit'] ?? null, 'sap');
                $credit = D::of($line['Credit'] ?? null, 'sap');
                yield ['date' => $date, 'journal' => $key, 'line_id' => (string) $line['Line_ID'], 'code' => $line['AccountCode'],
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
