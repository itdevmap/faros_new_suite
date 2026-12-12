<?php

namespace App\Services\Uat;

use App\Models\FarosUatBatch;
use App\Services\AuditTrailService;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use LogicException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class UatBatchCleanup
{
    private const PRESERVED = ['companies', 'users', 'audit_events', 'audit_streams', 'faros_uat_batches'];

    public function __construct(private UatRuntime $runtime) {}

    public function plan(FarosUatBatch $batch): array
    {
        $this->runtime->guard();
        $owned = $batch->state === 'cleaned' ? [] : $this->owned($batch);
        $totals = [];
        foreach ($owned as $table => $rows) {
            if (! in_array($table, self::PRESERVED, true)) {
                $totals[$table] = count($rows);
            }
        }
        ksort($totals);

        return ['batch' => $batch->code, 'state' => $batch->state, 'delete' => $totals,
            'files' => count($this->files($batch)), 'audit_retained' => DB::table('audit_events')->where('company_id', $batch->company_id)->count()];
    }

    public function cleanup(FarosUatBatch $batch): array
    {
        return $this->runtime->exclusive(fn () => $this->cleanupOwned($batch));
    }

    private function cleanupOwned(FarosUatBatch $batch): array
    {
        $this->runtime->guard();
        $batch->refresh();
        $plan = $this->plan($batch);
        if ($batch->state === 'cleaned') {
            return $plan;
        }
        if (DB::table('jobs')->exists()) {
            throw new LogicException('Drain the jobs in the isolated E2E schema before cleanup. The UAT runner normally uses synchronous jobs.');
        }
        if ($batch->state !== 'files_pending') {
            DB::transaction(function () use ($batch) {
                $owned = array_diff_key($this->owned($batch), array_flip(self::PRESERVED));
                $batch->update(['state' => 'cleaning']);
                $manifest = [];
                foreach ($owned as $table => $rows) {
                    foreach ($rows as $row) {
                        $manifest[] = ['batch_id' => $batch->id, 'table_name' => $table, 'row_hash' => hash('sha256', implode('|', $row['key']))];
                    }
                }
                foreach (array_chunk($manifest, 200) as $chunk) {
                    DB::table('faros_uat_cleanup_rows')->insert($chunk);
                }
                while ($owned !== []) {
                    $oldCount = array_sum(array_map('count', $owned));
                    foreach ($owned as $table => $rows) {
                        foreach ($rows as $key => $row) {
                            try {
                                DB::table($table)->where($row['key'])->delete();
                                unset($owned[$table][$key]);
                            } catch (QueryException $error) {
                                if (! in_array((int) ($error->errorInfo[1] ?? 0), [1217, 1451], true)) {
                                    throw $error;
                                }
                            }
                        }
                        if ($owned[$table] === []) {
                            unset($owned[$table]);
                        }
                    }
                    if (array_sum(array_map('count', $owned)) === $oldCount) {
                        throw new LogicException('An external dependency prevents safe cleanup. No database deletion was committed.');
                    }
                }
                DB::table('users')->whereIn('id', array_values($batch->actors ?? []))->update(['is_active' => false]);
                DB::table('companies')->where('id', $batch->company_id)->update(['is_active' => false]);
                DB::table('faros_uat_cleanup_rows')->where('batch_id', $batch->id)->delete();
                $batch->update(['state' => 'files_pending']);
                app(AuditTrailService::class)->append('uat', 'uat.batch_data_removed', 'faros_uat_batch', $batch->id,
                    companyId: $batch->company_id, after: ['status' => 'files_pending', 'environment' => 'Testing', 'entity_ids' => [$batch->code]]);
            });
        }
        $this->files($batch);
        $path = $this->runtime->root($batch);
        if (is_dir($path) && ! File::deleteDirectory($path)) {
            throw new LogicException('Database cleanup committed. Run cleanup again to finish removing owned files.');
        }
        $batch->update(['state' => 'cleaned']);

        return $plan;
    }

    private function owned(FarosUatBatch $batch): array
    {
        $tables = array_column(Schema::getTables(), 'name');
        sort($tables);
        $owned = $seenMetadata = [];
        $record = function (string $table, Builder $query) use (&$owned, &$seenMetadata, $batch): bool {
            $primary = $seenMetadata[$table] ??= collect(Schema::getIndexes($table))->firstWhere('primary', true)['columns'] ?? [];
            if ($primary === []) {
                if ($query->exists()) {
                    throw new LogicException("Unkeyed rows in {$table} prevent safe cleanup.");
                }

                return false;
            }
            $added = false;
            foreach ($query->get() as $raw) {
                $row = (array) $raw;
                if (isset($row['company_id']) && (int) $row['company_id'] !== $batch->company_id
                    || isset($row['environment']) && $row['environment'] !== 'Testing') {
                    throw new LogicException("A related row in {$table} is outside the batch.");
                }
                foreach (['member_company_ids', 'company_ids'] as $scope) {
                    if (! empty($row[$scope])) {
                        $members = json_decode($row[$scope], true, flags: JSON_THROW_ON_ERROR);
                        if (array_diff($members, [$batch->company_id])) {
                            throw new LogicException("A consolidated row in {$table} is outside the batch.");
                        }
                    }
                }
                $key = array_intersect_key($row, array_flip($primary));
                $fingerprint = json_encode($key, JSON_THROW_ON_ERROR);
                if (! isset($owned[$table][$fingerprint])) {
                    $owned[$table][$fingerprint] = ['key' => $key, 'row' => $row];
                    $added = true;
                }
            }

            return $added;
        };
        $record('companies', DB::table('companies')->where('id', $batch->company_id));
        $record('users', DB::table('users')->whereIn('id', array_values($batch->actors ?? [])));
        $record('banks', DB::table('banks')->where('id', $batch->bank_id));
        $relations = [];
        foreach (array_diff($tables, self::PRESERVED) as $table) {
            $columns = Schema::getColumnListing($table);
            foreach (['company_id' => $batch->company_id, 'sap_data_source_id' => $batch->source_id] as $column => $id) {
                if ($id !== null && in_array($column, $columns, true)) {
                    $record($table, DB::table($table)->where($column, $id));
                }
            }
            foreach (Schema::getForeignKeys($table) as $foreignKey) {
                if ($foreignKey['foreign_schema'] !== UatRuntime::DATABASE) {
                    continue;
                }
                $relations[] = [$table, $foreignKey];
            }
        }
        do {
            $found = false;
            foreach ($relations as [$table, $relation]) {
                $parents = $owned[$relation['foreign_table']] ?? [];
                if ($parents === []) {
                    continue;
                }
                $query = DB::table($table);
                if (count($relation['columns']) === 1) {
                    $query->whereIn($relation['columns'][0], array_column(array_column($parents, 'row'), $relation['foreign_columns'][0]));
                } else {
                    $query->where(function ($outer) use ($parents, $relation) {
                        foreach ($parents as $target) {
                            $outer->orWhere(array_combine($relation['columns'], array_map(
                                fn ($column) => $target['row'][$column], $relation['foreign_columns'],
                            )));
                        }
                    });
                }
                $found = $record($table, $query) || $found;
            }
        } while ($found);

        return $owned;
    }

    private function files(FarosUatBatch $batch): array
    {
        $absolute = $this->runtime->root($batch);
        if (! file_exists($absolute) && ! is_link($absolute)) {
            return [];
        }
        $normalize = fn (string $path) => strtolower(rtrim(str_replace('\\', '/', $path), '/'));
        $parent = realpath(dirname($absolute));
        $root = realpath($absolute);
        $private = realpath(storage_path('app/private'));
        if (! $parent || ! $root || ! $private || is_link($absolute)
            || $normalize($parent) !== $normalize($private).'/faros-e2e-batches'
            || $normalize($root) !== $normalize($parent).'/'.$batch->id || ! is_dir($root)) {
            throw new LogicException('The batch storage path is outside the registered area.');
        }
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $item) {
            $resolved = $item->getRealPath();
            if ($item->isLink() || ! $resolved || ! str_starts_with($normalize($resolved), $normalize($root).'/')) {
                throw new LogicException('Batch storage contains a link outside its owned location.');
            }
            if ($item->isFile()) {
                $files[] = $resolved;
            }
        }

        return $files;
    }
}
