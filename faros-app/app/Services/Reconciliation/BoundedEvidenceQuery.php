<?php

namespace App\Services\Reconciliation;

use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The existing logical views with the parent restriction inside both UNION branches. */
class BoundedEvidenceQuery
{
    private array $columns = [];

    private array $metadataIndexes = [];

    public function forgetSchema(): void
    {
        $this->columns = [];
        $this->metadataIndexes = [];
    }

    private function columns(string $view): array
    {
        $connection = DB::connection();
        $key = $connection->getName().'|'.$connection->getDatabaseName().'|'.spl_object_id($connection->getPdo()).'|'.$view;

        return $this->columns[$key] ??= Schema::getColumnListing($view);
    }

    public function documents(string $module, array $ids, ?string $alias = null, ?array $columns = null): Builder
    {
        if (! in_array($module, ['ar', 'ap'], true)) {
            throw new DomainException('DOCUMENT_RECORD_MODULE');
        }
        $table = $module.'_document_results';
        $field = $module.'_analysis_run_id';
        $alias ??= $table;
        if (! app(AnalysisResultRecords::class)->ready()) {
            return DB::table($table.' as '.$alias)->whereIn($field, $ids);
        }
        $columns ??= array_diff($this->columns($module.'_logical_document_results'), ['origin_run_id']);
        $fields = [];
        foreach ($columns as $column) {
            if (! preg_match('/^[a-z_]+$/D', $column)) {
                throw new DomainException('DOCUMENT_RECORD_COLUMN');
            }
            $fields[] = $column === $field ? 'l.analysis_run_id AS '.$field : 'r.'.$column;
        }
        $fields[] = 'r.'.$field.' AS origin_run_id';
        $shared = DB::table($module.'_analysis_row_links as l')->whereIn('l.analysis_run_id', $ids)
            ->join($module.'_analysis_row_sets as s', 's.id', '=', 'l.row_set_id')
            ->join(DB::raw("JSON_TABLE(s.record_ids, '$[*]' COLUMNS(result_id CHAR(36) PATH '$')) j"), DB::raw('TRUE'), '=', DB::raw('TRUE'));
        $metadataOnly = $columns === ['id', $field, 'family', 'source_key'];
        // Membership already restricts the selected parent runs. Fetch each
        // referenced record by its primary key instead of materializing a
        // DISTINCT identity index for the entire history, across every company.
        // Explicit metadata columns still exclude encrypted payloads.
        $physical = $table.' as r';
        if ($metadataOnly && ($this->metadataIndexes[$module] ??= Schema::hasIndex($table, $module.'_display_identity_lookup'))) {
            // This ID-first covering index avoids reading encrypted payload pages
            // for each identity. Every namespace join below is still required.
            $physical = DB::raw($table.' as r USE INDEX ('.$module.'_display_identity_lookup)');
        }
        $shared->join($physical, 'r.id', '=', 'j.result_id');
        $shared->join($module.'_analysis_runs as origin', 'origin.id', '=', 'r.'.$field)
            ->join($module.'_analysis_runs as context', function ($join) {
                $join->on('context.id', '=', 'l.analysis_run_id');
                foreach (['company_id', 'sap_data_source_id', 'environment', 'company_db', 'source_version', 'currency_code'] as $scope) {
                    $join->on('origin.'.$scope, '=', 'context.'.$scope);
                }
            })->selectRaw(implode(', ', $fields));
        $legacy = DB::table($table.' as r')->whereIn('r.'.$field, $ids)
            ->whereNotExists(DB::table($module.'_analysis_row_links as legacy_link')->selectRaw('1')
                ->whereColumn('legacy_link.analysis_run_id', 'r.'.$field))
            ->select(array_map(fn ($column) => 'r.'.$column, $columns))->selectRaw('r.'.$field.' AS origin_run_id');

        return DB::query()->fromSub($shared->unionAll($legacy), $alias);
    }

    public function candidates(array $ids): Builder
    {
        if (! app(BankCandidateRecords::class)->ready()) {
            return DB::table('bank_match_candidates')->whereIn('bank_match_result_id', $ids);
        }
        $shared = DB::table('bank_match_candidate_links as l')->whereIn('l.bank_match_result_id', $ids)
            ->join('bank_match_candidates as c', 'c.id', '=', 'l.candidate_id')
            ->join('bank_match_results as origin', 'origin.id', '=', 'c.bank_match_result_id')
            ->join('bank_match_results as context', function ($join) {
                $join->on('context.id', '=', 'l.bank_match_result_id');
                foreach (['bank_transaction_id', 'company_id', 'sap_data_source_id', 'environment'] as $scope) {
                    $join->on('origin.'.$scope, '=', 'context.'.$scope);
                }
            })->join('bank_matching_runs as origin_run', 'origin_run.id', '=', 'origin.bank_matching_run_id')
            ->join('bank_matching_runs as context_run', function ($join) {
                $join->on('context_run.id', '=', 'context.bank_matching_run_id');
                foreach (['company_db', 'source_version', 'bank_account_id'] as $scope) {
                    $join->on('origin_run.'.$scope, '=', 'context_run.'.$scope);
                }
            })->selectRaw('c.id, l.bank_match_result_id, c.economic_key, l.`rank`, c.score, c.eligible, c.document_type, c.payload, c.content_hash, c.bank_match_result_id AS origin_result_id');
        $legacy = DB::table('bank_match_candidates as c')->whereIn('c.bank_match_result_id', $ids)
            ->whereNotExists(DB::table('bank_match_candidate_links as legacy_link')->selectRaw('1')
                ->whereColumn('legacy_link.bank_match_result_id', 'c.bank_match_result_id'))
            ->selectRaw('c.*, c.bank_match_result_id AS origin_result_id');

        return DB::query()->fromSub($shared->unionAll($legacy), 'bank_match_candidates');
    }
}
