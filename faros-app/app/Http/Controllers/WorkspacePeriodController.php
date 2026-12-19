<?php

namespace App\Http\Controllers;

use App\Http\WorkspacePeriod;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class WorkspacePeriodController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $context = $request->validate([
            'module' => ['required', Rule::in(['bank', 'ar', 'ap'])],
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
        $tab = $context['tab'];
        abort_unless(WorkspacePeriod::supports($module, $tab) && in_array($tab, config('faros.modules.'.$module.'.tabs'), true), 404);
        $parameters = ['module' => $module, 'tab' => $tab] + array_filter(Arr::only($context, $module === 'bank'
            ? ['account_id'] : ['company_id', 'source_id', 'snapshot_id', 'cutoff', 'currency', 'balance_basis']));

        if ($context['action'] === 'release') {
            $request->session()->put(WorkspacePeriod::SESSION_KEY, ['pinned' => false]);
            if ($module !== 'bank') {
                $request->session()->forget(WorkspacePeriod::DOCUMENT_SESSION_KEY);
            }

            return redirect()->route('workspace.show', $parameters);
        }

        $today = CarbonImmutable::today('Asia/Jakarta');
        $mode = $request->validate(['period_mode' => ['required', Rule::in(['month', 'range'])]])['period_mode'];
        if ($mode === 'month') {
            $month = $request->validate([
                'month' => ['required', 'date_format:Y-m', 'before_or_equal:'.$today->format('Y-m')],
            ], ['month.before_or_equal' => 'Pilih bulan saat ini atau bulan sebelumnya.'])['month'];
            $start = CarbonImmutable::parse($month.'-01', 'Asia/Jakarta');
            $from = $start->toDateString();
            $to = min($start->endOfMonth()->toDateString(), $today->toDateString());
        } else {
            $range = $request->validate([
                'from' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today->toDateString()],
                'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.$today->toDateString()],
            ], ['to.after_or_equal' => 'Tanggal Sampai harus sama dengan atau setelah tanggal Dari.']);
            [$from, $to] = [$range['from'], $range['to']];
        }

        $period = compact('mode', 'from', 'to') + ['pinned' => $request->boolean('pinned')];
        $request->session()->put(WorkspacePeriod::SESSION_KEY, $period['pinned'] ? $period : ['pinned' => false]);
        if ($module !== 'bank') {
            $request->session()->put(WorkspacePeriod::DOCUMENT_SESSION_KEY, $period);
        } elseif ($period['pinned']) {
            $request->session()->forget(WorkspacePeriod::DOCUMENT_SESSION_KEY);
        }

        return redirect()->route('workspace.show', $parameters + WorkspacePeriod::query($module, $period));
    }
}
