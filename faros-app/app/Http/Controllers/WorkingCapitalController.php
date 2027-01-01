<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\CashReport;
use App\Models\CashSnapshot;
use App\Models\CashWorkflow;
use App\Models\Company;
use App\Models\ReconciliationSnapshot;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\WorkingCapital\CashEvidence;
use App\Services\WorkingCapital\CashReportService;
use App\Services\WorkingCapital\CashWorkflowService;
use App\Support\Decimal;
use App\Support\FinancialPage;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

class WorkingCapitalController extends Controller
{
    public function page(Request $r, array $definition, string $tab)
    {
        if (!in_array($tab, ['Ringkasan', 'Laporan'], true) && !$r->boolean('legacy_workflow')) {
            return app(WeeklyWorkspaceController::class)->page($r, $definition, $tab);
        }
        $access = app(AccessControl::class);
        $ids = $access->companyIds($r->user(), 'working_capital.view');
        if (! $ids) {
            $access->authorize($r->user(), 'working_capital.view');
        }
        if ($tab === 'Ringkasan') {
            $consolidation = app(\App\Services\WorkingCapital\CashConsolidation::class)->read($r->user(), $r->all());
            app(AuditTrailService::class)->append('working_capital', 'cash.consolidation_viewed', 'cash_report', actorId: $r->user()->id,
                after: ['entity_ids' => $consolidation['company_ids'], 'environment' => $consolidation['environment'],
                    'description' => 'Bank position '.$consolidation['cutoff'].' '.$consolidation['currency'],
                    'counts' => ['companies' => count($consolidation['companies']), 'accounts' => $consolidation['totals']['accounts'], 'validated' => $consolidation['totals']['valid_accounts']]]);
            return view('workspace.pages.working-capital', [
                'definition' => $definition, 'tab' => $tab, 'module' => 'working-capital', 'operational' => true,
                'preview' => ['company' => 'Sesuai hak akses', 'as_of' => $consolidation['captured_at']], 'consolidation' => $consolidation,
                'cutoff' => $consolidation['cutoff'], 'currency' => $consolidation['currency'],
                'financialPage' => ['schema' => 'faros.financial.v3.1', 'label' => 'DATA OPERASIONAL FAROS', 'note' => 'Bukti rekening koran lokal; bukan koneksi SAP live'],
            ]);
        }
        $q = $r->validate(['company' => ['nullable', 'string', 'max:20'], 'company_ids' => ['nullable', 'array', 'min:1', 'max:100'], 'company_ids.*' => ['integer', 'distinct', 'min:1'], 'environment' => ['nullable', Rule::in(['Testing', 'Production'])], 'currency' => ['nullable', 'regex:/^[A-Z]{3}$/D'], 'cutoff' => ['nullable', 'date_format:Y-m-d'], 'as_of' => ['nullable', 'date_format:Y-m-d'], 'weeks' => ['nullable', 'integer', 'min:1', 'max:13'], 'bank_account_id' => ['nullable', 'integer', 'min:1'], 'include_provisional' => ['nullable', 'boolean'], 'case_id' => ['nullable', 'uuid'], 'copy_id' => ['nullable', 'uuid'], 'report_id' => ['nullable', 'uuid']]);
        $environment = $q['environment'] ?? (app()->environment('production') ? 'Production' : 'Testing');
        $currency = $q['currency'] ?? 'IDR';
        $companies = Company::whereIn('id', $ids)->orderBy('company_code')->get();
        $selection = $q['company'] ?? (string) $companies->first()->id;
        $selected = $selection === 'custom' ? array_map('intval', $q['company_ids'] ?? []) : ($selection === 'all' ? $ids : [(int) $selection]);
        abort_unless($selected, 404);
        foreach ($selected as $id) {
            abort_unless(in_array($id, $ids, true), 404);
        }
        $accounts = BankAccount::whereIn('company_id', $ids)->where('environment', $environment)->where('currency_code', $currency)->where('is_active', true)->orderBy('company_id')->orderBy('id')->limit(100)->get();
        $cutoff = $q['cutoff'] ?? CarbonImmutable::now('Asia/Jakarta')->startOfWeek()->subDay()->toDateString();
        $asOf = $q['as_of'] ?? now('Asia/Jakarta')->toDateString();
        $weeks = (int) ($q['weeks'] ?? 4);
        $input = ['company_ids' => $selected, 'environment' => $environment, 'currency' => $currency, 'cutoff' => $cutoff, 'as_of' => $asOf, 'weeks' => $weeks, 'bank_account_id' => $q['bank_account_id'] ?? null, 'include_provisional' => (bool) ($q['include_provisional'] ?? false)];
        $analysis = null;
        $error = null;
        $report = null;
        $case = null;
        $copy = null;
        $scoped = fn () => CashWorkflow::whereNotIn('kind', \App\Services\WorkingCapital\WeeklyPlanning::KINDS)->where('kind', '!=', \App\Services\WorkingCapital\ArReceiptPlanning::KIND)->whereIn('company_id', $ids)->where('environment', $environment)->where(fn ($query) => $query->whereNull('counterparty_company_id')->orWhereIn('counterparty_company_id', $ids));
        foreach (['case_id' => 'case', 'copy_id' => 'copy'] as $key => $variable) {
            if (isset($q[$key])) {
                ${$variable} = $scoped()->findOrFail($q[$key]);
                app(CashEvidence::class)->workflow(${$variable});
            }
        }
        if ($copy) {
            abort_unless($copy->kind === 'budget', 404);
        }
        try {
            if (isset($q['report_id'])) {
                $report = CashReport::where('environment', $environment)->findOrFail($q['report_id']);
                $analysis = app(CashReportService::class)->read($r->user(), $report);
                $input = $analysis['parameters'];
                $cutoff = $input['cutoff'];
                $asOf = $input['as_of'];
                $weeks = $input['weeks'];
                $currency = $input['currency'];
                $selected = $input['company_ids'];
                $selection = count($selected) === 1 ? (string) $selected[0] : (count($selected) === count($ids) && ! array_diff($ids, $selected) ? 'all' : 'custom');
            } else {
                $input = app(CashReportService::class)->parameters($r->user(), $input);
                $analysis = app(CashReportService::class)->calculate($input);
            }
        } catch (DomainException $ex) {
            $error = $this->message($ex->getMessage());
        }
        $cases = $scoped()->where('kind', '!=', \App\Services\WorkingCapital\ArReceiptPlanning::KIND)->whereIn('company_id', $selected)->orderByDesc('created_at')->paginate(10, ['*'], 'cases_page')->withQueryString();
        $reports = CashReport::where('environment', $environment)->where('currency_code', $currency)->whereRaw('JSON_CONTAINS(?, company_ids)', [json_encode(array_values($ids))])->orderByDesc('captured_at')->paginate(10, ['*'], 'reports_page')->withQueryString();
        $account = $copy ? $accounts->firstWhere('id', $copy->bank_account_id) : ($case ? $accounts->firstWhere('id', $case->bank_account_id) : $accounts->firstWhere('id', (int) ($input['bank_account_id'] ?? 0)));
        $account ??= $accounts->first(fn ($a) => in_array($a->company_id, $selected, true));
        $arPlan = null;
        $arPlanError = null;
        if ($tab === 'Rencana AR' && $account && in_array($account->company_id, $selected, true)) {
            try {
                $filters = $r->only(['ar_search', 'ar_page', 'ar_selected']);
                $oldSelection = $r->old('selected');
                if ((int) $r->old('bank_account_id') === $account->id && is_array($oldSelection) && count($oldSelection) <= 100
                    && count(array_unique($oldSelection, SORT_REGULAR)) === count($oldSelection)
                    && ! array_filter($oldSelection, fn ($id) => ! is_string($id) || ! \Illuminate\Support\Str::isUuid($id))) {
                    $filters['ar_selected'] = $oldSelection;
                }
                $arPlan = app(\App\Services\WorkingCapital\ArReceiptPlanning::class)->read($r->user(), $account->id, $filters);
            } catch (DomainException $ex) {
                $arPlanError = $this->message($ex->getMessage());
            }
        }
        $candidates = [];
        $approvedFunding = collect();
        $transfers = collect();
        $transactions = collect();
        if ($account) {
            $reviewIds = $access->companyIds($r->user(), 'ar.view');
            $apIds = $access->companyIds($r->user(), 'ap.view');
            $reviews = ReconciliationSnapshot::where('sap_data_source_id', $account->sap_data_source_id)->where('cutoff', $cutoff)->where('currency_code', $currency)->where(function ($query) use ($reviewIds, $apIds) {
                $query->where(fn ($q) => $q->where('module', 'ar')->whereIn('company_id', $reviewIds))->orWhere(fn ($q) => $q->where('module', 'ap')->whereIn('company_id', $apIds));
            })->orderByDesc('approved_at')->limit(30)->get();
            $seen = [];
            foreach ($reviews as $review) {
                foreach ($review->payload['rows'] ?? [] as $row) {
                    if ($row['open_amount'] !== null && Decimal::cmp($row['open_amount'], '0') > 0 && ! isset($seen[$review->module.'|'.$row['invoice_key']])) {
                        $seen[$review->module.'|'.$row['invoice_key']] = true;
                        if (count($candidates) < 100) {
                            $candidates[] = ['module' => $review->module, 'reconciliation_snapshot_id' => $review->id, 'invoice_key' => $row['invoice_key'], 'open' => $row['open_amount'], 'due' => $row['due_date']];
                        }
                    }
                }
            }
        }
        $bankIds = array_values(array_intersect($ids, $access->companyIds($r->user(), 'bank.match.view'), $access->companyIds($r->user(), 'bank.statement.view')));
        $transactions = BankTransaction::whereIn('company_id', $bankIds)->where('environment', $environment)->where('currency_code', $currency)->when($account, fn ($q) => $q->where('bank_account_id', $account->id))->where('transaction_date', '<=', $asOf)->orderByDesc('transaction_date')->limit(100)->get();
        $approvedFunding = CashSnapshot::where('kind', 'funding')->whereIn('company_id', $ids)->whereIn('counterparty_company_id', $ids)->where('environment', $environment)->where('currency_code', $currency)->orderByDesc('approved_at')->limit(100)->get();
        $transfers = ReconciliationSnapshot::where('module', 'bank')->whereIn('company_id', $bankIds)->where('environment', $environment)->where('currency_code', $currency)->orderByDesc('approved_at')->limit(100)->get()->filter(fn ($s) => ($s->payload['kind'] ?? null) === 'transfer' && ! array_diff($s->payload['company_ids'], $bankIds));
        $abilities = [];
        foreach (['plan', 'submit', 'review', 'approve', 'classify', 'request_funding', 'funding.approve', 'export', 'override_provisional'] as $action) {
            $abilities[$action] = $account && $access->allows($r->user(), 'working_capital.'.$action, $account->company_id);
        }
        if ($input['include_provisional']) {
            app(AuditTrailService::class)->append('working_capital', 'cash.provisional_selected', 'cash_scenario', actorId: $r->user()->id, after: ['entity_ids' => $selected, 'reason_code' => 'EXPLICIT_PROVISIONAL_SCENARIO']);
        }
        app(AuditTrailService::class)->append('working_capital', 'cash.workspace_viewed', 'cash_report', $report?->id, $r->user()->id, after: ['entity_ids' => $selected, 'environment' => $environment, 'counts' => ['accounts' => count($analysis['cutoffs'] ?? [])]]);
        $page = (int) $r->query('rows_page', 1);
        abort_unless($page >= 1 && $page <= 1000, 404);
        $allRows = $analysis['rows'] ?? [];
        $displayRows = new LengthAwarePaginator(array_slice($allRows, ($page - 1) * 15, 15), count($allRows), 15, $page, ['path' => $r->url(), 'query' => $r->query(), 'pageName' => 'rows_page']);
        $module = 'working-capital';
        $operational = true;
        $preview = ['company' => 'Sesuai hak akses', 'as_of' => $asOf];

        return view(app(FinancialPage::class)->view('working-capital'), app(FinancialPage::class)->operational(compact('definition', 'tab', 'module', 'operational', 'preview', 'companies', 'accounts', 'account', 'selection', 'environment', 'currency', 'cutoff', 'asOf', 'weeks', 'input', 'analysis', 'error', 'report', 'case', 'copy', 'cases', 'reports', 'abilities', 'candidates', 'transactions', 'approvedFunding', 'transfers', 'displayRows', 'arPlan', 'arPlanError')));
    }

