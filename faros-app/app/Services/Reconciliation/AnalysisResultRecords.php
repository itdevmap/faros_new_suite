<?php

namespace App\Services\Reconciliation;

use App\Models\ApDocumentResult;
use App\Models\ArDocumentResult;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Publish analysis membership separately from immutable per-document facts. */
class AnalysisResultRecords
{
    private ?bool $schemaReady = null;

    private array $observationDates = [];

    public function ready(): bool
    {
        return $this->schemaReady ??= DB::table('migrations')->where('migration', '2026_12_22_000003_share_document_analysis_records')->exists();
    }

    public function index(Model $record, array $fields, string $module): array
    {
        $values = $record->only($fields);
        if ($record->getAttribute('origin_run_id') !== null) {
            $values[$module.'_analysis_run_id'] = $record->getAttribute('origin_run_id');
        }

        return $values;
    }

    public function facts(array $payload): array
    {
        if ($this->ready() && isset($payload['portfolio']['as_of'])) {
            unset($payload['portfolio']['as_of']);
            $payload['_portfolio_date_from_context'] = true;
        }

        return $payload;
    }

    public function present(string $module, Model $record, array $payload): array
    {
        if (($payload['_portfolio_date_from_context'] ?? false) !== true) {
            return $payload;
        }
        $id = $record->{$module.'_analysis_run_id'};
        $key = $module.':'.$id;
        if (! isset($this->observationDates[$key])) {
            $captured = DB::table($module.'_analysis_runs as run')->join('sap_snapshots as snapshot', 'snapshot.id', '=', 'run.sap_snapshot_id')
                ->where('run.id', $id)->value('snapshot.captured_at');
            if (! $captured) {
                throw new DomainException('DOCUMENT_RECORD_CONTEXT_MISSING');
            }
            $this->observationDates[$key] = CarbonImmutable::parse($captured, 'UTC')->setTimezone('Asia/Jakarta')->toDateString();
        }
        $payload['portfolio'] = ['as_of' => $this->observationDates[$key]] + $payload['portfolio'];
        unset($payload['_portfolio_date_from_context']);

        return $payload;
    }

    private function scope(Model $run, string $module): string
    {
        return hash('sha256', json_encode([$module, $run->company_id, $run->sap_data_source_id, $run->environment,
            $run->company_db, $run->source_version, $run->currency_code], JSON_THROW_ON_ERROR));
    }

    public function store(string $module, Model $run, array $index, array $payload): Model
    {
        $class = match ($module) {
            'ar' => ArDocumentResult::class, 'ap' => ApDocumentResult::class, default => throw new DomainException('DOCUMENT_RECORD_MODULE')
        };
        if (! $this->ready()) {
            return $class::create($index + ['payload' => $payload]);
        }
        if (DB::transactionLevel() === 0) {
            throw new DomainException('DOCUMENT_RECORD_TRANSACTION_REQUIRED');
        }
        $scope = $this->scope($run, $module);
        $facts = array_diff_key($index, array_flip(['id', $module.'_analysis_run_id', 'index_hash']));
        $versionId = hash('sha256', $scope.':'.app(MatchingEvidence::class)->hash($facts));
        $version = DB::table($module.'_document_versions')->where('id', $versionId)->first();
        if ($version) {
            if ($version->scope_hash !== $scope) {
                throw new DomainException('DOCUMENT_RECORD_SCOPE');
            }
            $record = $class::findOrFail($version->result_id);
            $originalRun = DB::table($module.'_analysis_runs')->where('id', $record->{$module.'_analysis_run_id'})->first();
            foreach (['company_id', 'sap_data_source_id', 'environment', 'company_db', 'source_version', 'currency_code'] as $field) {
                if (! $originalRun || $originalRun->$field !== $run->$field) {
                    throw new DomainException('DOCUMENT_RECORD_SCOPE');
                }
            }
            $oldFacts = array_diff_key($record->only(array_keys($index)), array_flip(['id', $module.'_analysis_run_id', 'index_hash']));
            if (app(MatchingEvidence::class)->hash($oldFacts) !== app(MatchingEvidence::class)->hash($facts)
                || $record->payload !== $payload || ! hash_equals($record->payload_hash, app(MatchingEvidence::class)->hash($payload))) {
                throw new DomainException('DOCUMENT_RECORD_INTEGRITY');
            }
        } else {
            $record = $class::create($index + ['payload' => $payload]);
            DB::table($module.'_document_versions')->insert(['id' => $versionId, 'scope_hash' => $scope,
                'result_id' => $record->id, 'created_at' => now('UTC')]);
        }
        $id = hash('sha256', json_encode([$module, $run->company_id, $run->sap_data_source_id, $run->environment,
            $run->company_db, $run->currency_code, $record->family, $record->source_key], JSON_THROW_ON_ERROR));
        $current = DB::table($module.'_current_documents')->where('id', $id)->lockForUpdate()->first();
        if (! $current || $current->cutoff <= $run->cutoff) {
            $data = ['id' => $id, 'company_id' => $run->company_id, 'sap_data_source_id' => $run->sap_data_source_id,
                'environment' => $run->environment, 'company_db' => $run->company_db, 'family' => $record->family,
                'source_key' => $record->source_key, 'currency_code' => $run->currency_code, 'document_version_id' => $versionId,
                'observed_run_id' => $run->id, 'cutoff' => $run->cutoff, 'revision' => $current ? $current->revision + (int) ($current->document_version_id !== $versionId) : 1];
            DB::table($module.'_current_documents')->upsert([$data], ['id'], ['document_version_id', 'observed_run_id', 'cutoff', 'revision']);
        }

        return $record;
    }

    public function publish(string $module, Model $run, array $ids): void
    {
        if (! $this->ready()) {
            return;
        }
        $scope = $this->scope($run, $module);
        $json = json_encode($ids, JSON_THROW_ON_ERROR);
        $id = hash('sha256', $scope.':'.$json);
        DB::table($module.'_analysis_row_sets')->insertOrIgnore(['id' => $id, 'scope_hash' => $scope,
            'record_ids' => $json, 'record_count' => count($ids), 'created_at' => now('UTC')]);
        $set = DB::table($module.'_analysis_row_sets')->where('id', $id)->first();
        if (! $set || $set->scope_hash !== $scope || json_decode($set->record_ids, true, flags: JSON_THROW_ON_ERROR) !== $ids) {
            throw new DomainException('DOCUMENT_RECORD_MANIFEST');
        }
        DB::table($module.'_analysis_row_links')->insert(['analysis_run_id' => $run->id, 'row_set_id' => $id]);
    }

    public function current(string $module, string $recordId): Model
    {
        $class = $module === 'ar' ? ArDocumentResult::class : ApDocumentResult::class;
        if ($this->ready()) {
            $link = DB::table($module.'_current_documents as c')->join($module.'_document_versions as v', 'v.id', '=', 'c.document_version_id')
                ->where('v.result_id', $recordId)->first(['c.observed_run_id']);
            if ($link) {
                return $class::where($module.'_analysis_run_id', $link->observed_run_id)->findOrFail($recordId);
            }
        }

        return $class::findOrFail($recordId);
    }

    public function rows(string $module, ?string $alias = null): Builder
    {
        if (! in_array($module, ['ar', 'ap'], true)) {
            throw new DomainException('DOCUMENT_RECORD_MODULE');
        }
        $table = $module.($this->ready() ? '_logical_document_results' : '_document_results');

        return DB::table($table.' as '.($alias ?? $module.'_document_results'));
    }
}
