<?php

namespace App\Models\Builders;

use App\Services\Reconciliation\AnalysisResultRecords;
use App\Services\Reconciliation\BankCandidateRecords;
use Illuminate\Database\Eloquent\Builder;

/** Explicit run queries expand immutable references; identity-only lookups keep their original owner. */
class DocumentResultBuilder extends Builder
{
    private bool $logical = false;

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
