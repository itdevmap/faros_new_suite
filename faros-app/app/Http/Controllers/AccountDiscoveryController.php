<?php

namespace App\Http\Controllers;

use App\Models\SapDataSource;
use App\Models\SapSyncRun;
use App\Services\AccessControl;
use App\Services\GlobalSourceContext;
use App\Services\Sap\SapAccountDiscovery;
use App\Services\Sap\SapSync;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class AccountDiscoveryController extends Controller
{
    public function __invoke(Request $request, SapAccountDiscovery $discovery)
    {
        $data = $request->validate([
            'source_id' => ['required', 'integer', 'min:1'],
            'tab' => ['required', Rule::in(['Rekening Bank', 'Kartu Kredit'])],
            'operation' => ['required', Rule::in(['preview', 'apply', 'refresh'])],
            'review_page' => ['nullable', 'integer', 'min:1', 'max:400'],
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'bank_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        abort_unless(in_array($data['tab'], MasterDataController::allowedTabs($request->user()), true), 403);
        $kind = $data['tab'] === 'Rekening Bank' ? 'bank' : 'card';
        $context = app(GlobalSourceContext::class)->current();
        $source = SapDataSource::where('environment', MasterDataController::environment())
            ->when($context['company_id'] ?? null, fn ($q, $company) => $q->where('company_id', $company))
            ->findOrFail($data['source_id']);

        $back = redirect()->route('workspace.show', ['module' => 'master-data', 'tab' => $data['tab']]
            + array_intersect_key($data, array_flip(['q', 'status', 'bank_id', 'page'])));
        try {
            if ($data['operation'] === 'refresh') {
                $discovery->authorizeSource($request->user(), $source, $kind);
                $today = now('UTC')->toDateString();
                $run = app(SapSync::class)->request($request->user(), $source->id, [
                    'coverage_mode' => 'coa_'.$kind.'_discovery',
                    'period_start' => $today,
                    'period_end' => $today,
                    'objects' => ['ChartOfAccounts'],
                    'request_key' => (string) Str::uuid(),
                ]);
                $request->session()->forget('coa_discovery');
                $request->session()->put('coa_discovery_run', $run->id);

                return $request->expectsJson() ? response()->json(['run_id' => $run->id, 'status' => 'queued'], 202)
                    ->header('Cache-Control', 'private, no-store') : $back;
            }
            $result = $discovery->run($request->user(), $source, $data['operation'] === 'preview',
                page: (int) ($data['review_page'] ?? 1), kind: $kind);
        } catch (DomainException $failure) {
            $request->session()->forget('coa_discovery');
            $message = match ($failure->getMessage()) {
                'SAP_SOURCE_NOT_READY', 'DISCOVERY_SOURCE_UNAVAILABLE' => 'Sumber SAP tidak aktif, berubah, atau koneksinya belum siap.',
                'SAP_SYNC_ALREADY_PENDING' => 'Sumber ini masih menjalankan sinkronisasi. Tunggu sampai proses selesai.',
                'DISCOVERY_SNAPSHOT_CHANGED' => 'Snapshot CoA berubah saat diproses. Pilih ulang sumber dan coba lagi.',
                default => 'Snapshot CoA yang lengkap dan valid tidak tersedia untuk sumber ini.',
            };

            return $request->expectsJson() ? response()->json(['message' => $message], 422) : $back->with('control_error', $message);
        }
        if ($request->expectsJson()) {
            return response()->json($result)->header('Cache-Control', 'private, no-store');
        }
        $request->session()->forget('coa_discovery_run');
        $request->session()->put('coa_discovery', $result);

        return $back;
    }

    public function status(Request $request, string $run, SapAccountDiscovery $discovery)
    {
        $job = SapSyncRun::where('actor_id', $request->user()->id)
            ->whereIn('coverage_mode', array_keys(SapSync::COA_DISCOVERY))->findOrFail($run);
        $source = SapDataSource::where('is_active', true)->findOrFail($job->sap_data_source_id);
        abort_unless($job->source_version === $source->version && $job->company_id === $source->company_id
            && $job->company_db === $source->company_db && $job->environment === $source->environment, 404);
        app(AccessControl::class)->authorize($request->user(), 'sap.sync.execute', $source->company_id);
        $kinds = $discovery->authorizeSource($request->user(), $source, SapSync::COA_DISCOVERY[$job->coverage_mode]);

        return response()->json($discovery->progress($job, $kinds))->header('Cache-Control', 'private, no-store');
    }
}
