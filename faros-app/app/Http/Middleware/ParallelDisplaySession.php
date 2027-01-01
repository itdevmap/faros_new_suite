<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Read responses cannot restore an old source/session after another tab writes. */
class ParallelDisplaySession
{
    public static function supports(Request $request): bool
    {
        return $request->isMethod('GET') && $request->routeIs(
            'workspace.show', 'dashboard', 'dashboard.bank-consolidation', 'reports.*', 'management.*', 'closing.*',
            'bank.*', 'ar.*', 'ap.*', 'parsing.*', 'intake.status', 'intake.worker.status',
            'card-document.status', 'runtime.processes.status', 'sap.status', 'sap.worker.status', 'gmail.status',
        );
    }

    public function handle(Request $request, Closure $next)
    {
        // Workspace controllers first persist their date/selection preferences.
        if (! $request->routeIs('workspace.show') && self::supports($request)) {
            RecoverableStartSession::checkpointForDisplayRead($request);
        }

        return $next($request);
    }
}
