<?php

namespace App\Services\Reporting;

use App\Services\AuditReadIndex;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Identity sets for UI invalidation; original financial proof verification remains authoritative. */
class DisplayAuditQuery
{
    public function actions(): Builder
    {
        return DB::table('audit_events')->where(function ($query) {
            foreach (['recon.', 'cash.', 'statement.', 'parse.', 'scan.', 'import.', 'intake.', 'matching.', 'ar.', 'ap.', 'bank.gl_opening_', 'approval.', 'testing.workflow_exception_used'] as $prefix) {
                $query->orWhere('action', 'like', $prefix.'%');
            }
        })->where('action', 'not like', '%viewed')->whereNotIn('action', ['ar.analysis_started', 'ap.analysis_started']);
    }

    public function sequences(array $companies, array $entities, Builder $entitySet): Builder
    {
        // Each branch needs only fields covered by its existing audit index.
        // UNION (distinct) counts a proof once even if it matches several scopes.
        $company = $this->actions()->where(fn ($q) => $q->whereIn('company_id', $companies)->orWhereNull('company_id'))->select('sequence');
        app(AuditReadIndex::class)->prefer($company, 'audit_company_action_sequence');
        $explicit = $this->actions()->whereIn('entity_id', $entities)->select('sequence');
        $related = $this->actions()->whereIn('entity_id', $entitySet)->select('sequence');

        return DB::query()->fromSub($company->union($explicit)->union($related), 'audit_events');
    }
}
