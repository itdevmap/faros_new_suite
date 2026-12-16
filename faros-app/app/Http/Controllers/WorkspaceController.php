<?php

namespace App\Http\Controllers;

use App\Support\ApPreview;
use App\Support\ArPreview;
use App\Support\DashboardPage;
use App\Support\FinancialPage;
use App\Support\PremiumPreview;
use App\Support\StatementPage;
use App\Support\StatementPreview;
use App\Support\WorkingCapitalPreview;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WorkspaceController extends Controller
{
    public function dashboard(Request $request, PremiumPreview $presentation): View|\Illuminate\Http\Response
    {
        $mode = $request->query('mode');
        abort_unless($mode === null || in_array($mode, ['preview', 'operational'], true), 404);
        if ($mode === 'operational' || app()->environment('production')) {
            if (config('v2.command_center') && $request->query('monitoring') !== '0' && app(\App\Services\AccessControl::class)->companyIds($request->user(), 'bank.match.view')) {
                return app(BankMatchingController::class)->center($request, config('faros.modules.bank'), 'Command Center', true);
            }
            return app(ManagementReportController::class)->page($request);
        }
        if ($request->boolean('details') || $request->filled('tab') && $request->query('tab') !== 'Ringkasan') {
            $tab = $request->validate(['tab' => ['nullable', \Illuminate\Validation\Rule::in(\App\Services\Reporting\ManagementReports::TABS)]])['tab'] ?? 'Ringkasan';

            return view(\App\Support\ManagementPage::VIEW, app(\App\Support\ManagementPage::class)->fixture($tab));
        }
        $preview = $presentation->data();
        $dashboardPage = app(DashboardPage::class)->fixture($preview);
        $dashboardWorkspace = true;
        $error = null;
        $analysis = null;

        return view(DashboardPage::VIEW, compact('dashboardPage', 'dashboardWorkspace', 'preview', 'error', 'analysis'));

    }

    public function show(Request $request, string $module, PremiumPreview $presentation, StatementPreview $statements, ArPreview $receivables, ApPreview $payables, WorkingCapitalPreview $capital): View|\Illuminate\Http\Response
    {
        $definition = config('faros.modules.'.$module);
        abort_unless(is_array($definition), 404);
        $tab = $request->query('tab', $definition['tabs'][0]);
        if($module==='ar'&&config('v2.ar_workspace')&&($request->query('mode')==='operational'||app()->environment('production'))){
            $definition['tabs']=\App\Services\Reconciliation\ArWorkspace::TABS;
            $tab=\App\Services\Reconciliation\ArWorkspace::ALIASES[$request->query('tab','Dashboard AR')]??$request->query('tab','Dashboard AR');
        }
        if($module==='ap'&&config('v2.ap_workspace')&&($request->query('mode')==='operational'||app()->environment('production'))){
            $definition['tabs']=\App\Services\Reconciliation\ApWorkspace::TABS;
            $tab=$request->filled('holding_case_id')?'Pembayaran Holding':(\App\Services\Reconciliation\ApWorkspace::ALIASES[$request->query('tab','Dashboard AP')]??$request->query('tab','Dashboard AP'));
        }
        if ($module === 'working-capital' && is_string($tab) && in_array($tab, ['Rencana AR', 'Rencana AP', 'Forecast'], true)) {
            if ($tab !== 'Forecast' && ! $request->filled('invoice_module')) {
                $request->query->set('invoice_module', $tab === 'Rencana AR' ? 'ar' : 'ap');
            }
            $tab = 'Budget Mingguan';
            $request->query->set('tab', $tab);
        }
        if ($module === 'administration' && is_string($tab)) {
            $tab = ['Roles & Permissions' => 'Roles', 'Approval Workflow' => 'Approval Matrix'][$tab] ?? $tab;
        }
        abort_unless(is_string($tab) && in_array($tab, $definition['tabs'], true), 404);

        $mode = $request->query('mode');
        abort_unless($mode === null || in_array($mode, ['preview', 'operational'], true), 404);
        if ($mode === 'operational' && ! in_array($module, ['statements', 'bank', 'ar', 'ap', 'working-capital'], true)) {
            abort(404);
        }
        if ($module === 'working-capital' && ($mode === 'operational' || app()->environment('production'))) {
            return app(WorkingCapitalController::class)->page($request, $definition, $tab);
        }
        if($module==='ar'&&config('v2.ar_workspace')&&($mode==='operational'||app()->environment('production'))){return app(ArWorkspaceController::class)->page($request,$definition,$tab);}
        if($module==='ap'&&config('v2.ap_workspace')&&($mode==='operational'||app()->environment('production'))){return app(ApWorkspaceController::class)->page($request,$definition,$tab);}
        if (in_array($module, ['ar', 'ap'], true) && ($mode === 'operational' || app()->environment('production'))) {
            return app(DocumentReconciliationController::class)->page($request, $definition, $tab, $module);
        }
        if ($module === 'bank' && ($mode === 'operational' || app()->environment('production'))) {
            return app(BankReconciliationController::class)->page($request, $definition, $tab);
        }
        if ($module === 'statements' && ($mode === 'operational' || app()->environment('production'))) {
            return app(IntakeController::class)->page($request, $definition, $tab);
        }

        if ($module === 'sap') {
            return app(SapController::class)->page($request, $definition, $tab);
        }

        if ($module === 'administration') {
            return app(AdministrationController::class)->page($request, $definition, $tab);
        }

        if ($module === 'statements') {
            return view(StatementPage::VIEW, app(StatementPage::class)->fixture($definition, $tab, $presentation->data(), $statements->data()));
        }

        if ($module === 'bank') {
            $provider = app(FinancialPage::class);

            return view($provider->view($module), $provider->fixture($module, $definition, $tab, $presentation->data()));
        }

        if (in_array($module, ['ar', 'ap'], true)) {
            $provider = app(FinancialPage::class);

            return view($provider->view($module), $provider->fixture($module, $definition, $tab, $presentation->data()));
        }

        if ($module === 'working-capital') {
            $provider = app(FinancialPage::class);

            return view($provider->view($module), $provider->fixture($module, $definition, $tab, $presentation->data()));
        }

        abort(404);
    }
}
