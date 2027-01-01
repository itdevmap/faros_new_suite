<?php

namespace App\Http\Middleware;

use App\Http\WorkspacePeriod;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\GlobalSourceContext;
use App\Services\Uat\UatRuntime;
use App\Models\FarosUatBatch;
use Closure;
use DomainException;
use Illuminate\Http\Request;

class ApplyGlobalSource
{
    public function handle(Request $request, Closure $next)
    {
        if (config('faros.e2e_uat') && $request->user() && ! $request->is('logout')) {
            return app(UatRuntime::class)->exclusive(function () use ($request, $next) {
                $batch = FarosUatBatch::where('state', 'active')->first();
                abort_unless($batch && in_array($request->user()->id, array_values($batch->actors ?? []), true), 403);

                return $this->scoped($request, $next);
            });
        }

        return $this->scoped($request, $next);
    }

    private function scoped(Request $request, Closure $next)
    {
        if (! $request->user() || $request->is('context', 'context/source', 'logout')) {
            return $next($request);
        }
        if ($request->is('closing', 'closing/*')) {
            // Reject malformed Closing scope before existing scalar context comparisons.
            $request->validate(['environment' => 'nullable|string|in:Testing,Production', 'source_id' => 'nullable|integer|min:1',
                'sap_data_source_id' => 'nullable|integer|min:1', 'company_id' => 'nullable|integer|min:1', 'company' => 'nullable|integer|min:1',
                'company_ids' => 'nullable|array|max:100', 'company_ids.*' => 'integer|min:1|distinct']);
        }
        try {
            $context = app(GlobalSourceContext::class)->resolve($request);
        } catch (DomainException) {
            $request->session()->forget(GlobalSourceContext::KEY);
            $request->session()->put('faros.context_invalid', true);
            app(AuditTrailService::class)->append('workspace', 'source_context.invalidated', 'workspace', actorId: $request->user()->id, after: ['reason_code' => 'CONTEXT_STALE']);

            return $request->isMethod('GET') ? redirect()->route('context.index')->with('control_error', 'Sumber atau hak akses berubah. Pilih ulang sumber global.') : response('Sumber global berubah. Muat ulang dan pilih sumber.', 409);
        }
        if ($request->session()->get('faros.context_invalid')) {
            return $request->isMethod('GET') ? redirect()->route('context.index') : response('Pilih ulang sumber global.', 409);
        }
        if ($context === null && $request->isMethod('GET') && $request->is('closing', 'closing/*')
            && app(AccessControl::class)->companyIds($request->user(), 'closing.view')) {
            $context = app(GlobalSourceContext::class)->select($request->user(), 'faros', null);
        }
        // The effective read scope must match the applied global selection.
        // Cross-company consolidation is explicit via FAROS/all permitted companies.
        $request->attributes->set('faros.context', $context);
        $module = $request->route('module');
        $financial = $request->is('dashboard', 'dashboard/konsolidasi-saldo-bank', 'reports', 'reports/*', 'management/*', 'closing', 'closing/*', 'master-data/rekening/*',
            'master-data/kartu', 'master-data/kartu/*', 'master-data/coa-discovery', 'master-data/coa-discovery/*', 'credit-card-documents/*', 'intake/*', 'parsing/*',
            'statements/*', 'bank/*', 'documents/*', 'reconciliation/*', 'working-capital/*', 'capital/*', 'cash/*',
            'gmail/*', 'control/approval/*', 'control/approval-policies', 'control/approval-policies/*', 'sap/runs/*', 'sap/sources/*/sync', 'sap/sources/*/cash-flow-master')
            || in_array($module, ['statements', 'bank', 'ar', 'ap', 'ar-ap-bank', 'closing', 'working-capital', 'master-data'], true);
        $request->attributes->set('faros.scope_financial', $financial);
        // Legacy GET links resolve to the same page. A former simulation write is refused.
        if (! $request->isMethod('GET') && $request->input('mode') === 'preview') {
            return response('Permintaan memakai mode yang sudah tidak tersedia.', 409);
        }
        $request->query->remove('mode');
        if ($financial) {
            $partition = config('faros.data_partition');
            // Worker startup validates that callers cannot provide runtime settings.
            $workerStart = $request->routeIs('bank.worker.start');
            $expected = $workerStart ? [] : ['environment' => $partition];
            if ($context['company_id'] ?? null) {
                $expected += ['company_id' => $context['company_id'], 'company' => (string) $context['company_id'], 'company_ids' => [$context['company_id']]];
            }
            if ($context['source_id'] ?? null) {
                $expected += ['source_id' => $context['source_id']];
            }
            foreach (['environment', 'company_id', 'company', 'company_ids', 'source_id', 'sap_data_source_id'] as $key) {
                $target = $key === 'sap_data_source_id' ? ($context['source_id'] ?? null) : ($expected[$key] ?? null);
                if ($target === null || ! $request->filled($key)) {
                    continue;
                }
                $supplied = $request->input($key);
                $matches = is_array($target)
                    ? is_array($supplied) && array_map('intval', $supplied) === $target
                    : is_scalar($supplied) && (string) $supplied === (string) $target;
                if (! $matches) {
                    return response('Filter berbeda dari sumber global. Gunakan pilihan Sumber di bagian atas.', 409);
                }
            }
            $readOnlyPost = $request->is('intake/sap-bank-gl');
            if ($context && ! $request->isMethod('GET') && ! $readOnlyPost && $request->input('_source_revision') !== $context['revision']) {
                return response('Halaman memakai sumber lama. Muat ulang sebelum menyimpan.', 409);
            }
            if ($request->isMethod('GET')) {
                if ($module === 'closing' || $request->is('reports/*', 'management/*') || ($request->is('reports') && $request->input('kind') === 'working_capital')) {
                    unset($expected['source_id']);
                    $request->query->remove('source_id');
                }
                $request->query->add($expected);
            } else {
                if (! $workerStart) {
                    $request->merge(['environment' => $partition]);
                }
                if ($request->is('reports') && $request->input('kind') === 'working_capital') {
                    $request->request->remove('source_id');
                }
            }
        }
        if ($module === 'sap' && ($context['source_id'] ?? null) && ! $request->filled('source_id')) {
            $request->query->set('source_id', $context['source_id']);
        }

        WorkspacePeriod::applyGlobalRoute($request);

        return $next($request);
    }
}