    public function submitArPlan(Request $r)
    {
        try {
            $w = app(\App\Services\WorkingCapital\ArReceiptPlanning::class)->submit($r->user(), $r->all());
            return redirect()->route('workspace.show', ['module' => 'working-capital', 'mode' => 'operational', 'legacy_workflow'=>1, 'tab' => 'Rencana AR',
                'company' => $w->company_id, 'environment' => $w->environment, 'currency' => $w->currency_code,
                'bank_account_id' => $w->bank_account_id])->with('status', 'Rencana AR minggu '.$w->week_start.' berhasil diajukan, revisi '.$w->revision.'.');
        } catch (DomainException $ex) {
            return $this->reject($r, $ex)->withInput($r->except('_token', '_source_revision'));
        }
    }

    public function create(Request $r, string $kind)
    {
        if ($kind === 'funding') {
            $id=$r->validate(['bank_account_id'=>'required|integer|min:1'])['bank_account_id'];
            $bank=\App\Models\BankAccount::findOrFail($id);
            app(AccessControl::class)->authorize($r->user(), 'working_capital.request_funding',$bank->company_id);
            return response('Gunakan Funding Holding operasional: kontribusi perusahaan ke holding (A), kemudian distribusi dari pool approved (B). Endpoint lama tidak membuat proposal langsung baru.', 409);
        }
        $data = $r->all();
        if ($kind === 'budget') {
            $data['lines'] = $data['lines'] ?? [];
        }
        try {
            $w = app(CashWorkflowService::class)->create($r->user(), $kind, $data);

            return redirect()->route('workspace.show', ['module' => 'working-capital', 'mode' => 'operational', 'legacy_workflow'=>1, 'environment' => $w->environment, 'currency' => $w->currency_code, 'company' => $w->company_id, 'cutoff' => in_array($w->kind, ['budget', 'funding'], true) ? $w->cutoff : CarbonImmutable::parse($w->cutoff)->startOfWeek()->subDay()->toDateString(), 'tab' => $kind === 'budget' ? 'Budget Mingguan' : ($kind === 'classification' ? 'Budget vs Actual' : 'Funding Holding'), 'case_id' => $w->id])->with('status', 'Draft tersimpan. Belum menjadi budget/funding approved atau actual final.');
        } catch (DomainException $ex) {
            return $this->reject($r, $ex);
        }
    }

