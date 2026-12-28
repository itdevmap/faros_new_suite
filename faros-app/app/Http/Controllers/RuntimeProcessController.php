<?php

namespace App\Http\Controllers;

use App\Services\AccessControl;
use App\Services\RuntimeProcessControl;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class RuntimeProcessController extends Controller
{
    public function status(Request $request)
    {
        app(AccessControl::class)->authorize($request->user(), 'admin.companies');

        return response()->json(app(RuntimeProcessControl::class)->status())->header('Cache-Control', 'private, no-store');
    }

    public function change(Request $request, string $process, string $action)
    {
        app(AccessControl::class)->authorize($request->user(), 'admin.companies');
        if (array_diff(array_keys($request->all()), ['_token', '_source_revision'])) {
            throw ValidationException::withMessages(['request' => 'Kontrol proses hanya menerima tindakan yang disediakan halaman.']);
        }
        try {
            $state = app(RuntimeProcessControl::class)->change($request->user(), $process, $action);
        } catch (DomainException) {
            $message = 'Proses belum dapat diubah. Periksa status, kesiapan server dan izin menjalankan PHP.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 503)
                : redirect()->route('workspace.show', ['module' => 'sap', 'tab' => 'Sync Periode'])->with('control_error', $message);
        }

        return $request->expectsJson() ? response()->json($state)->header('Cache-Control', 'private, no-store')
            : redirect()->route('workspace.show', ['module' => 'sap', 'tab' => 'Sync Periode'])->with('status', 'Status proses diperbarui. Penghentian menunggu pekerjaan aktif selesai.');
    }
}
