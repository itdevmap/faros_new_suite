<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSyncRun;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Closing\ClosingCashFlowMaster;
use App\Services\Sap\SapClient;
use App\Services\Sap\SapLocalCurrency;
use App\Services\Sap\SapRegistry;
use App\Services\Sap\SapSync;
use App\Services\Sap\SapSyncStorage;
use App\Services\Sap\StoredSapSnapshot;
use App\Support\BusinessDate;
use App\Support\OperationMessage;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SapController extends Controller
{
    public function page(Request $request, array $definition, string $tab)
    {
        $access = app(AccessControl::class);
        $manage = $access->allows($request->user(), 'sap.connection.manage');
        $ids = $access->companyIds($request->user(), 'sap.view');
        if (! $manage && ! $ids) {
            $access->authorize($request->user(), 'sap.view');
        }
        $filters = $request->validate(['source_id' => ['nullable', 'integer', 'min:1']]);
        $query = SapDataSource::query()->where('environment', config('faros.data_partition'))->when(! $manage, fn ($q) => $q->whereIn('company_id', $ids));
        $sources = (clone $query)->orderBy('company_id')->limit(100)->get();
        $selected = ! empty($filters['source_id']) ? (clone $query)->whereKey($filters['source_id'])->firstOrFail() : $sources->first();
        $globalPeriod = \App\Http\WorkspacePeriod::global($request);
        $runs = SapSyncRun::query()->where('environment', config('faros.data_partition'))
            ->when(! $manage, fn ($q) => $q->whereIn('company_id', $ids))
            ->when($selected, fn ($q) => $q->where('sap_data_source_id', $selected->id))
            ->when($tab === 'Riwayat' && $globalPeriod, fn ($q) => $q
                ->where('period_start', '<=', $globalPeriod['to'])->where('period_end', '>=', $globalPeriod['from']))
            ->withExists([
                'snapshot as has_active_snapshot',
                'snapshot as has_snapshot' => fn ($q) => $q->withoutGlobalScope(SapSnapshot::ACTIVE_PUBLICATION),
            ])->orderByDesc('created_at')->paginate(5)->withQueryString();
        $runStorage = app(SapSyncStorage::class)->forRuns($runs->getCollection());
        $companies = Company::where('is_active', true)->when(! $manage, fn ($q) => $q->whereIn('id', $ids))->orderBy('company_code')->limit(100)->get();
        $context = $request->attributes->get('faros.context');
        $withinContext = $selected && ($context['company_id'] ?? $selected->company_id) === $selected->company_id
            && ($context['source_id'] ?? $selected->id) === $selected->id;
        $canSync = $selected && $access->allows($request->user(), 'sap.sync.execute', $selected->company_id);
        $canReadPartner = $withinContext && $selected->last_test_at && $selected->is_active && in_array($selected->company_id, $ids, true);
        $canBrowseStored = $withinContext && in_array($selected->company_id, $ids, true);
        $cashFlowMaster = $cashFlowRows = $cashFlowError = $cashFlowList = null;
        if ($tab === 'Sync Periode' && $canBrowseStored) {
            $masterFilters = $request->validate([
                'cash_flow_list' => ['nullable', Rule::in(['groups', 'accounts'])],
                'cash_flow_page' => ['nullable', 'integer', 'min:1', 'max:1000'],
            ]);
            $cashFlowList = $masterFilters['cash_flow_list'] ?? null;
            try {
                $cashFlowMaster = app(ClosingCashFlowMaster::class)->stored($selected);
            } catch (DomainException $e) {
                $cashFlowError = OperationMessage::forCode($e->getMessage());
            }
            if ($cashFlowMaster && $cashFlowList) {
                $items = $cashFlowMaster[$cashFlowList];
                $page = (int) ($masterFilters['cash_flow_page'] ?? 1);
                $cashFlowRows = (new LengthAwarePaginator(array_slice($items, ($page - 1) * 20, 20), count($items), 20, $page, [
                    'pageName' => 'cash_flow_page', 'path' => $request->url(),
                ]))->withQueryString()->fragment('sap-cash-flow-master');
            }
        }
        $storedFilters = [];
        $storedResult = $storedError = null;
        if (in_array($tab, ['Sync Periode', 'Riwayat'], true) && $request->filled('stored')) {
            abort_unless($canBrowseStored, 403);
            $needsDates = $request->input('stored') === 'history' && ! $request->filled('stored_run');
            $storedFilters = $request->validate([
                'stored' => ['required', Rule::in(['history', 'coa'])],
                'stored_run' => ['nullable', 'uuid'],
                'stored_from' => [Rule::requiredIf($needsDates), 'nullable', 'date_format:Y-m-d', BusinessDate::notAfterToday()],
                'stored_to' => [Rule::requiredIf($needsDates), 'nullable', 'date_format:Y-m-d', BusinessDate::notAfterToday(), 'after_or_equal:stored_from'],
                'stored_groups' => ['nullable', 'array', 'max:'.count(config('sap.groups'))],
                'stored_groups.*' => ['nullable', 'string', 'distinct', Rule::in(array_keys(config('sap.groups')))],
                'stored_object' => ['nullable', Rule::in(array_keys(config('sap.objects')))],
                'stored_key' => ['nullable', 'string', 'max:128'],
                'stored_page' => ['nullable', 'integer', 'min:1', 'max:1000'],
            ]);
            try {
                $storedResult = app(StoredSapSnapshot::class)->browse($request->user(), $selected, $storedFilters);
            } catch (DomainException) {
                $storedError = 'Bukti snapshot ini belum dapat diverifikasi untuk sumber terpilih.';
            }
        }
        $lookup = $request->session()->get('sap.partner_lookup');
        $partner = $partnerLookup = null;
        if ($tab === 'Data Source' && $canReadPartner
            && ($lookup['source_id'] ?? null) === $selected->id
            && ($lookup['source_version'] ?? null) === $selected->version) {
            $partner = $lookup['partner'];
            $partnerLookup = $lookup['status'];
        }
        if ($tab === 'Data Source' && $request->isMethod('POST')) {
            abort_unless($canReadPartner, 403);
            $code = $request->validateWithBag('sapPartner', [
                'source_id' => ['required', 'integer', 'min:1'],
                'partner_code' => ['required', 'string', 'max:128', 'not_regex:/[\x00-\x1F\x7F]/'],
            ])['partner_code'];
            try {
                $partner = app(SapClient::class)->session($selected, fn (SapClient $client) => $client->businessPartner($selected, $code));
                $partnerLookup = $partner ? 'FOUND' : 'EMPTY';
            } catch (DomainException) {
                $partnerLookup = 'FAILED';
            }
            $access->authorize($request->user(), 'sap.view', $selected->company_id);
            abort_unless(SapDataSource::whereKey($selected->id)->where('version', $selected->version)->where('is_active', true)->exists(), 409);
            app(AuditTrailService::class)->append('sap', 'business_partner.read', 'sap_data_source', $selected->id, $request->user()->id, $selected->company_id, after: ['status' => $partnerLookup]);

            return redirect()->route('workspace.show', ['module' => 'sap', 'tab' => 'Data Source', 'source_id' => $selected->id], 303)
                ->with('sap.partner_lookup', [
                    'source_id' => $selected->id,
                    'source_version' => $selected->version,
                    'partner' => $partner,
                    'status' => $partnerLookup,
                ]);
        }
        $localCurrency = $currencyIssue = null;
        $currencyVerified = false;
        if ($selected) {
            try {
                $resolver = app(SapLocalCurrency::class);
                $localCurrency = $resolver->resolve($selected);
                $currencyVerified = $resolver->verified($selected) !== null;
            } catch (DomainException $e) {
                $currencyIssue = OperationMessage::forCode($e->getMessage());
            }
        }
        $sapWorker = app(\App\Services\Sap\SapWorkerControl::class)->status();
        $canControlProcesses = $access->allows($request->user(), 'admin.companies');
        $runtimeProcesses = $canControlProcesses ? app(\App\Services\RuntimeProcessControl::class)->status() : null;
        $module = 'sap';
        $preview = ['company' => $selected ? $companies->firstWhere('id', $selected->company_id)?->company_code ?? 'Sesuai scope' : 'Belum dipilih', 'as_of' => now('Asia/Jakarta')->toDateString(), 'context_type' => 'real_sap_configuration'];

        return response()->view('workspace.pages.sap', compact('definition', 'tab', 'module', 'preview', 'manage', 'sources', 'selected', 'runs', 'runStorage', 'companies', 'canSync', 'withinContext', 'canReadPartner', 'canBrowseStored', 'storedFilters', 'storedResult', 'storedError', 'partner', 'partnerLookup', 'localCurrency', 'currencyVerified', 'currencyIssue', 'sapWorker', 'canControlProcesses', 'runtimeProcesses', 'cashFlowMaster', 'cashFlowRows', 'cashFlowError', 'cashFlowList', 'globalPeriod'))->header('Cache-Control', 'private, no-store');
    }

    public function partner(Request $request)
    {
        return $this->page($request, config('faros.modules.sap'), 'Data Source');
    }

    public function create(Request $r)
    {
        $credentials = $this->credentialInput($r);

        return $this->change($r, 'Data Source', fn () => app(SapRegistry::class)->create($r->user(), $r->only('company_id', 'company_db', 'base_url') + ['environment' => config('faros.data_partition')], $credentials), 'Source dan kredensial tersimpan terenkripsi. Lanjutkan ke Test Koneksi.');
    }

    public function credentials(Request $r, int $source)
    {
        $credentials = $this->credentialInput($r);

        return $this->change($r, 'Data Source', fn () => app(SapRegistry::class)->credentials($r->user(), $source, $credentials['username'], $credentials['password']), 'Kredensial SAP tersimpan terenkripsi. Jalankan Test Koneksi kembali.');
    }

    public function tls(Request $r, int $source)
    {
        app(AccessControl::class)->authorize($r->user(), 'sap.connection.manage');
        $data = $r->validate(['verify_tls' => ['required', 'boolean']]);

        return $this->change($r, 'Test Koneksi', fn () => app(SapRegistry::class)->tls($r->user(), $source, (bool) $data['verify_tls']), 'Pengaturan TLS tersimpan. Jalankan Test Connection untuk menguji konfigurasi terbaru.');
    }

    private function credentialInput(#[\SensitiveParameter] Request $r): array
    {
        // Remove secrets before any validation redirect or later exception handling.
        $bag = $r->isJson() ? $r->json() : $r->request;
        $credentials = array_intersect_key($bag->all(), array_flip(['username', 'password']));
        foreach (['username', 'password'] as $field) {
            $bag->remove($field);
            $r->query->remove($field);
        }
        app(AccessControl::class)->authorize($r->user(), 'sap.connection.manage');

        return Validator::make($credentials, [
            'username' => ['required', 'string', 'max:128'],
            'password' => ['required', 'string', 'max:1024'],
        ], [], ['username' => 'username SAP', 'password' => 'password SAP'])->validate();
    }

    public function active(Request $r, int $source)
    {
        app(AccessControl::class)->authorize($r->user(), 'sap.connection.manage');
        $data = $r->validate(['is_active' => ['required', 'boolean']]);

        return $this->change($r, 'Data Source', fn () => app(SapRegistry::class)->active($r->user(), $source, (bool) $data['is_active']));
    }

    public function test(Request $r, int $source)
    {
        return $this->change($r, 'Test Koneksi', fn () => app(SapRegistry::class)->test($r->user(), $source));
    }

    public function cashFlowMaster(Request $request, int $source)
    {
        $selected = SapDataSource::where('environment', config('faros.data_partition'))->findOrFail($source);
        $context = $request->attributes->get('faros.context');
        abort_unless(($context['company_id'] ?? $selected->company_id) === $selected->company_id
            && ($context['source_id'] ?? $source) === $source, 403);
        $input = $request->validate(['intent' => ['required', Rule::in(['load', 'refresh'])]]);
        $url = route('workspace.show', ['module' => 'sap', 'tab' => 'Sync Periode', 'source_id' => $source]).'#sap-cash-flow-master';
        try {
            $updated = app(ClosingCashFlowMaster::class)->sync($request->user(), $selected, $input['intent'] === 'refresh');
        } catch (DomainException $e) {
            return redirect()->to($url, 303)->with('control_error', OperationMessage::forCode($e->getMessage()));
        }

        return redirect()->to($url, 303)->with('status', $updated ? 'Master Cash Flow tersimpan.' : 'Master Cash Flow tersimpan dan masih sama.');
    }

    public function sync(Request $r, int $source)
    {
        $access = app(AccessControl::class);
        $intent = $r->validate(['period_action' => ['sometimes', 'required', Rule::in(['stored', 'refresh'])]])['period_action'] ?? null;
        $returnFilters = [];
        $groupsRules = ['groups' => ['required', 'array', 'min:1', 'max:'.count(config('sap.groups'))], 'groups.*' => ['string', 'distinct', Rule::in(array_keys(config('sap.groups')))]];

        $input = $r->only('period_start', 'period_end', 'objects', 'request_key', 'reconciliation_ids');
        if ($intent !== null) {
            $selected = SapDataSource::where('environment', config('faros.data_partition'))->findOrFail($source);
            $context = $r->attributes->get('faros.context');
            abort_unless(($context['company_id'] ?? $selected->company_id) === $selected->company_id
                && ($context['source_id'] ?? $source) === $source, 403);
            $access->authorize($r->user(), $intent === 'stored' ? 'sap.view' : 'sap.sync.execute', $selected->company_id);

            $period = $r->validate($groupsRules + [
                'period_start' => ['required', 'date_format:Y-m-d'],
                'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start', BusinessDate::notAfterToday()],
            ]);
            if ($access->allows($r->user(), 'sap.view', $selected->company_id)) {
                $returnFilters = ['stored' => 'history', 'stored_from' => $period['period_start'],
                    'stored_to' => $period['period_end'], 'stored_groups' => $period['groups']];
            }
            if ($intent === 'stored') {
                return redirect()->route('workspace.show', ['module' => 'sap', 'tab' => 'Sync Periode', 'source_id' => $source] + $returnFilters, 303);
            }
        } elseif (! $access->companyIds($r->user(), 'sap.sync.execute')) {
            $access->authorize($r->user(), 'sap.sync.execute');
        }

        if ($r->has('groups')) {
            $groups = $period['groups'] ?? $r->validate($groupsRules)['groups'];
            $input['objects'] = array_values(array_unique(array_merge(...array_map(fn ($group) => config('sap.groups')[$group], $groups))));
        }

        return $this->change($r, $intent === 'refresh' ? 'Sync Periode' : 'Riwayat',
            fn () => app(SapSync::class)->request($r->user(), $source, $input),
            $intent === 'refresh' ? 'Pembaruan SAP masuk antrean. Pantau progres pada riwayat di bawah.' : null, $returnFilters);
    }

    public function status(Request $r, string $run)
    {
        $access = app(AccessControl::class);
        $ids = $access->companyIds($r->user(), 'sap.view');
        if (! $access->allows($r->user(), 'sap.connection.manage') && ! $ids) {
            $access->authorize($r->user(), 'sap.view');
        }
        $row = SapSyncRun::query()->where('environment', config('faros.data_partition'))->when(! $access->allows($r->user(), 'sap.connection.manage'), fn ($q) => $q->whereIn('company_id', $ids))->findOrFail($run);

        $storage = app(SapSyncStorage::class)->forRuns([$row])[$row->id] ?? null;

        return response()->json(['id' => $row->id, 'status' => $row->status, 'fetched_count' => $row->fetched_count, 'completed_objects' => $row->completed_objects, 'total_objects' => count($row->object_types), 'error_code' => $row->error_code, 'error_message' => $row->error_code ? OperationMessage::forCode($row->error_code) : null, 'storage' => $storage])
            ->header('Cache-Control', 'private, no-store');
    }

    private function change(Request $r, string $tab, callable $callback, ?string $message = null, array $query = [])
    {
        $params = ['module' => 'sap', 'tab' => $tab];
        if ($r->route('source')) {
            $params['source_id'] = $r->route('source');
        }
        $params += $query;
        try {
            $result = $callback();
            if ($result instanceof SapDataSource) {
                $params['source_id'] = $result->id;
            }
        } catch (DomainException $e) {
            app(AuditTrailService::class)->append('sap', 'operation.rejected', 'sap_configuration', actorId: $r->user()->id, after: ['reason_code' => preg_match('/^SAP_[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'SAP_POLICY_REJECTED']);

            return redirect()->route('workspace.show', $params)->with('control_error', OperationMessage::forCode($e->getMessage()));
        }

        return redirect()->route('workspace.show', $params)->with('status', $message ?? ($tab === 'Riwayat' ? 'Permintaan tersimpan. Worker memproses antrean SAP; lihat status aktual di riwayat.' : 'Tindakan selesai. Hasil koneksi tidak menggantikan verifikasi bukti keuangan.'));
    }
}
