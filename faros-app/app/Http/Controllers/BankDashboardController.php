<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RecoverableStartSession;
use App\Services\Reporting\BankMovementDashboard;
use App\Services\Reporting\DashboardActivityPanel;
use App\Support\DashboardPage;
use DomainException;
use Illuminate\Http\Request;

class BankDashboardController extends Controller
{
    public function page(Request $request)
    {
        $flags = $request->validate(['dashboard_content' => 'sometimes|boolean', 'dashboard_activity' => 'sometimes|boolean', 'source_revision' => 'sometimes|string|max:100']);
        $reader = app(BankMovementDashboard::class);
        $input = $reader->parameters($request->user(), $request->only('company_ids', 'source_id', 'environment', 'currency', 'period_start', 'cutoff'));
        $deferred = ! $request->boolean('dashboard_content');
        if (! $deferred || $request->boolean('dashboard_activity')) {
            abort_unless(isset($flags['source_revision']) && $flags['source_revision'] === ($request->attributes->get('faros.context')['revision'] ?? ''), 409);
        }
        RecoverableStartSession::checkpointForDisplayRead($request);
        $activityUrl = route('dashboard', $input + ['dashboard_activity' => 1, 'source_revision' => $request->attributes->get('faros.context')['revision'] ?? '']);
        if ($request->boolean('dashboard_activity')) {
            $feed = app(DashboardActivityPanel::class)->read($request->user(), $input);

            return response()->view('workspace.pages.dashboard-activity', ['feed' => $feed,
                'feedRevision' => $request->attributes->get('faros.context')['revision'] ?? ''], 200, ['Cache-Control' => 'private, no-store']);
        }
        $movements = null;
        $error = null;
        if (! $deferred) {
            try {
                $movements = $reader->read($request->user(), $input);
            } catch (DomainException $exception) {
                $error = 'Data bank belum dapat ditampilkan. Persempit periode atau periksa dokumen bank yang dipilih.';
            }
        }

        return response()->view(DashboardPage::VIEW, [
            'dashboardPage' => app(DashboardPage::class)->bankMovements($movements, $input),
            'dashboardDeferred' => $deferred,
            'dashboardLoadUrl' => route('dashboard', $input + ['dashboard_content' => 1,
                'source_revision' => $request->attributes->get('faros.context')['revision'] ?? '']),
            'dashboardWorkspace' => true, 'operational' => true, 'error' => $error,
            'dashboardActivityUrl' => $activityUrl,
        ], 200, ['Cache-Control' => 'private, no-store']);
    }
}
