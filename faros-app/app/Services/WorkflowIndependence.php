<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\User;

/** Separation of duties for current actions and signed proof for historical exceptions. */
class WorkflowIndependence
{
    public function overlaps(User $actor, array $otherActors): bool
    {
        return in_array($actor->id, $otherActors, true);
    }

    /** Historical proof survives disabling the setting; it never grants a new action. */
    public function recordedApproval(string $environment, int $companyId, string $id, int $version, int $maker, int $reviewer, int $approver): bool
    {
        if ($environment !== 'Testing') {
            return false;
        }
        $required = [];
        if ($maker === $reviewer) {
            $required[] = [$reviewer, 'reviewed', $version - 1];
        }
        if (in_array($approver, [$maker, $reviewer], true)) {
            $required[] = [$approver, 'approved', $version];
        }
        foreach ($required as [$actor, $stage, $v]) {
            $events = AuditEvent::where('action', 'testing.workflow_exception_used')->where('entity_type', 'workflow')->where('entity_id', $id)->where('actor_id', $actor)->where('company_id', $companyId)->where('after_data->status', $stage)->where('after_data->version', $v)->get();
            if (! $events->contains(fn ($e) => ($e->after_data['environment'] ?? null) === 'Testing' && app(AuditTrailService::class)->authenticate($e->id))) {
                return false;
            }
        }

        return count($required) > 0;
    }
}
