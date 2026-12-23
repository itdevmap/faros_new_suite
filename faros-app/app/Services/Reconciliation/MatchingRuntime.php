<?php

namespace App\Services\Reconciliation;

/** Independent bank matching capacity; document analysis keeps its existing worker. */
class MatchingRuntime extends ReconciliationRuntime
{
    public function path(): string
    {
        return parent::path().'-matching';
    }

    public function queues(): array
    {
        return [config('v2.matching_queue', 'bank_matching')];
    }

    public function worker(): array
    {
        return array_replace(parent::worker(), ['queues' => $this->queues()]);
    }
}
