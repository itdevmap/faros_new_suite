<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Closing\ClosingAccess;
use App\Services\Closing\ClosingDisplay;
use App\Services\Closing\ClosingFactStore;
use App\Services\Closing\ClosingReport;
use App\Services\GlobalSourceContext;
use App\Services\Reconciliation\BankDisplayReadScope;
use Carbon\CarbonImmutable as Date;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ClosingController extends Controller
{
    private function prepare(Request $r, bool $detail = false, bool $status = false): array
    {
        // Report preparation runs asynchronously; metadata reads must not be
        // terminated by the web PHP default while the database is busy.
        if (function_exists('set_time_limit')) {
            set_time_limit(0);
        }

        $access = app(ClosingAccess::class);
        $statusOnly = $status && $r->filled('tab') && $r->filled('currency') && $r->filled('end_month');
        // Status supplies the exact selected tab. Scope below freshly enforces
        // that tab's rights; unrelated tab/catalog choices need not be rebuilt.
        $tabs = $statusOnly ? ClosingAccess::TABS : array_filter(ClosingAccess::TABS, fn ($label, $key) => (bool) $access->companies($r->user(), $key), ARRAY_FILTER_USE_BOTH);
        if (! $tabs) {
            app(AccessControl::class)->authorize($r->user(), 'closing.view');
            abort(403);
        }
        $v = $r->validate(['tab' => ['nullable', Rule::in(array_keys(ClosingAccess::TABS))],
            'start_month' => 'nullable|date_format:Y-m', 'end_month' => 'nullable|date_format:Y-m',
            'company_ids' => 'nullable|array|max:100', 'company_ids.*' => 'integer|min:1|distinct',
            'currency' => 'nullable|string|regex:/^[A-Z]{3}$/', 'coa' => 'nullable|array|max:20', 'coa.*' => 'string|max:180|distinct',
            'trend_mode' => ['nullable', Rule::in(['consolidated', 'sbu'])], 'interval' => ['nullable', Rule::in(['monthly'])]]);
        $tab = $v['tab'] ?? array_key_first($tabs);
        $requestedCompanies = array_map('intval', $v['company_ids'] ?? []);
        $landingCompany = config('closing.landing_company');
        $usesLandingCompany = false;
        if ($landingCompany && $r->routeIs('closing.index') && $requestedCompanies === []
            && ! $r->session()->has(GlobalSourceContext::KEY)) {
            $preferredId = Company::where('company_code', $landingCompany)
                ->whereIn('id', $access->companies($r->user(), $tab))->value('id');
            if ($preferredId !== null) {
                $requestedCompanies = [(int) $preferredId];
                $usesLandingCompany = true;
            }
        }
        $scope = $access->scope($r->user(), $tab, $requestedCompanies);
        if ($detail) {
            $access->authorize($r->user(), $tab, $scope['ids'], true);
        }
        $context = app(GlobalSourceContext::class)->current();
        $default = SapSnapshot::withClosingPublications()->whereIn('company_id', $scope['ids'])->where('environment', $scope['environment'])
            ->when($scope['source_id'], fn ($q, $id) => $q->where('sap_data_source_id', $id))->max('period_end');
        $defaultDate = Date::parse($default ?? Date::now('Asia/Jakarta')->toDateString());
        if ($default && $defaultDate->day !== $defaultDate->daysInMonth) {
            $defaultDate = $defaultDate->subMonthNoOverflow();
        }
        $endMonth = $v['end_month'] ?? $defaultDate->format('Y-m');
        $startMonth = $tab === 'coa-trend'
            ? ($v['start_month'] ?? ($usesLandingCompany ? $endMonth : Date::parse($endMonth.'-01')->subMonths(5)->format('Y-m')))
            : $endMonth;
        if ($startMonth > $endMonth || Date::parse($startMonth.'-01')->diffInMonths(Date::parse($endMonth.'-01')) >= config('closing.max_months')) {
            throw ValidationException::withMessages(['start_month' => 'Periode awal harus ≤ akhir, maksimal '.config('closing.max_months').' bulan.']);
        }
        $start = Date::parse($startMonth.'-01')->toDateString();
        $end = Date::parse($endMonth.'-01')->endOfMonth()->toDateString();
        // An incomplete selected month stays incomplete; never shorten a month silently.
        $currencies = array_values(array_unique(array_filter(array_values(config('sap.local_currencies', [])))));
        $sourceCurrencies = [];
        // Detail/journal already supply the report currency. Their source reader
        // verifies it against authenticated facts before cache access. Building
        // a second UI dropdown catalog here needlessly decrypted every source's
        // facts again; only the report/default-currency path needs that catalog.
        $currencySources = ($detail || $statusOnly) && isset($v['currency']) ? []
            : SapDataSource::whereIn('company_id', $scope['ids'])->where('environment', $scope['environment'])->where('is_active', true)->get();
        foreach ($currencySources as $source) {
            try {
                $local = app(ClosingFactStore::class)->currency($source);
                if ($local !== null) {
                    $currencies[] = $local;
                    $sourceCurrencies[$source->id] = $local;
                }
            } catch (DomainException) { /* The report reader displays the specific integrity blocker. */
            }
        }
        foreach (config('closing.profiles', []) as $p) {
            if (! empty($p['local_currency'])) {
                $currencies[] = $p['local_currency'];
            }
        }
        $currencies = array_values(array_unique($currencies));
        sort($currencies);
        $currency = $v['currency'] ?? ($context['source_id'] ? ($sourceCurrencies[$context['source_id']] ?? config('sap.local_currencies.'.$context['source_id'])) : null) ?? ($currencies[0] ?? null);
        $input = ['tab' => $tab, 'start_month' => $startMonth, 'end_month' => $endMonth, 'start' => $start, 'end' => $end,
            'company_ids' => $scope['ids'], 'currency' => $currency ?? '', 'coa' => $v['coa'] ?? [], 'trend_mode' => $v['trend_mode'] ?? 'consolidated', 'interval' => 'monthly'];

        return compact('input', 'scope', 'tabs', 'currencies');
    }

    public function index(Request $r)
    {
        $state = [];
        try {
            $read = function () use ($r, &$state): array {
                $state = $this->prepare($r);
                $display = app(ClosingDisplay::class)->read($r->user(), $state['input'], $state['scope']);
                // Master choices do not depend on full historical-series preparation.
                if ($state['input']['tab'] === 'coa-trend' && empty($display['value']['catalog'])) {
                    $state['coaCatalog'] = app(\App\Services\Closing\ClosingCoaCatalog::class)->read($r->user(), $state['input'], $state['scope']);
                }
                return $display;
            };
            // Async display reads metadata/cache only. Reuse authenticated facts
            // within this request; audits/render and full sync scans stay outside.
            $display = config('closing.async_display') ? app(BankDisplayReadScope::class)->run($read) : $read();
        } catch (DomainException $e) {
            if ($e->getMessage() === 'COA_SELECTION_UNAVAILABLE') {
                throw ValidationException::withMessages(['coa' => 'COA tidak tersedia pada sumber/periode ini. Pilih ulang COA.']);
            }
            app(AuditTrailService::class)->append('closing', 'closing.data_unavailable', 'closing_report', actorId: $r->user()->id, after: ['reason_code' => $this->safeCode($e)]);
            $display = ['status' => 'FAILED', 'value' => null, 'code' => $this->safeCode($e)];
        }
        $state['display'] = $display;
        $state['report'] = $display['value'] ?? app(ClosingReport::class)->build(['members' => [], 'issues' => [['company' => 'Scope terpilih', 'code' => $display['code'] ?? $display['status']]]], array_replace($state['input'], ['coa' => []]));
        if (isset($state['coaCatalog'])) { $state['report']['catalog'] = $state['coaCatalog']['catalog']; }
        $this->audit($r, 'closing.viewed', $state, ['sources' => count($state['report']['sources']), 'issues' => count($state['report']['issues']), 'catalog_accounts' => count($state['report']['catalog'])], ['coa_masters' => $state['coaCatalog']['masters'] ?? []]);
        $state += ['module' => 'closing', 'tab' => ClosingAccess::TABS[$state['input']['tab']], 'operational' => true, 'v2Workspace' => true, 'preview' => null,
            'companies' => Company::whereIn('id', app(ClosingAccess::class)->companies($r->user(), $state['input']['tab']))->orderBy('company_code')->get(),
            'canDetail' => ! array_diff($state['scope']['ids'], app(AccessControl::class)->companyIds($r->user(), 'closing.detail.view'))];

        return response()->view('closing.index', $state)->header('Cache-Control', 'private, no-store');
    }

    public function status(Request $r)
    {
        $state = $this->prepare($r, status: true);
        $display = app(ClosingDisplay::class)->poll($r->user(), $state['input'], $state['scope']);

        return response()->json(['status' => $display['status'], 'code' => $display['code'] ?? null, 'phase' => $display['phase'] ?? null, 'progress' => $display['progress'] ?? null])->header('Cache-Control', 'private, no-store');
    }

    public function detail(Request $r)
    {
        $filter = $r->validate(['target' => 'required|string|max:180', 'period' => 'nullable|date_format:Y-m', 'detail_company' => 'nullable|integer|min:1',
            'q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1|max:100000']);
        $filter['page'] = (int) ($filter['page'] ?? 1);
        if (isset($filter['detail_company'])) {
            $filter['detail_company'] = (int) $filter['detail_company'];
        }
        try {
            $state = $this->prepare($r, true);
            if (! empty($filter['detail_company']) && ! in_array($filter['detail_company'], $state['scope']['ids'], true)) {
                throw new DomainException('DETAIL_CONTEXT_INVALID');
            }
            if ($state['input']['tab'] === 'coa-trend' && (! in_array($filter['target'], $state['input']['coa'], true) || isset($filter['period']) && ($filter['period'] < $state['input']['start_month'] || $filter['period'] > $state['input']['end_month']))) {
                throw new DomainException('DETAIL_CONTEXT_INVALID');
            }
            $display = app(ClosingDisplay::class)->read($r->user(), $state['input'], $state['scope'], 'detail', $filter);
            if ($display['status'] !== 'READY') {
                return $this->pending($display);
            }
            $result = $display['value'];
            $this->audit($r, 'closing.detail_viewed', $state, ['rows' => $result['count']], $filter);

            return response()->json($result)->header('Cache-Control', 'private, no-store');
        } catch (DomainException $e) {
            app(AuditTrailService::class)->append('closing', 'closing.detail_unavailable', 'closing_report', actorId: $r->user()->id, after: ['reason_code' => $this->safeCode($e)]);

            return response()->json(['message' => 'Rincian belum dapat ditampilkan. Periksa cakupan sumber, mapping, dan konteks laporan.', 'code' => $this->safeCode($e)], 409)->header('Cache-Control', 'private, no-store');
        }
    }

    public function journal(Request $r)
    {
        $v = $r->validate(['journal' => 'required|string|regex:/^[0-9]{1,20}$/', 'journal_source' => 'required|integer|min:1']);
        $v['journal_source'] = (int) $v['journal_source'];
        $state = $this->prepare($r, true);
        abort_unless(SapDataSource::whereKey($v['journal_source'])->whereIn('company_id', $state['scope']['ids'])->where('environment', $state['scope']['environment'])
            ->where('is_active', true)->when($state['scope']['source_id'], fn ($q, $id) => $q->where('id', $id))->exists(), 404);
        try {
            $display = app(ClosingDisplay::class)->read($r->user(), $state['input'], $state['scope'], 'journal', $v);
        } catch (DomainException) {
            abort(404);
        }
        if ($display['status'] !== 'READY') {
            return $this->pending($display);
        }
        $this->audit($r, 'closing.journal_viewed', $state, ['rows' => count($display['value']['rows'])], $v);

        return response()->json($display['value'])->header('Cache-Control', 'private, no-store');
    }

    private function pending(array $display)
    {
        return response()->json(['status' => $display['status'], 'code' => $display['code'] ?? null, 'phase' => $display['phase'] ?? null, 'progress' => $display['progress'] ?? null, 'message' => 'Rincian sedang disiapkan dari bukti sumber.'], in_array($display['status'], ['PREPARING', 'SUPERSEDED'], true) ? 202 : 409)->header('Cache-Control', 'private, no-store');
    }

    private function audit(Request $r, string $action, array $state, array $counts, array $extra = []): void
    {
        $metadata = ['environment' => $state['scope']['environment'], 'checksum' => hash('sha256', json_encode([$state['input'], $state['report']['sources'] ?? [], $extra], JSON_THROW_ON_ERROR)), 'counts' => $counts];
        if (config('closing.async_display') && config('queue.default') === 'database') {
            // SAP publishes while holding the actor row. A synchronous access
            // audit then waits for that unrelated publication, even with a ready
            // detail. Persist an encrypted receipt before returning any data;
            // the existing worker appends it to the same signed audit stream.
            $metadata['description'] = 'Read observed at '.now('UTC')->format('Y-m-d\TH:i:s.u\Z');
            \App\Jobs\RecordClosingReadAudit::dispatch((string) \Illuminate\Support\Str::uuid(), $r->attributes->get('request_id') ?? (string) \Illuminate\Support\Str::uuid(), $r->user()->id, $action, $metadata)
                ->onQueue(config('v2.display_queue', 'reconciliation_display'))->afterCommit();
            app(\App\Services\Reconciliation\DisplayRuntime::class)->ensure();

            return;
        }
        app(AuditTrailService::class)->append('closing', $action, 'closing_report', actorId: $r->user()->id,
            after: $metadata);
    }

    private function safeCode(DomainException $e): string
    {
        return preg_match('/^[A-Z0-9_]{1,80}$/D', $e->getMessage()) ? $e->getMessage() : 'CLOSING_DATA_UNAVAILABLE';
    }
}
