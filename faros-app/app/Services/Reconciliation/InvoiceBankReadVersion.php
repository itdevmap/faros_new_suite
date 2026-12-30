<?php

namespace App\Services\Reconciliation;

use App\Models\SapDataSource;
use App\Services\Reporting\DashboardVersionGuards;
use Illuminate\Support\Facades\DB;

/** Display invalidation only. Never authorizes a mutation or replaces financial evidence. */
class InvoiceBankReadVersion
{
    public const MIGRATION = '2026_12_30_000001_add_invoice_bank_read_versions';

    public const TABLES = ['sap_data_sources', 'sap_sync_runs', 'sap_snapshots', 'bank_accounts',
        'bank_transactions', 'bank_match_current', 'bank_match_results', 'bank_matching_runs',
        'bank_allocation_reservations', 'bank_allocations', 'reconciliation_cases', 'reconciliation_snapshots',
        'bank_statements', 'approved_statement_snapshots', 'statement_imports', 'statement_parse_runs',
        'statement_corrections', 'audit_events', 'evidence_read_generations'];

    public static function contract(): string
    {
        return 'contract:'.hash('sha256', json_encode(self::TABLES, JSON_THROW_ON_ERROR));
    }

    public function read(SapDataSource $source): ?array
    {
        if (! $this->installed()) {
            return null;
        }
        // Four primary-key lookups; no COUNT/MAX or scan of transaction history.
        $keys = [self::contract(), 'global', 'source:'.$source->id, 'company:'.$source->company_id];
        $rows = $this->revisions($keys);
        if (($rows[self::contract()] ?? null) !== 1 || ! isset($rows['global'])) {
            return null;
        }

        return array_map(fn ($key) => (int) ($rows[$key] ?? 0), array_combine($keys, $keys));
    }

    protected function installed(): bool
    {
        return DB::table('migrations')->where('migration', self::MIGRATION)->exists()
            && app(DashboardVersionGuards::class)->read()['sap'];
    }

    protected function revisions(array $keys): array
    {
        return DB::table('invoice_bank_read_versions')->whereIn('scope_key', $keys)
            ->pluck('revision', 'scope_key')->map(fn ($value) => (int) $value)->all();
    }
}
