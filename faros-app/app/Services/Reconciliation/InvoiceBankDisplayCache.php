<?php

namespace App\Services\Reconciliation;

use App\Models\SapDataSource;
use App\Models\User;
use App\Services\Reporting\DashboardVersionGuards;
use App\Services\Sap\CurrentSapDocuments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Presentation only: fresh ACLs, immutable SAP generation and complete mutable-row digests. */
class InvoiceBankDisplayCache
{
    private const TABLES = ['sap_data_sources', 'sap_sync_runs', 'sap_snapshots', 'bank_accounts',
        'bank_transactions', 'bank_match_current', 'bank_match_results', 'bank_matching_runs',
        'bank_allocation_reservations', 'bank_allocations', 'reconciliation_cases', 'reconciliation_snapshots',
        'bank_statements', 'approved_statement_snapshots', 'statement_imports', 'statement_parse_runs', 'statement_corrections'];

    public function identity(User $actor, array $options): ?array
    {
        if (! $options['source']) {
            return null;
        }
        $source = $options['source'];
        $filters = array_intersect_key($options['filters'], array_flip(['period_start', 'period_end', 'currency']));
        $hash = app(MatchingEvidence::class);
        $key = 'faros:invoice-bank:display:'.$hash->hash([
            'invoice-bank-resolution-v2', app()->environment(), config('database.connections.mysql.host'),
            config('database.connections.mysql.port'), config('database.connections.mysql.database'),
            $actor->id, $options['visible'], $source->getAttributes(), $filters,
        ]);

        return [$key, $hash->hash($this->dependencies($source))];
    }

    protected function rowDependencies(SapDataSource $source): array
    {
        $columns = [];
        foreach (DB::table('information_schema.columns')->where('table_schema', DB::getDatabaseName())
            ->whereIn('table_name', [...self::TABLES, 'audit_events'])->orderBy('ordinal_position')->get(['table_name', 'column_name']) as $field) {
            $columns[$field->table_name][] = $field->column_name;
        }
        $accounts = DB::table('bank_accounts')->where('sap_data_source_id', $source->id)->select('id');
        $parts = [];
        foreach (self::TABLES as $table) {
            $fields = $columns[$table] ?? [];
            if (! $fields) {
                $parts[$table] = 'MISSING';

                continue;
            }
            $query = DB::table($table);
            if ($table === 'sap_data_sources') {
                $query->where('id', $source->id);
            } elseif (in_array('sap_data_source_id', $fields, true)) {
                $query->where('sap_data_source_id', $source->id);
            } elseif (in_array('bank_account_id', $fields, true)) {
                $query->whereIn('bank_account_id', clone $accounts);
            } elseif (in_array('company_id', $fields, true)) {
                $query->where('company_id', $source->company_id);
            }
            // Child parse/correction tables without a scope column are a conservative superset.
            if (in_array('environment', $fields, true)) {
                $query->where('environment', $source->environment);
            }
            $parts[$table] = $this->digest($query, $fields);
        }
        $guards = app(DashboardVersionGuards::class)->read();
        if ($guards['sap']) {
            $parts['sap'] = DB::table('evidence_read_generations')->where('sap_data_source_id', $source->id)
                ->where('module', 'sap')->selectRaw('COUNT(*) AS n, MAX(id) AS last_id')->first();
        } else {
            foreach (DB::table('sap_snapshots')->where('sap_data_source_id', $source->id)->pluck('id') as $id) {
                $parts['sap'][$id] = app(BankDisplayReadScope::class)->fingerprint($id);
            }
        }
        $audit = DB::table('audit_events')->where(fn ($q) => $q->where('company_id', $source->company_id)->orWhereNull('company_id'))
            ->whereNotIn('action', ['matching.workspace_viewed', 'statement.viewed', 'statement.page_viewed'])
            ->where(function ($q) {
                foreach (['matching.', 'recon.', 'statement.', 'sync.', 'bank.', 'evidence.'] as $prefix) {
                    $q->orWhere('action', 'like', $prefix.'%');
                }
            });
        $parts['audit'] = $guards['audit'] ? $audit->selectRaw('COUNT(*) AS n, MAX(sequence) AS last_sequence')->first()
            : $this->digest($audit, $columns['audit_events']);

        return $parts;
    }

    protected function dependencies(SapDataSource $source): array
    {
        $version = array_diff([...self::TABLES, 'audit_events', 'evidence_read_generations'], InvoiceBankReadVersion::TABLES)
            ? null : app(InvoiceBankReadVersion::class)->read($source);
        $parts = $version === null ? $this->rowDependencies($source) : ['indexed_revisions' => $version];
        foreach (DB::table('statement_imports')->where('company_id', $source->company_id)->pluck('private_path') as $path) {
            $file = Storage::disk('statements')->path($path);
            $parts['files'][$path] = is_file($file) ? hash_file('sha256', $file) : 'MISSING';
        }
        foreach ([__FILE__, InvoiceBankWorkspace::class, InvoiceBankRelationGraph::class, InvoiceBankExistingPairs::class,
            InvoiceBankResolution::class, InvoiceBankSourceContext::class, ArPortfolio::class, ApPortfolio::class,
            ArSourceGraph::class, ApSourceGraph::class, SnapshotEvidence::class, FinancialEvidenceProjection::class,
            BankReconciliation::class, BankGlAnalysis::class, BankAllocationBreakdown::class, BankMatchingState::class,
            DocumentSourceFacts::class, DocumentExposure::class, ArApplicationDates::class, SnapshotPayloadBudget::class,
            CurrentSapDocuments::class, InvoiceBankReadVersion::class, InvoiceBankPageCache::class] as $class) {
            $path = is_file($class) ? $class : (new \ReflectionClass($class))->getFileName();
            $parts['code'][$class] = hash('sha256', str_replace(["\r\n", "\r"], "\n", file_get_contents($path)));
        }
        $parts['config'] = [config('sap.local_currencies'), config('intake'), config('parsing'), config('bank_matching')];

        return $parts;
    }

    private function digest($query, array $fields): string
    {
        $values = array_map(function ($field) {
            $column = '`'.str_replace('`', '``', $field).'`';

            return in_array($field, ['payload', 'before_data', 'after_data'], true) ? 'SHA2('.$column.',256)' : $column;
        }, $fields);
        $hash = hash_init('sha256');
        // Hash large encrypted columns in SQL; only fixed-size row hashes cross the connection.
        foreach ($query->orderBy(in_array('id', $fields, true) ? 'id' : $fields[0])
            ->selectRaw('SHA2(JSON_ARRAY('.implode(',', $values).'),256) AS row_hash')->cursor() as $row) {
            hash_update($hash, $row->row_hash);
        }

        return hash_final($hash);
    }
}
