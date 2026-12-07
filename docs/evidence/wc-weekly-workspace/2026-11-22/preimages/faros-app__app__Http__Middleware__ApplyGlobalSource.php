<?php

namespace App\Http\Middleware;

use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\GlobalSourceContext;
use Closure;
use DomainException;
use Illuminate\Http\Request;

class ApplyGlobalSource
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->user() || $request->is('context', 'context/source', 'logout')) {
            return $next($request);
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
        // Ringkasan is an authorized multi-company bank-position READ, independent
        // of the session's single-source operational workspace. Never applies to
        // writes, preview, other tabs, or other modules; the stored context stays intact.
        if ($context && $context['mode'] === 'operational' && $request->isMethod('GET')
            && $request->routeIs('workspace.show') && $request->route('module') === 'working-capital'
            && $request->query('tab', 'Ringkasan') === 'Ringkasan') {
            if ($request->filled('company_ids') && ! is_array($request->input('company_ids'))) {
                return response('Filter perusahaan tidak sesuai sumber global.', 409);
            }
            $request->attributes->set('faros.ringkasan_session_context', $context);
            $context = array_replace($context, ['company_id' => null, 'source_id' => null]);
            unset($context['source_version']);
        }
        $request->attributes->set('faros.context', $context);
        if (! $context) {
            return $next($request);
        }
        $module = $request->route('module');
        $financialPage = $request->is('dashboard', 'reports', 'reports/*', 'management/*') || in_array($module, ['statements', 'bank', 'ar', 'ap', 'working-capital'], true);
        $financial = $financialPage || $request->is('intake/*', 'parsing/*', 'statements/*', 'bank/*', 'documents/*', 'reconciliation/*', 'working-capital/*', 'capital/*', 'cash/*', 'gmail/*', 'sap/runs/*', 'sap/sources/*/sync');
        $request->attributes->set('faros.scope_financial', $financial && $context['mode'] === 'operational');
        if ($financial && $context['mode'] === 'preview' && ! $request->isMethod('GET')) {
            return response('Pilih sumber operasional global sebelum memproses data nyata.', 409);
        }
        if ($financial && $context['mode'] === 'preview' && ($request->is('reports/*', 'management/*') || ! $financialPage)) {
            return redirect()->route('dashboard');
        }
        if ($financial && $context['mode'] === 'operational') {
            $expected = ['environment' => $context['environment']];
            if ($context['company_id']) {
                $expected += ['company_id' => $context['company_id'], 'company' => (string) $context['company_id'], 'company_ids' => [$context['company_id']]];
            }
            if ($context['source_id']) {
                $expected += ['source_id' => $context['source_id']];
            }
            foreach (['environment', 'company_id', 'company', 'company_ids', 'source_id', 'sap_data_source_id'] as $key) {
                $target = $key === 'sap_data_source_id' ? $context['source_id'] : ($expected[$key] ?? null);
                if (is_array($target) && $request->filled($key) && ! is_array($request->input($key))) {
                    return response('Filter perusahaan tidak sesuai sumber global.', 409);
                }
                if ($target !== null && $request->filled($key) && json_encode(is_array($target) ? array_map('intval', $request->input($key)) : (string) $request->input($key)) !== json_encode(is_array($target) ? $target : (string) $target)) {
                    return response('Filter berbeda dari sumber global. Gunakan pilihan Sumber di bagian atas.', 409);
                }
            }
            $readOnlyPost = $request->is('intake/sap-bank-gl');
            if (! $request->isMethod('GET') && ! $readOnlyPost && $request->input('_source_revision') !== $context['revision']) {
                return response('Halaman memakai sumber lama. Muat ulang sebelum menyimpan.', 409);
            }
            if ($request->isMethod('GET')) {
                if ($request->is('reports', 'reports/*') && $request->input('kind') === 'working_capital') {
                    unset($expected['source_id']);
                    $request->query->remove('source_id');
                }
                $request->query->add($expected);
            } elseif ($request->is('reports') && $request->input('kind') === 'working_capital') {
                $request->request->remove('source_id');
            }
        }
        if ($financialPage && $request->isMethod('GET')) {
            $request->query->set('mode', $context['mode']);
            if ($request->is('dashboard') && $context['mode'] === 'operational' && ! app(AccessControl::class)->companyIds($request->user(), 'reports.view')) {
                return redirect()->route('context.index');
            }
        }
        if ($module === 'sap' && $context['source_id']) {
            $request->query->set('source_id', $context['source_id']);
        }

        return $next($request);
    }
}
