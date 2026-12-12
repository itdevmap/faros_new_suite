<?php

namespace App\Http\Controllers;

use App\Services\Sap\SapLocalCurrency;
use App\Models\Company;
use App\Models\ManagementReport;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Reporting\ManagementReports;
use App\Support\DashboardPage;
use App\Support\OperationalDashboard;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

class ManagementReportController extends Controller
{
    public function page(Request $r, ?string $report = null)
    {
        $svc = app(ManagementReports::class);
        $ids = app(AccessControl::class)->companyIds($r->user(), 'reports.view');
        if (! $ids) {
            app(AccessControl::class)->authorize($r->user(), 'reports.view');
        }$tab = $r->validate(['tab' => ['nullable', Rule::in(ManagementReports::TABS)], 'rows_page' => ['nullable', 'integer', 'min:1', 'max:1000'], 'history_page' => ['nullable', 'integer', 'min:1', 'max:1000']])['tab'] ?? 'Ringkasan';
        // Authenticate full source evidence even during a cold projection build.
        // This budget belongs only to the read-only overview, never a finance POST.
        if (PHP_SAPI !== 'cli' && $r->isMethod('GET') && !$report && $tab === 'Ringkasan' && !$r->boolean('details')) {
            set_time_limit(60);
        }
        $companies = Company::whereIn('id', $ids)->orderBy('company_code')->get();
        $error = null;
        $analysis = null;
        $input = array_replace(['company_ids' => $ids, 'environment' => config('faros.data_partition'), 'currency' => 'IDR', 'period_start' => CarbonImmutable::now('Asia/Jakarta')->startOfMonth()->toDateString(), 'cutoff' => now('Asia/Jakarta')->toDateString(), 'sla_hours' => 48, 'ar_control' => null, 'ap_control' => null], $r->only('company_ids', 'environment', 'source_id', 'currency', 'period_start', 'cutoff', 'ar_control', 'ap_control', 'sla_hours'));
        $selectedSource = $r->attributes->get('faros.context')['source_id'] ?? null;
        if (! $report && ! $r->filled('currency') && $selectedSource) {
            $input['currency'] = app(SapLocalCurrency::class)->resolve((int) $selectedSource) ?? $input['currency'];
        }
        if (! $report && ! $r->filled('period_start') && $r->filled('cutoff')) {
            $cutoff = $r->validate(['cutoff' => 'required|date_format:Y-m-d'])['cutoff'];
            $input['period_start'] = CarbonImmutable::parse($cutoff)->startOfMonth()->toDateString();
        }
        try {
            if ($report) {
                $analysis = $svc->open($r->user(), $report);
                $input = $analysis['parameters'];
            } else {
                $input = $svc->parameters($r->user(), $input);
                $source=$r->validate(['source_id'=>'nullable|integer|min:1'])['source_id']??null;
                if($source)$input['source_id']=(int)$source;
                if(!$r->filled('cutoff')&&!$r->filled('period_start')&&(config('v2.ar_workspace')||config('v2.ap_workspace'))){
                    $default=app(\App\Services\Reconciliation\DashboardDocumentPortfolio::class)->defaultCutoff($r->user(),$input);
                    if($default){$input['cutoff']=$default;$input['period_start']=CarbonImmutable::parse($default)->startOfMonth()->toDateString();}
                }
                $analysis = $svc->calculate($r->user(), $input);
            }
        } catch (DomainException $e) {
            $svc->rejected($r->user(), 'REPORT_CALCULATION_REFUSED');
            $error = 'Laporan belum dapat dihitung: '.$e->getMessage().'. Periksa sumber dan hak akses terkait.';
        }
        $historyIds = $ids;
        foreach (['bank.match.view', 'bank.statement.view', 'ar.view', 'ap.view'] as $right) {
            $historyIds = array_values(array_intersect($historyIds, app(AccessControl::class)->companyIds($r->user(), $right)));
        }
        $history = ManagementReport::whereRaw('JSON_CONTAINS(?, member_company_ids)', [json_encode(array_map('intval', $historyIds))])->where('environment', $input['environment'])->where('currency_code', $input['currency'])->orderByDesc('captured_at')->orderByDesc('id')->paginate(10, ['id', 'creator_id', 'captured_at', 'cutoff', 'currency_code'], 'history_page')->withQueryString();
        $data = match ($tab) {
            'Bank' => $analysis['banks'] ?? [],'AR' => array_values(array_filter($analysis['documents'] ?? [], fn ($d) => $d['module'] === 'ar')),'AP' => array_values(array_filter($analysis['documents'] ?? [], fn ($d) => $d['module'] === 'ap')),'Exceptions' => $analysis['exceptions'] ?? [],'SLA' => $analysis['sla'] ?? [],default => $analysis['companies'] ?? []
        };
        $page = (int) $r->query('rows_page', 1);
        $rows = new LengthAwarePaginator(array_slice($data, ($page - 1) * 15, 15), count($data), 15, $page, ['path' => $r->url(), 'query' => $r->query(), 'pageName' => 'rows_page']);
        $canExport = $analysis !== null;
        foreach ($analysis['access_company_ids'] ?? [] as $id) {
            if (! app(AccessControl::class)->allows($r->user(), 'reports.export', (int) $id)) {
                $canExport = false;
            }
        }
        $managementWorkspace = true;
        $operational = true;
        $preview = ['company' => 'Sesuai hak akses', 'as_of' => now('Asia/Jakarta')->toDateString()];
        app(AuditTrailService::class)->append('reports', 'reports.viewed', 'management_workspace', null, $r->user()->id, after: ['environment' => $input['environment'], 'counts' => ['companies' => count($analysis['companies'] ?? [])]]);

        if (! $report && $tab === 'Ringkasan' && ! $r->boolean('details')) {
            $dashboardWorkspace = true;
            $dashboard = app(OperationalDashboard::class)->build($r->user(), $analysis, $input);

            $dashboardPage = app(DashboardPage::class)->operational($dashboard, $input);

            return view(DashboardPage::VIEW, compact('dashboardPage', 'dashboard', 'dashboardWorkspace', 'tab', 'companies', 'input', 'error', 'analysis', 'history', 'rows', 'canExport', 'report', 'managementWorkspace', 'operational', 'preview'));
        }

        return view(\App\Support\ManagementPage::VIEW, compact('tab', 'companies', 'input', 'error', 'analysis', 'history', 'rows', 'canExport', 'report', 'managementWorkspace', 'operational', 'preview'));
    }

    public function capture(Request $r)
    {
        try {
            $saved = app(ManagementReports::class)->capture($r->user(), $r->only('company_ids', 'environment', 'source_id', 'currency', 'period_start', 'cutoff', 'ar_control', 'ap_control', 'sla_hours'), (string) $r->input('request_key'));

            return redirect()->route('management.show', $saved->id)->with('status', 'Snapshot laporan tersimpan. Capture bukan approval closing.');
        } catch (DomainException $e) {
            return redirect()->route('dashboard', ['mode' => 'operational'])->with('report_error', 'Snapshot ditolak: '.$e->getMessage());
        }
    }

    public function show(Request $r, string $report)
    {
        return $this->page($r, $report);
    }

    public function export(Request $r, string $report)
    {
        $svc = app(ManagementReports::class);
        $p = $svc->open($r->user(), $report, 'reports.export');

        return response($svc->csv($p), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="faros-management-'.$report.'.csv"', 'Cache-Control' => 'private, no-store']);
    }
}
