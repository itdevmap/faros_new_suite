<?php

namespace App\Http\Controllers;

use App\Services\Sap\SapLocalCurrency;
use App\Models\Company;
use App\Models\ManagementReport;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Reporting\ManagementReports;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

class ManagementReportController extends Controller
{
    public function closing(Request $request)
    {
        $request->query->set('tab', 'Closing Readiness');
        $request->query->set('details', '1');

        return $this->page($request);
    }

    public function findings(Request $request)
    {
        $request->query->set('details', '1');
        if (! $request->filled('tab')) {
            $request->query->set('tab', 'Exceptions');
        }

        return $this->page($request);
    }

    public function page(Request $r, ?string $report = null)
    {
        if ($report === null && $r->query('tab', 'Ringkasan') === 'Ringkasan' && ! $r->boolean('details')) {
            return app(BankDashboardController::class)->page($r);
        }
        return $this->renderPage($r, $report);
    }

    private function renderPage(Request $r, ?string $report)
    {
        $svc = app(ManagementReports::class);
        $ids = app(AccessControl::class)->companyIds($r->user(), 'reports.view');
        if (! $ids) {
            app(AccessControl::class)->authorize($r->user(), 'reports.view');
        }$tab = $r->validate(['tab' => ['nullable', Rule::in(ManagementReports::TABS)], 'rows_page' => ['nullable', 'integer', 'min:1', 'max:1000'], 'history_page' => ['nullable', 'integer', 'min:1', 'max:1000']])['tab'] ?? 'Ringkasan';
        $error = null;
        $analysis = null;
        $closing = null;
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
                if (isset($analysis['closing'])) {
                    $tab = 'Closing Readiness';
                    $closing = app(\App\Services\Reporting\MonthlyClosing::class)->fromSnapshot($analysis, $report);
                }
            } else {
                $input = $svc->parameters($r->user(), $input);
                $source=$r->validate(['source_id'=>'nullable|integer|min:1'])['source_id']??null;
                if($source)$input['source_id']=(int)$source;
                \App\Http\Middleware\RecoverableStartSession::checkpointForDisplayRead($r);
                if(!$r->filled('cutoff')&&!$r->filled('period_start')&&(config('v2.ar_workspace')||config('v2.ap_workspace'))){
                    $default=app(\App\Services\Reconciliation\DashboardDocumentPortfolio::class)->defaultCutoff($r->user(),$input);
                    if($default){$input['cutoff']=$default;$input['period_start']=CarbonImmutable::parse($default)->startOfMonth()->toDateString();}
                }
                if ($tab === 'Closing Readiness') {
                    $closing = app(\App\Services\Reporting\MonthlyClosing::class)->check($r->user(), $input);
                    $input = $closing['parameters'];
                } else {
                    $analysis = $svc->calculate($r->user(), $input);
                }
            }
        } catch (DomainException $e) {
            $svc->rejected($r->user(), 'REPORT_CALCULATION_REFUSED');
            $error = 'Laporan belum dapat dihitung: '.$e->getMessage().'. Periksa sumber dan hak akses terkait.';
        }
        $managementWorkspace = true;
        $operational = true;
        $preview = ['company' => 'Sesuai hak akses', 'as_of' => now('Asia/Jakarta')->toDateString()];
        app(AuditTrailService::class)->append('reports', 'reports.viewed', 'management_workspace', null, $r->user()->id, after: ['environment' => $input['environment'], 'counts' => ['companies' => count($analysis['companies'] ?? [])]]);

        $closingCompany = $tab === 'Closing Readiness' && $report === null
            ? ($r->attributes->get('faros.context')['company_id'] ?? null) : null;
        $companies = Company::whereIn('id', $ids)
            ->when($closingCompany !== null, fn ($query) => $query->whereKey((int) $closingCompany))
            ->orderBy('company_code')->get();
        $historyRights = app(AccessControl::class)->companyScopes($r->user(), ['bank.match.view', 'bank.statement.view', 'ar.view', 'ap.view']);
        $historyIds = array_values(array_intersect($ids, ...array_values($historyRights)));
        $history = ManagementReport::whereRaw('JSON_CONTAINS(?, member_company_ids)', [json_encode(array_map('intval', $historyIds))])->where('environment', $input['environment'])->where('currency_code', $input['currency'])->orderByDesc('captured_at')->orderByDesc('id')->paginate(10, ['id', 'creator_id', 'captured_at', 'cutoff', 'currency_code'], 'history_page')->withQueryString();
        $documentRows = $analysis['operational_findings']['documents'] ?? $analysis['documents'] ?? [];
        $data = match ($tab) {
            'Bank' => $analysis['banks'] ?? [],'AR' => array_values(array_filter($documentRows, fn ($d) => $d['module'] === 'ar')),'AP' => array_values(array_filter($documentRows, fn ($d) => $d['module'] === 'ap')),'Exceptions' => $analysis['operational_findings']['exceptions'] ?? \App\Support\ManagementPage::actionable($analysis['exceptions'] ?? []),'SLA' => $analysis['sla'] ?? [],default => $analysis['companies'] ?? []
        };
        $page = (int) $r->query('rows_page', 1);
        $rows = new LengthAwarePaginator(array_slice($data, ($page - 1) * 15, 15), count($data), 15, $page, ['path' => $r->url(), 'query' => $r->query(), 'pageName' => 'rows_page']);
        $canExport = $analysis !== null;
        foreach ($analysis['access_company_ids'] ?? [] as $id) {
            if (! app(AccessControl::class)->allows($r->user(), 'reports.export', (int) $id)) {
                $canExport = false;
            }
        }

        $closingView = $tab === 'Closing Readiness' && (!$report || isset($analysis['closing']));
        $workspaceModule = $closingView ? 'closing' : null;
        $pageView = $closingView ? \App\Support\MonthlyClosingPage::VIEW : \App\Support\ManagementPage::VIEW;

        return view($pageView, compact('tab', 'companies', 'input', 'error', 'analysis', 'history', 'rows', 'canExport', 'report', 'managementWorkspace', 'operational', 'preview', 'closing', 'workspaceModule'));
    }

    public function closePeriod(Request $request)
    {
        $data = $request->validate(['company_ids' => 'required|array|size:1', 'company_ids.*' => 'required|integer|min:1',
            'environment' => 'required|in:Testing,Production', 'currency' => 'required|regex:/^[A-Z]{3}$/D',
            'period_start' => 'required|date_format:Y-m-d', 'cutoff' => 'required|date_format:Y-m-d',
            'sla_hours' => 'required|integer|min:1|max:8760', 'fingerprint' => 'required|regex:/^[a-f0-9]{64}$/D',
            'request_key' => 'required|uuid', 'notes' => 'required|string|max:1000']);
        $input = \Illuminate\Support\Arr::except($data, ['fingerprint', 'request_key', 'notes']);
        try {
            $saved = app(\App\Services\Reporting\MonthlyClosing::class)->close($request->user(), $input,
                $data['fingerprint'], $data['request_key'], $data['notes']);

            return redirect()->route('management.show', ['report' => $saved->id, 'tab' => 'Closing Readiness'])
                ->with('status', 'Closing internal tersimpan. Periode SAP dan transaksi tetap mengikuti pengaturan masing-masing.');
        } catch (DomainException $e) {
            app(AuditTrailService::class)->append('reports', 'closing.rejected', 'management_report', actorId: $request->user()->id,
                after: ['reason_code' => 'CLOSING_CHECK_REFUSED']);
            return redirect()->route('management.findings', \App\Support\ManagementPage::query($input, 'Closing Readiness'))
                ->with('report_error', $e->getMessage())->withInput();
        }
    }

    private function closingInput(Request $request): array
    {
        return $request->validate(['company_ids' => 'required|array|size:1', 'company_ids.*' => 'required|integer|min:1',
            'environment' => 'required|in:Testing,Production', 'currency' => 'required|regex:/^[A-Z]{3}$/D',
            'period_start' => 'required|date_format:Y-m-d', 'cutoff' => 'required|date_format:Y-m-d',
            'sla_hours' => 'required|integer|min:1|max:8760']);
    }

    public function exportClosing(Request $request)
    {
        $input = $this->closingInput($request);
        $options = $request->validate(['section' => ['nullable', Rule::in(\App\Support\MonthlyClosingExport::SECTIONS)],
            'format' => ['nullable', Rule::in(\App\Services\Reporting\MonthlyClosingReport::FORMATS)],
            'fingerprint' => 'required|regex:/^[a-f0-9]{64}$/D']);
        app(\App\Services\Reporting\ManagementReports::class)->scope($request->user(), $input['company_ids'], 'reports.export');
        try {
            $check = app(\App\Services\Reporting\MonthlyClosing::class)->check($request->user(), $input);
            if (! hash_equals($check['fingerprint'], $options['fingerprint'])) {
                throw new DomainException('Bukti berubah. Periksa Closing kembali sebelum mengunduh.');
            }
            $document = app(\App\Services\Reporting\MonthlyClosingReport::class)->output($check, $options['format'] ?? 'csv', $options['section'] ?? 'all');
            app(AuditTrailService::class)->append('reports', 'closing.exported', 'closing_workpaper', actorId: $request->user()->id,
                companyId: $input['company_ids'][0], after: ['checksum' => $check['fingerprint'], 'environment' => $input['environment'],
                    'label' => ($options['format'] ?? 'csv').' / '.($options['section'] ?? 'all')]);
            return $this->closingDocumentResponse($document);
        } catch (DomainException $e) {
            return redirect()->route('workspace.show', ['module' => 'closing'] + \App\Support\ManagementPage::query($input, 'Closing Readiness'))
                ->with('report_error', $e->getMessage());
        }
    }

    private function closingDocumentResponse(array $document)
    {
        $headers = ['Content-Type' => $document['mime'], 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        if ($document['filename'] !== null) {
            $headers['Content-Disposition'] = 'attachment; filename="'.$document['filename'].'"';
        }

        return response($document['body'], 200, $headers);
    }

    public function captureClosingCheck(Request $request)
    {
        $input = $this->closingInput($request);
        $data = $request->validate(['fingerprint' => 'required|regex:/^[a-f0-9]{64}$/D', 'request_key' => 'required|uuid', 'notes' => 'nullable|string|max:1000']);
        try {
            $saved = app(\App\Services\Reporting\MonthlyClosing::class)->captureCheck($request->user(), $input,
                $data['fingerprint'], $data['request_key'], (string) ($data['notes'] ?? ''));

            return redirect()->route('management.show', ['report' => $saved->id, 'tab' => 'Closing Readiness'])
                ->with('status', 'Pemeriksaan tersimpan. Tindakan ini belum menutup periode.');
        } catch (DomainException $e) {
            app(AuditTrailService::class)->append('reports', 'closing.rejected', 'management_report', actorId: $request->user()->id,
                after: ['reason_code' => 'CLOSING_CAPTURE_REFUSED']);

            return redirect()->route('workspace.show', ['module' => 'closing'] + \App\Support\ManagementPage::query($input, 'Closing Readiness'))
                ->with('report_error', $e->getMessage())->withInput();
        }
    }

    public function prepareClosingAnalysis(Request $request, string $module, int $source)
    {
        $input = $this->closingInput($request);
        $data = $request->validate(['request_key' => 'required|uuid']);
        try {
            $message = app(\App\Services\Reporting\MonthlyClosing::class)->prepareAnalysis($request->user(), $input, $module, $source, $data['request_key']);

            return redirect()->route('workspace.show', ['module' => 'closing'] + \App\Support\ManagementPage::query($input, 'Closing Readiness'))->with('status', $message);
        } catch (DomainException $e) {
            return redirect()->route('workspace.show', ['module' => 'closing'] + \App\Support\ManagementPage::query($input, 'Closing Readiness'))
                ->with('report_error', $e->getMessage());
        }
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
        if (isset($p['closing'])) {
            $options = $r->validate(['format' => ['nullable', Rule::in(\App\Services\Reporting\MonthlyClosingReport::FORMATS)],
                'section' => ['nullable', Rule::in(\App\Support\MonthlyClosingExport::SECTIONS)]]);
            try {
                $document = app(\App\Services\Reporting\MonthlyClosingReport::class)->output(
                    app(\App\Services\Reporting\MonthlyClosing::class)->fromSnapshot($p, $report), $options['format'] ?? 'csv', $options['section'] ?? 'all');

                return $this->closingDocumentResponse($document);
            } catch (DomainException $e) {
                return redirect()->route('management.show', ['report' => $report, 'tab' => 'Closing Readiness'])->with('report_error', $e->getMessage());
            }
        }

        return response($svc->csv($p), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="faros-management-'.$report.'.csv"', 'Cache-Control' => 'private, no-store']);
    }
}
