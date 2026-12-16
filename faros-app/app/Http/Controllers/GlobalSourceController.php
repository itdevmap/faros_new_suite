<?php

namespace App\Http\Controllers;

use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Services\AuditTrailService;
use App\Services\GlobalSourceContext;
use App\Support\StatementPage;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GlobalSourceController extends Controller
{
    public function index(Request $request)
    {
        try {
            $context = app(GlobalSourceContext::class)->resolve($request);
        } catch (DomainException) {
            $context = null;
        }
        $request->attributes->set('faros.context', $context);
        $source = ! empty($context['source_id']) ? SapDataSource::find($context['source_id']) : null;
        $snapshotCount = $source ? SapSnapshot::withoutGlobalScope('workspace_source')->where('sap_data_source_id', $source->id)
            ->where('company_id', $source->company_id)->where('company_db', $source->company_db)->where('environment', $source->environment)->count() : 0;
        $preview = ['company' => 'Sesuai sumber global', 'as_of' => now('Asia/Jakarta')->toDateString()];
        $operational = true;

        return view('workspace.global-source', compact('context', 'source', 'snapshotCount', 'preview', 'operational'));
    }

    public function update(Request $request)
    {
        $data = $request->validate(['source_choice' => ['required', 'string', 'max:80'], 'context_company_id' => ['nullable', 'integer', 'min:1'], 'return_page' => ['nullable', Rule::in(['dashboard', 'dashboard-bank', 'workspace', 'reports', 'context'])], 'return_module' => ['nullable', Rule::in(array_keys(config('faros.modules')))], 'return_tab' => ['nullable', 'string', 'max:80']]);
        try {
            $context = app(GlobalSourceContext::class)->select($request->user(), $data['source_choice'], isset($data['context_company_id']) ? (int) $data['context_company_id'] : null);
        } catch (DomainException $error) {
            app(AuditTrailService::class)->append('workspace', 'source_context.rejected', 'workspace', actorId: $request->user()->id, after: ['reason_code' => $error->getMessage()]);

            return redirect()->route('context.index')->with('control_error', 'Sumber tidak tersedia atau tidak sesuai hak akses/perusahaan. Pilih ulang.');
        }
        app(AuditTrailService::class)->append('workspace', 'source_context.changed', 'workspace', actorId: $request->user()->id, companyId: $context['company_id'], after: ['source_id' => $context['source_id'], 'environment' => $context['environment'], 'status' => $context['mode']]);
        $request->session()->put(GlobalSourceContext::KEY, $context);
        $request->session()->forget('faros.context_invalid');

        $page = $data['return_page'] ?? null;
        $target = match ($page) {
            'dashboard-bank' => 'dashboard.bank-consolidation','dashboard' => 'dashboard','reports' => 'reports.index',default => 'context.index'
        };
        $parameters = [];
        if ($page === 'workspace' && isset($data['return_module'])) {
            $target = 'workspace.show';
            $parameters['module'] = $data['return_module'];
            $definition = config('faros.modules.'.$data['return_module']);
            $tabs = $definition['tabs'];
            $tab = $data['return_tab'] ?? null;
            if ($data['return_module'] === 'statements' && $tab !== null) {
                $tabs = StatementPage::routes(StatementPage::navigationFor($request->user(), $definition));
                $tab = StatementPage::tab($tab);
            }
            if (in_array($tab, $tabs, true)) {
                $parameters['tab'] = $tab;
            }
        }

        return redirect()->route($target, $parameters)->with('status', 'Sumber global diterapkan. Pilihan rekening, dokumen dan filter sumber lama direset; tab yang relevan dipertahankan. Tidak ada sinkronisasi atau posting SAP otomatis.');
    }
}