    public function transition(Request $r, string $case, string $action)
    {
        $d = $r->validate(['version' => ['required', 'integer', 'min:1']]);
        $ids = app(AccessControl::class)->companyIds($r->user(), 'working_capital.view');
        CashWorkflow::whereNotIn('kind', \App\Services\WorkingCapital\WeeklyPlanning::KINDS)->where('kind', '!=', \App\Services\WorkingCapital\ArReceiptPlanning::KIND)->whereIn('company_id', $ids)->where(fn ($q) => $q->whereNull('counterparty_company_id')->orWhereIn('counterparty_company_id', $ids))->findOrFail($case);
        if (CashWorkflow::findOrFail($case)->kind === 'funding') { return response('Proposal funding lama tetap tersimpan. Gunakan workflow dua leg Funding Holding untuk pengajuan baru; histori approved dan realisasi lama tidak dihapus.', 409); }
        try {
            app(CashWorkflowService::class)->transition($r->user(), $case, $action, (int) $d['version']);

            return back()->with('status', 'Proses FAROS tersimpan. Tidak ada transfer bank atau posting SAP.');
        } catch (DomainException $ex) {
            return $this->reject($r, $ex);
        }
    }

    public function storeReport(Request $r)
    {
        try {
            $report = app(CashReportService::class)->store($r->user(), $r->all());

            return redirect()->route('workspace.show', ['module' => 'working-capital', 'mode' => 'operational', 'environment' => $report->environment, 'currency' => $report->currency_code, 'tab' => 'Laporan', 'report_id' => $report->id])->with('status', 'Snapshot laporan tersimpan dengan sumber, versi dan waktu pengambilan.');
        } catch (DomainException $ex) {
            return $this->reject($r, $ex);
        }
    }

