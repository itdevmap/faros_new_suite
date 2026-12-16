<?php

namespace App\Services\Reconciliation;

use Illuminate\Database\Eloquent\Builder;

class InvoiceWorkspaceSearch
{
    /** The query is restricted to the analysis runs already verified by the workspace. */
    public function apply(Builder $query, ArAnalysis|ApAnalysis $analysis, ?string $search): void
    {
        $search = trim($search ?? '');
        if ($search === '') {
            return;
        }

        $exact = $analysis->searchHash($search);
        $terms = preg_split('/\s+/u', mb_strtoupper($search), -1, PREG_SPLIT_NO_EMPTY) ?: [mb_strtoupper($search)];
        $ids = [];
        $table = $query->getModel()->getTable();
        foreach ((clone $query)->select($table.'.*')->lazyById(200) as $row) {
            if (in_array($exact, $row->search_tokens, true) || $this->matches($analysis->document($row), $terms)) {
                $ids[] = $row->id;
            }
        }
        $query->whereIn($table.'.id', $ids);
    }

    private function matches(array $document, array $terms): bool
    {
        $fields = [
            $document['doc_num'], $document['card_code'], $document['card_name'],
            ...($document['references'] ?? []),
        ];
        foreach ($fields as $field) {
            if (! is_string($field) && ! is_int($field)) {
                continue;
            }
            $value = mb_strtoupper((string) $field);
            if (array_all($terms, fn (string $term) => str_contains($value, $term))) {
                return true;
            }
        }

        return false;
    }
}
