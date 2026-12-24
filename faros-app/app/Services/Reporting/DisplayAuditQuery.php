<?php

namespace App\Services\Reporting;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
        // The normal company/date index requires a clustered audit row read.
        // This installed covering index contains every field in this branch.
        if (DB::getDriverName() === 'mysql'
            && Schema::hasIndex('audit_events', 'v2_audit_action_sequence_company')) {
            $company->useIndex('v2_audit_action_sequence_company');
        }
        $explicit = $this->actions()->whereIn('entity_id', $entities)->select('sequence');
        $related = $this->actions()->whereIn('entity_id', $entitySet)->select('sequence');

        return DB::query()->fromSub($company->union($explicit)->union($related), 'audit_events');
    }
}