    public function export(Request $r, string $report)
    {
        $row = CashReport::findOrFail($report);
        try {
            $p = app(CashReportService::class)->read($r->user(), $row, true);
        } catch (DomainException $ex) {
            abort(409, $this->message($ex->getMessage()));
        }
        app(AuditTrailService::class)->append('working_capital', 'cash.report_exported', 'cash_report', $row->id, $r->user()->id, after: ['checksum' => $row->content_hash, 'entity_ids' => $row->company_ids]);

        return response()->streamDownload(function () use ($p) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            $cols = ['company_id', 'bank_account_id', 'bank', 'source_id', 'currency', 'week_start', 'week_end', 'opening', 'opening_quality', 'budget_ar', 'budget_ap', 'planned_ar', 'planned_ap', 'actual_ar', 'actual_ap', 'ar_variance', 'ap_variance', 'funding_in', 'funding_out', 'ending', 'minimum_cash', 'free_cash', 'shortfall', 'baseline_snapshot_id', 'current_snapshot_id'];
            fputcsv($f, $cols, ',', '"', '');
            foreach ($p['rows'] as $r) {
                $r['actual_ar'] = $r['actual']['ar'];
                $r['actual_ap'] = $r['actual']['ap'];
                fputcsv($f, array_map(fn ($key) => self::csv($r[$key] ?? null), $cols), ',', '"', '');
            }fclose($f);
        }, 'faros-working-capital-'.$row->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public static function csv(mixed $value): string
    {
        if ($value === null) {
            return 'Belum tersedia';
        }$v = (string) $value;

        return preg_match('/^[\s]*[=+@\-]/u', $v) && ! preg_match('/^-?\d+(?:\.\d+)?$/D', $v) ? "'".$v : $v;
    }

    private function reject(Request $r, DomainException $e)
    {
        app(AuditTrailService::class)->append('working_capital', 'cash.operation_rejected', 'cash_operation', actorId: $r->user()->id, after: ['reason_code' => preg_match('/^[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'CASH_POLICY_REJECTED']);

        return back()->with('control_error', $this->message($e->getMessage()));
    }

    public function message(string $code): string
    {
        return match ($code) {
            'AR_PLAN_SOURCE_UNAVAILABLE', 'AR_PLAN_ANALYSIS_UNAVAILABLE' => 'Daftar AR belum tersedia dari sumber terbaru. Buka AR dan selesaikan pembaruan/analisis sumber terlebih dahulu.',
            'AR_PLAN_SELECTION_CHANGED', 'AR_PLAN_INVOICE_INELIGIBLE' => 'Pilihan invoice atau sumber AR sudah berubah. Muat ulang daftar dan periksa outstanding sebelum submit.',
            'AR_PLAN_NEXT_WEEK_REQUIRED' => 'Rencana AR hanya dapat diajukan untuk minggu depan (Senin–Minggu, Asia/Jakarta). Muat ulang halaman.',
            'AR_PLAN_REVISION_STALE' => 'Pengajuan untuk rekening dan minggu ini sudah berubah. Muat ulang lalu susun revisi dari pengajuan terbaru.',
            'AR_PLAN_ALREADY_SELECTED' => 'Invoice sudah dipilih pada pengajuan aktif rekening atau minggu lain. Periksa pengajuan tersebut agar tidak terhitung dua kali.',
            'CASH_FUNDING_SCOPE_INCOMPLETE' => 'Bukti funding terkait memerlukan akses perusahaan counterpart. Hasil belum dapat dihitung; funding tidak dianggap nol.',
            'CASH_PLAN_CAPACITY_EXCEEDED' => 'Total rencana melebihi outstanding invoice setelah versi aktif lain dihitung.',
            'CASH_REVISION_STALE' => 'Budget dasar sudah berubah. Buat revisi baru dari versi approved terkini.',
            'CASH_FUNDING_CAPACITY_EXCEEDED' => 'Funding melebihi free cash Holding atau shortfall penerima yang terbukti.',
            'CASH_FUNDING_VERIFIED_CUTOFF_REQUIRED' => 'Approval funding memerlukan saldo cut-off verified pada kedua rekening.',
            'CASH_FUNDING_PLANS_REQUIRED' => 'Lengkapi budget approved dan minimum cash pada kedua perusahaan terlebih dahulu.',
            'CASH_SUNDAY_CUTOFF_REQUIRED','CASH_WEEK_WINDOW' => 'Gunakan cut-off Minggu dan periode Senin–Minggu dalam 13 minggu berikutnya.',
            'CASH_PLAN_OUTSTANDING_UNKNOWN' => 'Invoice belum memiliki outstanding positif yang terbukti. Review sumber AR/AP terlebih dahulu.',
            'CASH_BANK_NOT_FULLY_MATCHED' => 'Selesaikan Bank Matching sebelum klasifikasi actual.',
            'CASH_STALE_VERSION' => 'Versi proses telah berubah. Muat ulang sebelum melanjutkan.',
            'CASH_TRANSFER_NOT_AR_AP' => 'Transfer berpasangan dipisahkan dari actual AR/AP.',
            default => 'Bukti, hak proses, atau kapasitas belum memenuhi kontrol FAROS. Periksa sumber dan status review, lalu coba lagi. ['.(preg_match('/^[A-Z0-9_]+$/D', $code) ? $code : 'CASH_POLICY_REJECTED').']',
        };
    }
}
