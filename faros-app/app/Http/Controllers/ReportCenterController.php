<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\Company;
use App\Models\ManagementReport;
use App\Models\SapDataSource;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Services\Reporting\ManagementReports;
use App\Services\Reporting\ReportCenter;
use App\Services\Reporting\ReportExport;
use App\Services\Reporting\ReportRegistry;
use Carbon\CarbonImmutable as C;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

class ReportCenterController extends Controller
{
    public function index(Request $request, ?string $report = null)
    {
        $registry = app(ReportRegistry::class);
        $center = app(ReportCenter::class);
        $tabs = $registry->available($request->user());
        $kind = $request->validate(['kind' => ['nullable', Rule::in(array_keys(ReportRegistry::KINDS))], 'page' => ['nullable', 'integer', 'min:1', 'max:1000'], 'funding_page' => ['nullable', 'integer', 'min:1', 'max:1000'], 'history_page' => ['nullable', 'integer', 'min:1', 'max:1000']])['kind'] ?? array_key_first($tabs) ?? 'bank';
        $analysis = null;
        if ($report) {
            $analysis = $center->open($request->user(), $report);
            if (! isset($analysis['report_kind'])) {
                return redirect()->route('management.show', $report);
            }
            $kind = $analysis['report_kind'];
        }
        $ids = $registry->companyIds($request->user(), $kind);
        if (! $ids) {
            $registry->authorize($request->user(), $kind, []);
        }
        $today = C::now('Asia/Jakarta');
        $cutoff = $kind === 'working_capital' ? $today->startOfWeek()->subDay()->toDateString() : $today->toDateString();
        $input = $analysis['parameters'] ?? array_replace(['company_ids' => [$ids[0]], 'environment' => app()->environment('production') ? 'Production' : 'Testing', 'currency' => 'IDR', 'period_start' => $today->startOfMonth()->toDateString(), 'period_end' => $request->input('cutoff', $cutoff), 'cutoff' => $cutoff, 'sla_hours' => 48, 'source_id' => null, 'bank_account_id' => null, 'card_code' => null, 'status' => null, 'ar_control' => null, 'ap_control' => null, 'weeks' => 4, 'as_of' => $today->toDateString()], $request->only('company_ids', 'environment', 'currency', 'period_start', 'period_end', 'cutoff', 'sla_hours', 'source_id', 'bank_account_id', 'card_code', 'status', 'ar_control', 'ap_control', 'weeks', 'as_of'));
        if (!$report && ($request->attributes->get('faros.context')['mode'] ?? null) === 'preview') {
            return view(\App\Support\ReportPage::VIEW, app(\App\Support\ReportPage::class)->fixture($tabs, $kind, $input));
        }
        $error = null;
        $reportDisplay = null;
        try {
            if ($analysis === null && config('v2.report_async_display')) {
                $reportDisplay = app(\App\Services\Reporting\ReportDisplayProjection::class)->read($kind, $request->user(), $input);
                $analysis = $reportDisplay['data'];
                $input = $reportDisplay['parameters'];
            } else {
                $analysis ??= $center->calculate($request->user(), $kind, $input);
            }
            $input = $analysis['parameters'] ?? $input;
        } catch (DomainException $e) {
            $error = 'Laporan belum dapat dihitung. Periksa periode, sumber dan kelengkapan bukti. Kode: '.$e->getMessage();
            app(AuditTrailService::class)->append('reports', 'report_center.rejected', 'report_workspace', actorId: $request->user()->id, after: ['status' => $kind, 'reason_code' => 'CALCULATION_REFUSED']);
        }
        $companies = Company::whereIn('id', $ids)->orderBy('company_code')->get();
        $selectedIds = array_values(array_intersect($ids, $input['company_ids']));
        $sources = SapDataSource::whereIn('company_id', $selectedIds)->where('environment', $input['environment'])->where('is_active', true)->orderBy('id')->limit(100)->get(['id', 'company_id', 'company_db']);
        $accounts = BankAccount::whereIn('company_id', $selectedIds)->where('environment', $input['environment'])->where('currency_code', $input['currency'])->when($input['source_id'] ?? null, fn ($q, $id) => $q->where('sap_data_source_id', $id))->where('is_active', true)->orderBy('id')->limit(100)->get(['id', 'company_id', 'bank_code', 'currency_code']);
        $data = $analysis ? $center->rows($analysis) : [];
        $page = (int) $request->query('page', 1);
        $rows = new LengthAwarePaginator(array_slice($data, ($page - 1) * 10, 10), count($data), 10, $page, ['path' => $request->url(), 'query' => $request->query()]);
        $history = ManagementReport::select('id', 'captured_at', 'cutoff', 'currency_code')->where('report_kind', $kind)->where('schema_version', 'MGMTCR1')->where('environment', $input['environment'])->where('currency_code', $input['currency'])->whereRaw('JSON_CONTAINS(?, member_company_ids)', [json_encode($ids)])->orderByDesc('captured_at')->orderByDesc('id')->paginate(10, ['*'], 'history_page')->withQueryString();
        $canExport = $analysis && ! array_diff($analysis['access_company_ids'], $registry->companyIds($request->user(), $kind, 'export'));
        $canCapture = $analysis && ! array_diff($analysis['access_company_ids'], $registry->companyIds($request->user(), $kind, 'capture'));
        $managementWorkspace = $operational = $reportCenterWorkspace = true;
        $preview = ['company' => 'Sesuai hak akses', 'as_of' => $today->toDateString()];
        app(AuditTrailService::class)->append('reports', 'report_center.viewed', 'report_workspace', actorId: $request->user()->id, after: ['status' => $kind, 'entity_ids' => $analysis['access_company_ids'] ?? []]);

        return view(\App\Support\ReportPage::VIEW, app(\App\Support\ReportPage::class)->operational(compact('tabs', 'kind', 'analysis', 'input', 'error', 'companies', 'sources', 'accounts', 'rows', 'history', 'canExport', 'canCapture', 'report', 'preview', 'managementWorkspace', 'operational', 'reportCenterWorkspace', 'reportDisplay')));
    }

