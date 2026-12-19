<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\Bank;
use App\Models\BankAccount;
use App\Models\Company;
use App\Models\CreditCardAccount;
use App\Models\CreditCardStatement;
use App\Models\SapDataSource;
use App\Models\SapSyncRun;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\GlobalSourceContext;
use App\Services\Intake\CreditCardAccounts;
use App\Services\Sap\SapBankGl;
use App\Services\Sap\SapAccountDiscovery;
use App\Services\Sap\SapSync;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MasterDataController extends Controller
{
    public static function allowedTabs(User $user): array
    {
        $access = app(AccessControl::class);
        $allowed = [
            'Bank' => $access->allows($user, 'master_bank.view') || $access->allows($user, 'admin.companies'),
            'Rekening Bank' => $access->allows($user, 'admin.companies') || $access->companyIds($user, 'bank.statement.view'),
            'Kartu Kredit' => in_array('credit_card.master.view', $access->permissionCodes($user), true),
        ];

        return array_values(array_filter(config('faros.modules.master-data.tabs'), fn ($tab) => ! empty($allowed[$tab])));
    }

    public function page(Request $request, array $definition, string $tab)
    {
        $access = app(AccessControl::class);
        $tabs = self::allowedTabs($request->user());
        if (! $request->filled('tab') && $tabs) {
            $tab = $tabs[0];
        }
        abort_unless(in_array($tab, $tabs, true), 403);
        $filter = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'bank_id' => ['nullable', 'integer', 'min:1'],
            'edit' => ['nullable', 'integer', 'min:1'],
            'show_account' => ['nullable', 'integer', 'min:1'],
            'candidate' => ['nullable', 'integer', 'min:0', 'max:24'],
        ]);
        $environment = self::environment();
        $manage = $access->allows($request->user(), 'admin.companies');
        $showAccountId = isset($filter['show_account']) ? (int) $filter['show_account'] : null;
        abort_if($showAccountId !== null && ($tab !== 'Rekening Bank' || ! $manage), 403);
        $revealedAccountNumber = null;
        $manageBank = $access->allows($request->user(), 'master_bank.manage');
        $viewIds = $access->companyIds($request->user(), $tab === 'Kartu Kredit' ? 'credit_card.master.view' : 'bank.statement.view');
        $cardManageIds = $access->companyIds($request->user(), 'credit_card.master.manage');
        $context = app(GlobalSourceContext::class)->current();
        $companyQuery = Company::where('is_active', true)
            ->when($tab === 'Kartu Kredit' || ! $manage, fn ($q) => $q->whereIn('id', $viewIds))
            ->when($context['company_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->orderBy('company_code');
        $companies = $tab === 'Bank' ? collect() : $companyQuery->get();
        $sources = $tab === 'Bank' ? collect() : SapDataSource::whereIn('company_id', $companies->pluck('id'))
            ->where('environment', $environment)->where('is_active', true)
            ->select(['id', 'company_id', 'company_db', 'environment', 'version', 'last_test_at'])
            ->selectRaw('credentials IS NOT NULL AS has_credentials')->orderBy('id')->get();
        $operational = true;
        $banks = Bank::orderBy('name')->get();
        $activeBanks = $banks->where('is_active', true);
        $workspaceModule = 'master-data';
        $preview = [];
        $edit = null;
        $bankCodeLocked = false;
        $accountPage = null;
        $records = null;
        if ($tab === 'Bank') {
            $query = Bank::orderBy('code');
            if (isset($filter['edit'])) {
                abort_unless($manageBank, 403);
                $edit = Bank::findOrFail($filter['edit']);
                $bankCodeLocked = self::bankCodeUsed($edit);
            }
            $query->when($filter['q'] ?? null, fn ($q, $search) => $q->where(fn ($b) => $b->where('code', 'like', '%'.$search.'%')->orWhere('name', 'like', '%'.$search.'%')));
        } elseif ($tab === 'Rekening Bank') {
            $accounts = BankAccount::query()->with('bank')->whereIn('company_id', $companies->modelKeys())
                ->where('environment', $environment);
            if (isset($filter['edit'])) {
                abort_unless($manage, 403);
                $edit = (clone $accounts)->findOrFail($filter['edit']);
            }
            $accountPage = $accounts->when($filter['status'] ?? null, fn ($q, $status) => $q->where('is_active', $status === 'active'))
                ->when($filter['bank_id'] ?? null, fn ($q, $id) => $q->where('bank_id', $id))
                ->when($filter['q'] ?? null, fn ($q, $term) => $q->where(fn ($match) => $match
                    ->where('bank_code', 'like', '%'.$term.'%')
                    ->orWhere('last_four', $term)
                    ->orWhereHas('bank', fn ($bank) => $bank->where('name', 'like', '%'.$term.'%'))))
                ->orderBy('id')->paginate(25)->appends($request->except('show_account'));
            if ($showAccountId !== null) {
                $visibleAccount = $accountPage->getCollection()->find($showAccountId);
                abort_unless($visibleAccount, 404);

                $revealedAccountNumber = $visibleAccount->readAccountNumber();
                if ($revealedAccountNumber !== null) {
                    app(AuditTrailService::class)->append('master_data', 'bank_account.number_viewed', 'bank_account',
                        $visibleAccount->id, $request->user()->id, $visibleAccount->company_id);
                }
            }
        } else {
            $query = CreditCardAccount::query()->with(['bank', 'company'])->whereIn('company_id', $companies->modelKeys())
                ->where('environment', $environment)->orderBy('name');
            if (isset($filter['edit'])) {
                $edit = (clone $query)->whereIn('company_id', $cardManageIds)->findOrFail($filter['edit']);
            }
            $query->when($filter['q'] ?? null, fn ($q, $search) => $q->where(fn ($c) => $c->where('name', 'like', '%'.$search.'%')->orWhere('last_four', $search)))
                ->when($filter['bank_id'] ?? null, fn ($q, $id) => $q->where('bank_id', $id));
        }
        if (isset($query)) {
            $records = $query->when($filter['status'] ?? null, fn ($q, $status) => $q->where('is_active', $status === 'active'))
                ->paginate(25)->withQueryString();
        }

        $discoverySources = collect();
        $discoveryResult = $discoveryCandidate = $discoveryLatest = $discoveryRun = $discoveryProgress = null;
        $discoveryCanManage = false;
        $discoverySyncCompanyIds = [];
        $coaDisplayCodes = [];
        if ($tab !== 'Bank') {
            $discovery = app(SapAccountDiscovery::class);
            $coaDisplayCodes = $discovery->displayCodes(($accountPage ?? $records)->getCollection(), $sources);
            $kind = $tab === 'Kartu Kredit' ? 'card' : 'bank';
            $allowedKinds = $companies->mapWithKeys(fn ($company) => [$company->id => $discovery->kinds($request->user(), $company->id)]);
            $discoveryCanManage = ($kind === 'bank' && $discovery->allowed($request->user()))
                || $allowedKinds->contains(fn ($kinds) => in_array($kind, $kinds, true));
            $discoverySources = $sources->filter(fn ($source) => in_array($kind, $allowedKinds[$source->company_id], true)
                && (empty($context['source_id']) || $context['source_id'] === $source->id));
            $discoverySyncCompanyIds = $access->companyIds($request->user(), 'sap.sync.execute');
            if ($runId = $request->session()->get('coa_discovery_run')) {
                $run = SapSyncRun::where('actor_id', $request->user()->id)->whereKey($runId)->first();
                $runSource = $discoverySources->firstWhere('id', $run?->sap_data_source_id);
                if ($runSource && $run->source_version === $runSource->version && $run->company_id === $runSource->company_id
                    && $run->company_db === $runSource->company_db && $run->environment === $runSource->environment
                    && in_array($run->company_id, $discoverySyncCompanyIds, true)
                    && in_array(SapSync::COA_DISCOVERY[$run->coverage_mode] ?? null, $allowedKinds[$run->company_id], true)) {
                    $discoveryRun = $run;
                    $discoveryProgress = $discovery->progress($run, $allowedKinds[$run->company_id]);
                }
            }
            $stored = $request->session()->get('coa_discovery');
            $storedSource = $discoverySources->firstWhere('id', $stored['source_id'] ?? null);
            if ($storedSource && $storedSource->version === ($stored['source_version'] ?? null)
                && ! array_diff($stored['kinds'] ?? ['bank', 'card'], $allowedKinds[$storedSource->company_id])) {
                $discoveryResult = $stored;
                if (! in_array($storedSource->company_id, $cardManageIds, true)) {
                    $discoveryResult['review'] = array_filter($stored['review'], fn ($candidate) => $candidate['kind'] === 'bank');
                }
                $candidate = $discoveryResult['review'][$filter['candidate'] ?? -1] ?? null;
                if ($candidate && $candidate['kind'] === ($tab === 'Kartu Kredit' ? 'card' : 'bank')) {
                    $discoveryCandidate = $candidate + ['source_id' => $storedSource->id, 'company_id' => $storedSource->company_id];
                }
            }
            $summarySource = $storedSource ?? ($discoverySources->count() === 1 ? $discoverySources->first() : null);
            if ($summarySource && ! $discoveryResult && ! $discoveryRun) {
                $discoveryLatest = AuditEvent::where('entity_type', 'sap_data_source')->where('entity_id', (string) $summarySource->id)
                    ->where('company_id', $summarySource->company_id)
                    ->where('actor_id', $request->user()->id)
                    ->whereIn('action', ['sap_discovery.completed', 'sap_discovery.failed'])->orderByDesc('sequence')->first();
                $scope = explode('_and_', $discoveryLatest?->after_data['status'] ?? '');
                if ($discoveryLatest?->action === 'sap_discovery.completed' && array_diff($scope, $allowedKinds[$summarySource->company_id])) {
                    $discoveryLatest = null;
                }
            }
        }

        $view = compact('definition', 'tab', 'tabs', 'filter', 'environment',
            'manage', 'manageBank', 'cardManageIds', 'companies', 'sources', 'operational', 'banks', 'activeBanks',
            'workspaceModule', 'preview', 'edit', 'accountPage', 'records', 'bankCodeLocked', 'showAccountId', 'revealedAccountNumber',
            'discoverySources', 'discoveryResult', 'discoveryCandidate', 'discoveryLatest', 'discoveryCanManage',
            'discoveryRun', 'discoveryProgress', 'discoverySyncCompanyIds', 'coaDisplayCodes');

        return $showAccountId === null
            ? view('workspace.pages.master-data', $view)
            : response()->view('workspace.pages.master-data', $view)->header('Cache-Control', 'private, no-store');
    }

    public function bank(Request $request, ?int $bank = null)
    {
        $access = app(AccessControl::class);
        $access->authorize($request->user(), 'master_bank.manage');
        $data = $request->validate([
            'code' => ['required', 'regex:/^[A-Z0-9_-]{2,32}$/D', $bank ? Rule::unique('banks')->ignore($bank) : Rule::unique('banks')],
            'name' => ['required', 'string', 'max:120'],
            'is_active' => ['required', 'boolean'],
        ]);
        DB::transaction(function () use ($request, $access, $data, $bank) {
            $access->lockForMutation($request->user(), 'master_bank.manage');
            $record = $bank ? Bank::query()->lockForUpdate()->findOrFail($bank) : new Bank;
            if ($bank && $record->code !== $data['code'] && self::bankCodeUsed($record)) {
                throw ValidationException::withMessages(['code' => 'Kode bank yang dipakai rekening atau kartu tidak dapat diubah.']);
            }
            $record->fill($data);
            $changed = array_keys($record->getDirty());
            $record->save();
            self::audit($request, 'bank.saved', 'bank', $record->id, null, $changed);
        }, 3);

        return $this->backTo('Bank');
    }

    public function bankStatus(Request $request, int $bank)
    {
        $access = app(AccessControl::class);
        $access->authorize($request->user(), 'master_bank.manage');
        $data = $request->validate(['is_active' => ['required', 'boolean'], 'expected_active' => ['required', 'boolean']]);
        DB::transaction(function () use ($request, $access, $bank, $data) {
            $access->lockForMutation($request->user(), 'master_bank.manage');
            $record = Bank::lockForUpdate()->findOrFail($bank);
            abort_unless($record->is_active === (bool) $data['expected_active'], 409, 'Status bank telah berubah. Muat ulang halaman.');
            if ($record->is_active !== (bool) $data['is_active']) {
                $record->update(['is_active' => (bool) $data['is_active']]);
                self::audit($request, 'bank.status_changed', 'bank', $bank, null, ['is_active']);
            }
        }, 3);

        return $this->backTo('Bank');
    }

    public function link(Request $request, int $account)
    {
        $access = app(AccessControl::class);
        $access->authorize($request->user(), 'admin.companies');
        $data = $request->validate(['bank_id' => ['required', 'integer', 'min:1'], 'expected_bank_id' => ['nullable', 'integer', 'min:1']]);
        DB::transaction(function () use ($request, $access, $data, $account) {
            $access->lockForMutation($request->user(), 'admin.companies');
            $bank = Bank::where('is_active', true)->lockForUpdate()->findOrFail($data['bank_id']);
            $record = BankAccount::where('environment', self::environment())->lockForUpdate()->findOrFail($account);
            abort_if(array_key_exists('expected_bank_id', $data) && (int) $record->bank_id !== (int) $data['expected_bank_id'], 409, 'Pemetaan bank telah berubah. Muat ulang halaman.');
            if ($record->bank_id !== $bank->id) {
                $record->update(['bank_id' => $bank->id]);
                self::audit($request, 'bank_account.bank_linked', 'bank_account', $record->id, $record->company_id, ['bank_id']);
            }
        }, 3);

        return $this->backTo('Rekening Bank');
    }

    public function card(Request $request, ?int $card = null)
    {
        $user = $request->user();
        $access = app(AccessControl::class);
        $environment = self::environment();
        $record = $card ? CreditCardAccount::where('environment', $environment)->findOrFail($card) : null;
        $data = $request->validate([
            'company_id' => ['required', 'integer', 'min:1'],
            'bank_id' => ['required', 'integer', 'min:1'],
            'card_name' => ['required', 'string', 'max:80', 'not_regex:/\d(?:[\s.-]*\d){11}/u'],
            'last_four' => ['required', 'regex:/^[0-9]{4}$/D'],
            'currency_code' => ['required', 'regex:/^[A-Z]{3}$/D'],
            'sap_data_source_id' => ['nullable', 'integer', 'min:1'],
            'gl_account' => ['nullable', 'regex:/^[A-Za-z0-9_.-]{1,64}$/D', 'not_regex:/\d(?:[-.]*\d){11}/'],
            'is_active' => ['required', 'boolean'],
            'version' => [$card ? 'required' : 'nullable', 'integer', 'min:1'],
        ]);
        $company = (int) $data['company_id'];
        $access->authorize($user, 'credit_card.master.manage', $record?->company_id ?? $company);
        abort_unless(! $record || $record->company_id === $company, 404);

        $sourceId = (int) ($data['sap_data_source_id'] ?? 0);
        $source = $sourceId ? SapDataSource::where('company_id', $company)->where('environment', $environment)
            ->where('is_active', true)->findOrFail($sourceId) : null;
        $context = app(GlobalSourceContext::class)->current();
        abort_unless(empty($context['source_id']) || $context['source_id'] === $source?->id, 404);

        $gl = $data['gl_account'] ?? null;
        $changedGl = $gl !== $record?->gl_account || $sourceId !== (int) $record?->sap_data_source_id || $data['currency_code'] !== $record?->currency_code;
        $proof = null;
        if ($gl && $changedGl) {
            abort_unless($source, 422, 'Pilih sumber SAP untuk memvalidasi GL.');
            try {
                $proof = app(SapBankGl::class)->verify($user, $company, $environment, $source->id, $data['currency_code'], $gl, 'card');
            } catch (DomainException) {
                throw ValidationException::withMessages(['gl_account' => 'Pemetaan SAP tidak dapat diverifikasi.']);
            }
        }

        DB::transaction(function () use ($access, $user, $data, $company, $environment, $source, $gl, $proof, $record, $changedGl) {
            $access->lockForMutation($user, 'credit_card.master.manage', $company);
            $bank = Bank::lockForUpdate()->findOrFail($data['bank_id']);
            $card = $record ? CreditCardAccount::lockForUpdate()->findOrFail($record->id) : new CreditCardAccount;
            abort_if($record && $card->version !== (int) $data['version'], 409, 'Muat ulang kartu sebelum menyimpan.');
            abort_unless($bank->is_active || ($record && (int) $card->bank_id === $bank->id && (! $data['is_active'] || $card->is_active)), 422, 'Pilih bank aktif.');
            if ($source) {
                $current = SapDataSource::where('company_id', $company)->where('environment', $environment)
                    ->where('is_active', true)->lockForUpdate()->findOrFail($source->id);
                abort_unless($current->version === $source->version, 409, 'Sumber SAP berubah.');
                if ($gl && $data['is_active'] && ($changedGl || ! $card->exists || ! $card->is_active)) {
                    try {
                        app(SapBankGl::class)->assertUnclaimed($current, $gl, $card);
                    } catch (DomainException) {
                        throw ValidationException::withMessages(['gl_account' => 'Akun GL sudah dipakai oleh rekening atau kartu aktif pada sumber ini.']);
                    }
                }
            }
            if ($proof) {
                app(SapBankGl::class)->assertCurrent($user, $proof);
            }
            if ($record && CreditCardStatement::where('credit_card_account_id', $card->id)->exists()) {
                foreach (['bank_id', 'last_four', 'currency_code', 'sap_data_source_id'] as $field) {
                    $value = $field === 'sap_data_source_id' ? $source?->id : $data[$field];
                    abort_if((string) $value !== (string) $card->{$field}, 409, 'Identitas kartu dengan dokumen tersimpan harus dipertahankan. Buat kartu baru untuk identitas baru.');
                }
            }
            app(CreditCardAccounts::class)->save($user, $card, array_intersect_key($data, array_flip(['last_four', 'currency_code', 'bank_id', 'is_active'])) + [
                'name' => $data['card_name'], 'company_id' => $company, 'environment' => $environment, 'sap_data_source_id' => $source?->id,
                'gl_account' => $gl,
            ]);
        }, 3);

        return $this->backTo('Kartu Kredit');
    }

    public static function environment(): string
    {
        return app(GlobalSourceContext::class)->current()['environment'] ?? (config('faros.data_partition'));
    }

    private static function bankCodeUsed(Bank $bank): bool
    {
        return BankAccount::withoutGlobalScope('workspace_source')->where('bank_id', $bank->id)
            ->orWhere('bank_code', $bank->code)->exists()
            || CreditCardAccount::withoutGlobalScope('workspace_source')->where('bank_id', $bank->id)->exists();
    }

    private static function audit(Request $request, string $action, string $entity, int $id, ?int $company, array $fields): void
    {
        app(AuditTrailService::class)->append('master_data', $action, $entity, $id, $request->user()->id, $company,
            after: ['changed_fields' => $fields]);
    }

    private function backTo(string $tab)
    {
        return redirect()->route('workspace.show', ['module' => 'master-data', 'tab' => $tab])
            ->with('status', 'Perubahan tersimpan.');
    }
}
