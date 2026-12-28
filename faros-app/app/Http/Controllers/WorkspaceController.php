<?php

namespace App\Http\Controllers;

use App\Services\AccessControl;
use App\Services\Reconciliation\ApWorkspace;
use App\Services\Reconciliation\ArWorkspace;
use App\Support\DashboardPage;
use App\Support\OperationalDashboard;
use App\Support\StatementPage;
use App\Support\ViewLoadBudget;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class WorkspaceController extends Controller
{
    public function dashboard(Request $request)
    {
        $access = app(AccessControl::class);
        if (! $request->filled('cutoff') && $request->filled('period_end')) {
            $request->query->set('cutoff', $request->query('period_end'));
        }
        if (! $access->companyIds($request->user(), 'reports.view') && ! $request->boolean('details')
            && ! $request->boolean('bank_difference_status')
            && ! $request->boolean('display_status')
            && ! $request->boolean('dashboard_content')
            && ! $request->anyFilled(['tab', 'cutoff', 'period_start'])) {
            $today = now('Asia/Jakarta');
            $input = ['environment' => config('faros.data_partition'), 'currency' => 'IDR',
                'cutoff' => $today->toDateString(), 'period_start' => $today->startOfMonth()->toDateString()];
            $dashboard = app(OperationalDashboard::class)->present(null, $input);
            $dashboardPage = app(DashboardPage::class)->operational($dashboard, $input);
            $dashboardWorkspace = $operational = true;
            $error = $analysis = null;

            return view(DashboardPage::VIEW, compact('dashboardPage', 'dashboardWorkspace', 'operational', 'error', 'analysis'));
        }

        return app(ManagementReportController::class)->page($request);
    }

    public function show(Request $request, string $module): View|Response|RedirectResponse
    {
        $definition = config('faros.modules.'.$module);
        abort_unless(is_array($definition), 404);
        $tab = $request->query('tab');
        abort_if($tab !== null && ! is_string($tab), 404);
        $validTabs = $definition['tabs'];

        if ($module === 'statements') {
            $tab = StatementPage::tab($tab ?? $definition['tabs'][0]);
            $validTabs = StatementPage::routes($definition);
            $definition = StatementPage::navigationFor($request->user(), $definition);
            abort_if($tab === $definition['credit_card_tab'] && ! in_array($tab, $definition['inbox_tools'], true), 403);
        } elseif ($module === 'bank' && in_array($tab, ['Command Center', 'Transfer'], true)) {
            $transfer = $tab === 'Transfer';
            $url = route('workspace.show', [
                'module' => 'bank',
                'tab' => $transfer ? 'Bank-to-GL' : 'Matching',
            ] + $request->query());

            return redirect()->to($url.($transfer ? '#bank-transfer' : ''));
        } elseif ($module === 'bank' && in_array($tab, ['Temuan', 'Isu'], true)) {
            $tab = 'Selisih & Issue';
        } elseif ($module === 'ar') {
            $tab = $tab === null ? $definition['tabs'][0] : (ArWorkspace::ALIASES[$tab] ?? $tab);
        } elseif ($module === 'ap') {
            $tab = $request->filled('holding_case_id') ? 'Pembayaran Holding'
                : ($tab === null ? $definition['tabs'][0] : (ApWorkspace::ALIASES[$tab] ?? $tab));
        } elseif ($module === 'working-capital' && in_array($tab, ['Rencana AR', 'Rencana AP', 'Forecast'], true)) {
            if ($request->boolean('legacy_workflow')) {
                $validTabs[] = $tab;
            } else {
                if ($tab !== 'Forecast' && ! $request->filled('invoice_module')) {
                    $request->query->set('invoice_module', $tab === 'Rencana AR' ? 'ar' : 'ap');
                }
                $tab = 'Budget Mingguan';
                $request->query->set('tab', $tab);
            }
        } elseif ($module === 'administration') {
            $tab = ['Roles & Permissions' => 'Roles', 'Approval Workflow' => 'Approval Matrix'][$tab ?? ''] ?? $tab;
        }
        $tab ??= $definition['tabs'][0];
        abort_unless(in_array($tab, $validTabs, true), 404);
        ViewLoadBudget::register($request, $module, $tab);
        \App\Http\WorkspacePeriod::apply($request, $module, $tab);
        if (! in_array($module, ['bank', 'ar', 'ap'], true)) {
            \App\Http\Middleware\RecoverableStartSession::checkpointForDisplayRead($request);
        }

        return match ($module) {
            'master-data' => app(MasterDataController::class)->page($request, $definition, $tab),
            'statements' => $tab === $definition['credit_card_tab']
                ? app(CreditCardDocumentController::class)->page($request, $definition, $tab)
                : app(IntakeController::class)->page($request, $definition, $tab),
            'bank' => app(BankReconciliationController::class)->page($request, $definition, $tab),
            'ar' => app(ArWorkspaceController::class)->page($request, $definition, $tab),
            'ap' => app(ApWorkspaceController::class)->page($request, $definition, $tab),
            'closing' => app(ManagementReportController::class)->closing($request),
            'working-capital' => app(WorkingCapitalController::class)->page($request, $definition, $tab),
            'sap' => app(SapController::class)->page($request, $definition, $tab),
            'administration' => app(AdministrationController::class)->page($request, $definition, $tab),
            default => abort(404),
        };
    }
}
