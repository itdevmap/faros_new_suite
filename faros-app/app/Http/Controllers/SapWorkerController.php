<?php

namespace App\Http\Controllers;

use App\Services\AccessControl;
use App\Services\Sap\SapWorkerControl;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SapWorkerController extends Controller
{
    public function status(Request $request)
    {
        $access = app(AccessControl::class);
        if (! $access->allows($request->user(), 'sap.connection.manage') && ! $access->companyIds($request->user(), 'sap.view')) {
            $access->authorize($request->user(), 'sap.connection.manage');
        }

        return response()->json(app(SapWorkerControl::class)->status())->header('Cache-Control', 'private, no-store');
    }

    public function start(Request $request)
    {
        app(AccessControl::class)->authorize($request->user(), 'sap.connection.manage');
        $data = $request->validate([
            'return_tab' => ['nullable', Rule::in(config('faros.modules.sap.tabs'))],
            'return_source_id' => ['nullable', 'integer', 'min:1'],
            'command' => ['prohibited'], 'queue' => ['prohibited'], 'php_binary' => ['prohibited'],
            'environment' => ['prohibited'], 'connection' => ['prohibited'],
        ]);
        $params = ['module' => 'sap', 'tab' => $data['return_tab'] ?? 'Riwayat'];
        if (! empty($data['return_source_id'])) {
            $params['source_id'] = $data['return_source_id'];
        }
        try {
            $state = app(SapWorkerControl::class)->start($request->user());
        } catch (DomainException) {
            $message = 'Worker belum berhasil diaktifkan. Periksa status lalu coba lagi atau hubungi administrator.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 503)->header('Cache-Control', 'private, no-store')
                : redirect()->route('workspace.show', $params)->with('control_error', $message);
        }

        return $request->expectsJson()
            ? response()->json($state)->header('Cache-Control', 'private, no-store')
            : redirect()->route('workspace.show', $params)->with('status', $state['message']);
    }
}
