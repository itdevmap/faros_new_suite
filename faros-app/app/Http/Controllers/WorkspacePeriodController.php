<?php

namespace App\Http\Controllers;

use App\Http\WorkspacePeriod;
use App\Models\BankAccount;
use App\Models\SapSnapshot;
use App\Services\AccessControl;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Services\Reporting\ReportRegistry;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WorkspacePeriodController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        if ($request->filled('return_route')) {
            return $this->updateGlobal($request);
        }

        $context = $request->validate([
            'module' => ['required', Rule::in(['bank', 'ar', 'ap', 'ar-ap-bank'])],
            'tab' => ['required', 'string', 'max:80'],
            'action' => ['required', Rule::in(['apply', 'release'])],
            'account_id' => ['nullable', 'integer', 'min:1'],
            'company_id' => ['nullable', 'integer', 'min:1'],
            'source_id' => ['nullable', 'integer', 'min:1'],
            'snapshot_id' => ['nullable', 'uuid'],
            'cutoff' => ['nullable', 'date_format:Y-m-d'],
            'currency' => ['nullable', 'regex:/^[A-Z]{3}$/D'],
            'balance_basis' => ['nullable', Rule::in(['snapshot', 'cutoff'])],
        ]);
        $module = $context['module'];
        if ($module === 'ar-ap-bank') {
            // It has a bank-date filter, and must not overwrite the AR/AP invoice-date preference.
            $context['snapshot_id'] = $context['cutoff'] = null;
        }
        $tab = $context['tab'];
        abort_unless(WorkspacePeriod::supports($module, $tab) && in_array($tab, config('faros.modules.'.$module.'.tabs'), true), 404);
        $parameters = ['module' => $module, 'tab' => $tab] + array_filter(Arr::only($context, $module === 'bank'
            ? ['account_id'] : ['company_id', 'source_id', 'snapshot_id', 'cutoff', 'currency', 'balance_basis']));

        if ($module === 'ar-ap-bank' && $tab === 'IP/OP Otomatis' && isset($context['account_id'])) {
            $parameters['account_id'] = $context['account_id'];
        }

        if ($context['action'] === 'release') {
            $request->session()->put(WorkspacePeriod::SESSION_KEY, ['pinned' => false]);
            if ($module === 'ar-ap-bank') {
                $request->session()->forget('faros.invoice_bank_period');
            }
            if (! in_array($module, ['bank', 'ar-ap-bank'], true)) {
                $request->session()->forget(WorkspacePeriod::DOCUMENT_SESSION_KEY);
            }

            return redirect()->route('workspace.show', $parameters);
        }

        $period = $this->selection($request) + ['pinned' => $request->boolean('pinned')];
        ['from' => $from, 'to' => $to] = $period;
        $request->session()->put(WorkspacePeriod::SESSION_KEY, $period['pinned'] ? $period : ['pinned' => false]);
        if (! in_array($module, ['bank', 'ar-ap-bank'], true)) {
            $request->session()->put(WorkspacePeriod::DOCUMENT_SESSION_KEY, $period);
        } elseif ($module === 'bank' && $period['pinned']) {
            $request->session()->forget(WorkspacePeriod::DOCUMENT_SESSION_KEY);
        }
        if ($module === 'ar-ap-bank') {
            $request->session()->put('faros.invoice_bank_period', $period);
        }

        if ($module === 'bank' && isset($context['account_id'], $context['snapshot_id'])) {
            $account = BankAccount::whereKey($context['account_id'])->where('is_active', true)
                ->where('environment', config('faros.data_partition'))
                ->whereIn('company_id', app(AccessControl::class)->companyIds($request->user(), 'bank.match.view'))->first();
            if ($account && SapSnapshot::whereKey($context['snapshot_id'])->where('company_id', $account->company_id)
                ->where('sap_data_source_id', $account->sap_data_source_id)->where('environment', $account->environment)
                ->withRequiredObjects(['JournalEntries', 'ChartOfAccounts'])
                ->where('period_start', '<=', $from)->where('period_end', '>=', $to)->exists()) {
                try {
                    app(SnapshotEvidence::class)->publishedContext($context['snapshot_id'], ['JournalEntries', 'ChartOfAccounts'], $to);
                    $parameters['snapshot_id'] = $context['snapshot_id'];
                } catch (DomainException $error) {
                    if (! in_array($error->getMessage(), ['RECON_SNAPSHOT_STALE', 'RECON_SOURCE_OR_CUTOFF'], true)) {
                        throw $error;
                    }
                }
            }
        }

        return redirect()->route('workspace.show', $parameters + WorkspacePeriod::query($module, $period));
    }

    private function updateGlobal(Request $request): RedirectResponse
    {
        $target = $request->validate([
            'return_route' => ['required', Rule::in(WorkspacePeriod::GLOBAL_ROUTES)],
            'module' => ['required_if:return_route,workspace.show', 'nullable', Rule::in(array_diff(array_keys(config('faros.modules')), ['closing']))],
            'tab' => ['nullable', 'string', 'max:80', Rule::notIn(['Closing Readiness'])],
            'kind' => ['nullable', Rule::in(array_keys(ReportRegistry::KINDS))],
            'action' => ['required', Rule::in(['apply', 'release'])],
            'company_id' => ['nullable', 'integer', 'min:1'],
            'company' => ['nullable', 'regex:/^(all|custom|[1-9][0-9]*)$/D'],
            'company_ids' => ['nullable', 'array', 'max:100'],
            'company_ids.*' => ['integer', 'min:1', 'distinct'],
            'source_id' => ['nullable', 'integer', 'min:1'],
            'account_id' => ['nullable', 'integer', 'min:1'],
            'bank_account_id' => ['nullable', 'integer', 'min:1'],
            'currency' => ['nullable', 'regex:/^[A-Z]{3}$/D'],
            'invoice_module' => ['nullable', Rule::in(['ar', 'ap'])],
            'jenis_dokumen' => ['nullable', Rule::in(['bank', 'kartu-kredit'])],
            'document_type' => ['nullable', Rule::in(['bank_statement', 'credit_card_statement'])],
        ]);

        if ($target['action'] === 'release') {
            $request->session()->forget([WorkspacePeriod::GLOBAL_SESSION_KEY, WorkspacePeriod::SESSION_KEY,
                WorkspacePeriod::DOCUMENT_SESSION_KEY, 'faros.invoice_bank_period']);
        } else {
            $period = $this->selection($request);
            if (CarbonImmutable::parse($period['from'])->diffInDays($period['to']) > 365) {
                throw ValidationException::withMessages(['to' => 'Periode global maksimal 366 hari.']);
            }
            $request->session()->put(WorkspacePeriod::GLOBAL_SESSION_KEY, $period);
        }

        return redirect()->route($target['return_route'], Arr::except($target, ['return_route', 'action']), 303);
    }

    private function selection(Request $request): array
    {
        $today = CarbonImmutable::today('Asia/Jakarta');
        $mode = $request->validate(['period_mode' => ['required', Rule::in(['month', 'range'])]])['period_mode'];
        if ($mode === 'month') {
            $month = $request->validate([
                'month' => ['required', 'date_format:Y-m', 'before_or_equal:'.$today->format('Y-m')],
            ], ['month.before_or_equal' => 'Pilih bulan saat ini atau bulan sebelumnya.'])['month'];
            $start = CarbonImmutable::parse($month.'-01', 'Asia/Jakarta');

            return ['mode' => $mode, 'from' => $start->toDateString(), 'to' => min($start->endOfMonth()->toDateString(), $today->toDateString())];
        }

        return ['mode' => $mode] + $request->validate([
            'from' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today->toDateString()],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.$today->toDateString()],
        ], ['to.after_or_equal' => 'Tanggal Sampai harus sama dengan atau setelah tanggal Dari.']);
    }
}
