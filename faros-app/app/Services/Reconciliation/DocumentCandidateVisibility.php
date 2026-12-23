<?php

namespace App\Services\Reconciliation;

use App\Models\ApDocumentResult;
use App\Models\ArDocumentResult;

/** Retired suggestions stay in historical evidence, never in active workspace data. */
class DocumentCandidateVisibility
{
    public function document(ArAnalysis|ApAnalysis $analysis, ArDocumentResult|ApDocumentResult $row): array
    {
        // Always authenticate the full original first. This display change must
        // not invalidate analysis code versions or recalculate financial facts.
        $payload = $analysis->document($row);
        $payload['recommendations'] = [];
        $payload['score'] = null;

        return $payload;
    }
}
