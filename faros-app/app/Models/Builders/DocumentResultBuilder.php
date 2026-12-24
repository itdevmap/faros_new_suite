<?php

namespace App\Models\Builders;

use App\Services\Reconciliation\AnalysisResultRecords;
use App\Services\Reconciliation\BankCandidateRecords;
use App\Services\Reconciliation\BoundedEvidenceQuery;
use Illuminate\Database\Eloquent\Builder;

/** Explicit run queries expand immutable references; identity-only lookups keep their original owner. */
class DocumentResultBuilder extends Builder
{
    private bool $logical = false;

    private mixed $boundedFrom = null;

    public function applyScopes()
    {
        $builder = parent::applyScopes();
        if (! $builder->logical) {
            return $builder;
        }
        $table = $builder->model->getTable();
        $bank = $table === 'bank_match_candidates';
        $module = substr($table, 0, 2);
        $field = $bank ? 'bank_match_result_id' : $module.'_analysis_run_id';
        $view = ($bank ? 'bank_logical_match_candidates' : $module.'_logical_document_results').' as '.$table;
        $query = $builder->query;
        if ($query->from !== $view && $query->from !== $builder->boundedFrom) {
            return $builder;
        }
        // Re-evaluate the complete predicate every time: a later OR must never
        // inherit a parent restriction from an earlier count/get on this builder.
        $query->from($view)->setBindings([], 'from');
        $builder->boundedFrom = null;
        $ids = null;
        foreach ($query->wheres ?? [] as $where) {
            if (($where['boolean'] ?? 'and') !== 'and'
                || (($where['type'] ?? '') === 'Raw' && preg_match('/\bor\b/i', (string) $where['sql']))) {
                return $builder;
            }
            if (! in_array($where['column'] ?? null, [$field, $table.'.'.$field], true)) {
                continue;
            }
            if (($where['type'] ?? '') === 'Basic' && ($where['operator'] ?? '') === '=' && is_string($where['value'])) {
                $ids ??= [$where['value']];
            } elseif (($where['type'] ?? '') === 'In' && is_array($where['values'])) {
                $ids ??= $where['values'];
            }
        }
        if ($ids === null || count($ids) > 1000 || array_filter($ids, fn ($id) => ! is_string($id))) {
            return $builder;
        }
        $reader = app(BoundedEvidenceQuery::class);
        $bounded = $bank ? $reader->candidates($ids) : $reader->documents($module, $ids);
        $query->fromSub($bounded, $table);
        $builder->boundedFrom = $query->from;

        return $builder;
    }

    private function expand($column): void
    {
        $module = substr($this->model->getTable(), 0, 2);
        $bank = $this->model->getTable() === 'bank_match_candidates';
        $field = $bank ? 'bank_match_result_id' : $module.'_analysis_run_id';
        if (is_string($column) && in_array($column, [$field, $this->model->getTable().'.'.$field], true)
            && ! $this->logical && ($bank ? app(BankCandidateRecords::class)->ready() : app(AnalysisResultRecords::class)->ready())) {
            $this->query->from(($bank ? 'bank_logical_match_candidates' : $module.'_logical_document_results').' as '.$this->model->getTable());
            $this->logical = true;
        }
        if (is_array($column)) {
            foreach (array_keys($column) as $key) {
                $this->expand($key);
            }
        }
    }

    public function where($column, $operator = null, $value = null, $boolean = 'and')
    {
        $this->expand($column);

        return parent::where(...func_get_args());
    }

    public function whereIn($column, $values, $boolean = 'and', $not = false)
    {
        $this->expand($column);
        $this->query->whereIn($column, $values, $boolean, $not);

        return $this;
    }

    public function get($columns = ['*'])
    {
        $selected = $this->query->columns ?? (array) $columns;
        $field = substr($this->model->getTable(), 0, 2).'_analysis_run_id';
        if ($this->logical && (in_array($field, $selected, true) || in_array($this->model->getTable().'.'.$field, $selected, true))) {
            if ($this->query->columns === null) {
                $this->query->select($columns);
            }
            $this->query->addSelect($this->model->getTable().'.origin_run_id');
        }

        return parent::get($columns);
    }
}