    public function capture(Request $request)
    {
        $kind = $request->validate(['kind' => ['required', Rule::in(array_keys(ReportRegistry::KINDS))]])['kind'];
        try {
            $r = app(ReportCenter::class)->capture($request->user(), $kind, $request->all(), (string) $request->input('request_key'));

            return redirect()->route('reports.show', $r->id)->with('status', 'Snapshot laporan tersimpan di FAROS. Bukan approval closing.');
        } catch (DomainException $e) {
            return redirect()->route('reports.index', ['kind' => $kind])->with('report_error', 'Snapshot belum tersimpan. '.$e->getMessage());
        }
    }

    public function export(Request $request, string $report, string $format)
    {
        abort_unless(in_array($format, ['xlsx', 'pdf', 'print'], true), 404);
        $p = app(ReportCenter::class)->open($request->user(), $report, 'export');
        $export = app(ReportExport::class);
        try {
            if ($format === 'print') {
                $body = view('workspace.operations.report-print', ['payload' => $p, 'table' => $export->table($p), 'reportId' => $report])->render();
            } else {
                $body = $export->$format($p);
            }
            if (isset($p['report_kind'])) {
                app(ReportRegistry::class)->authorize($request->user(), $p['report_kind'], $p['access_company_ids'], 'export');
            } else {
                app(ManagementReports::class)->scope($request->user(), $p['access_company_ids'], 'reports.export');
            }
            app(AuditTrailService::class)->append('reports', 'report_center.exported', 'management_report', $report, $request->user()->id, after: ['status' => $format, 'checksum' => app(SnapshotEvidence::class)->hash($p)]);
        } catch (DomainException $e) {
            app(AuditTrailService::class)->append('reports', 'report_center.export_refused', 'management_report', $report, $request->user()->id, after: ['reason_code' => 'EXPORT_LIMIT_OR_EVIDENCE_REFUSED']);
            abort(422, 'Laporan belum dapat diekspor. Persempit filter dan buat snapshot baru.');
        }
        if ($format === 'print') {
            return response($body)->header('Cache-Control', 'private, no-store');
        }

        return response($body, 200, ['Content-Type' => $format === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'application/pdf', 'Content-Disposition' => 'attachment; filename="FAROS-'.$report.'.'.$format.'"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
