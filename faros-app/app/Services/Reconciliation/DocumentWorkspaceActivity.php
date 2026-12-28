<?php

namespace App\Services\Reconciliation;

use App\Models\AuditEvent;
use App\Services\AuditReadIndex;
use App\Services\AuditTrailService;
use DomainException;
use Illuminate\Database\Eloquent\Collection as ModelCollection;
use Illuminate\Support\Collection;

/** Same five signed activities, with each parent scope pushed into its own indexed lookup. */
class DocumentWorkspaceActivity
{
    public function read(string $module, Collection $sources): ModelCollection
    {
        if (! in_array($module, ['ar', 'ap'], true)) {
            throw new DomainException('DOCUMENT_ACTIVITY_MODULE');
        }
        $ids = collect();
        foreach (['analysis_run', 'exception_task', 'allocation_claim'] as $kind) {
            $class = 'App\\Models\\'.ucfirst($module).str_replace(' ', '', ucwords(str_replace('_', ' ', $kind)));
            $parents = $class::select('id')->whereIn('sap_data_source_id', $sources->pluck('id'));
            $query = AuditEvent::query()->where('module', $module)->whereIn('company_id', $sources->pluck('company_id'))
                ->where('entity_type', $module.'_'.$kind)->whereIn('entity_id', $parents);
            $rows = app(AuditReadIndex::class)->prefer($query, 'audit_entity_action_sequence')
                ->orderByDesc('sequence')->limit(5)->get(['id', 'sequence']);
            $ids = $ids->merge($rows->pluck('id'));
        }
        // A global top five can only contain members of a branch's top five.
        $events = AuditEvent::whereIn('id', $ids->unique()->values())->orderByDesc('sequence')->limit(5)->get();
        foreach ($events as $event) {
            if (! app(AuditTrailService::class)->authenticateRecord($event->getRawOriginal())) {
                throw new DomainException(strtoupper($module).'_ACTIVITY_INTEGRITY');
            }
        }

        return $events;
    }
}
