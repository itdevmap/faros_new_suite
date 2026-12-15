<?php

namespace App\Http\Controllers;

use App\Services\Reconciliation\ReconciliationWorkerControl;
use DomainException;
use Illuminate\Http\Request;

class ReconciliationWorkerController extends Controller
{
    private function input(Request $r): array
    {
        abort_unless(config('v2.matching') && config('v2.matching_workbench'), 404);
        return $r->validate([
            'account_id' => 'required|integer|min:1', 'snapshot_id' => 'nullable|uuid', 'cutoff' => 'nullable|date_format:Y-m-d',
            'command' => 'prohibited', 'queue' => 'prohibited', 'php_binary' => 'prohibited',
            'connection' => 'prohibited', 'kind' => 'prohibited', 'pid' => 'prohibited', 'force' => 'prohibited',
            ...($r->isMethod('POST') ? ['environment' => 'prohibited'] : []),
        ]);
    }

    public function status(Request $r)
    {
        $d = $this->input($r);
        return response()->json(app(ReconciliationWorkerControl::class)->status($r->user(), (int) $d['account_id']) + ['source_revision' => $r->attributes->get('faros.context')['revision'] ?? ''])
            ->header('Cache-Control', 'private, no-store');
    }

    public function start(Request $r)
    {
        $d = $this->input($r);
        $params = ['module' => 'bank', 'mode' => 'operational', 'tab' => 'Matching', ...array_intersect_key($d, array_flip(['account_id', 'snapshot_id', 'cutoff']))];
        try {
            $state = app(ReconciliationWorkerControl::class)->start($r->user(), (int) $d['account_id']);
        } catch (DomainException) {
            $message = 'Proses belum berhasil diaktifkan. Periksa status lalu coba lagi. Jika tetap gagal, minta administrator memeriksa sistem.';
            return $r->expectsJson() ? response()->json(['message' => $message], 503)->header('Cache-Control', 'private, no-store')
                : redirect()->route('workspace.show', $params)->with('control_error', $message);
        }
        return $r->expectsJson() ? response()->json($state + ['source_revision' => $r->attributes->get('faros.context')['revision'] ?? ''])->header('Cache-Control', 'private, no-store')
            : redirect()->route('workspace.show', $params)->with('status', $state['message']);
    }
}
