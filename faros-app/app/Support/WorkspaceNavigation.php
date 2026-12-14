<?php

namespace App\Support;

use App\Http\Controllers\AdministrationController;
use App\Http\Controllers\MasterDataController;
use App\Services\AccessControl;
use App\Services\Intake\CreditCardDocuments;
use App\Services\Reporting\ReportRegistry;
use Illuminate\Http\Request;

class WorkspaceNavigation
{
    public function groups(Request $request, ?string $module, bool $operational, bool $reportCenter): array
    {
        $user = $request->user();
        $access = app(AccessControl::class);
        $cards = (bool) $access->companyIds($user, CreditCardDocuments::VIEW);
        $intake = $access->allows($user, 'admin.companies') || $access->allows($user, 'admin.email')
            || $access->allows($user, 'bank.statement.view') || $access->companyIds($user, 'bank.statement.view') || $cards;
        $active = $this->active($request, $module, $reportCenter);
        $canView = fn (string $permission) => $access->allows($user, $permission) || $access->companyIds($user, $permission);
        $workspace = fn (string $key) => route('workspace.show', ['module' => $key]
            + ($operational && in_array($key, ['statements', 'bank', 'ar', 'ap', 'working-capital'], true) ? ['mode' => 'operational'] : []));
        $items = [
            'dashboard' => ['Dashboard', 'home', route('dashboard', $operational ? ['mode' => 'operational'] : []), true],
            'bank' => [config('faros.modules.bank.label'), 'bank', $workspace('bank'), $canView('bank.match.view')],
            'ar' => [config('faros.modules.ar.label'), 'users', $workspace('ar'), $canView('ar.view')],
            'ap' => [config('faros.modules.ap.label'), 'coins', $workspace('ap'), $canView('ap.view')],
            'statements' => [config('faros.modules.statements.label'), 'statement', $workspace('statements'), (bool) $intake],
            'working-capital' => ['Working Capital & Budget Mingguan', 'chart', $workspace('working-capital'), $canView('working_capital.view')],
            'reports' => ['Laporan', 'chart', route('reports.index'), (bool) app(ReportRegistry::class)->available($user)],
            'sap' => [config('faros.modules.sap.label'), 'sync', $workspace('sap'), $canView('sap.view')],
            'administration' => ['Otorisasi & Audit', 'shield', $workspace('administration'), (bool) app(AdministrationController::class)->allowedTabs($user)],
            'master-data' => [config('faros.modules.master-data.label'), config('faros.modules.master-data.icon'), $workspace('master-data'), (bool) MasterDataController::allowedTabs($user)],
            'dashboard-bank' => ['Konsolidasi Saldo Bank', 'bank', route('dashboard.bank-consolidation'),
                app(\App\Services\Reporting\BankBalanceConsolidation::class)->allowed($user)],
        ];

        $groups = [];
        foreach (config('faros.navigation') as $key => $group) {
            $links = [];
            foreach ($group['items'] as $item) {
                [$label, $icon, $url, $allowed] = $items[$item];
                if ($allowed) {
                    $links[] = ['key' => $item, 'label' => $label, 'icon' => $icon, 'url' => $url, 'active' => $active === $item];
                }
            }
            if ($links) {
                $groups[$key] = ['label' => $group['label'], 'links' => $links];
            }
        }

        return $groups;
    }

    private function active(Request $request, ?string $module, bool $reportCenter): ?string
    {
        if ($reportCenter || $request->routeIs('reports.*')) {
            return 'reports';
        }
        if ($request->routeIs('dashboard.bank-consolidation')) {
            return 'dashboard-bank';
        }
        if ($request->routeIs('dashboard', 'management.*')) {
            return 'dashboard';
        }

        return match (true) {
            $request->routeIs('ar.*') => 'ar',
            $request->routeIs('ap.*', 'holding.*') => 'ap',
            $request->routeIs('bank.*') => 'bank',
            $request->routeIs('card-document.*', 'gmail.*') => 'statements',
            $request->routeIs('capital.*') => 'working-capital',
            $request->routeIs('master.*') => 'master-data',
            $request->routeIs('sap.*') => 'sap',
            $request->routeIs('control.*') => 'administration',
            default => $module,
        };
    }
}
