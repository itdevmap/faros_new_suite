<?php

namespace App\Http\Controllers;

use App\Services\AccessControl;
use App\Services\ApprovalPolicy;
use App\Services\AuditTrailService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ApprovalPolicyController extends Controller
{
    public function draft(Request $request)
    {
        return $this->change($request, fn () => app(ApprovalPolicy::class)->draft($request->user(), $request->all()), 'Draft policy tersimpan. Belum aktif; publisher independen diperlukan.');
    }

    public function publish(Request $request)
    {
        return $this->change($request, function () use ($request) {
            $ids = $request->input('workflow_ids', []);
            if (! is_array($ids)) {
                throw ValidationException::withMessages(['workflow_ids' => 'Pilih draft policy yang akan dipublikasikan.']);
            }
            app(ApprovalPolicy::class)->publish($request->user(), $ids);
        }, 'Versi policy dipublikasikan untuk kasus baru. Approval transaksi tetap terpisah.');
    }

    private function change(Request $request, callable $callback, string $message)
    {
        app(AccessControl::class)->authorize($request->user(), 'admin.roles');
        try {
            $callback();
        } catch (DomainException $e) {
            app(AuditTrailService::class)->append('security', 'approval.configuration_rejected', 'approval_policy', actorId: $request->user()->id, after: ['reason_code' => 'POLICY_CONFIGURATION_REFUSED']);

            return redirect()->route('workspace.show', ['module' => 'administration', 'tab' => 'Approval Matrix'])->with('control_error', 'Perubahan policy ditolak: '.$e->getMessage());
        }

        return redirect()->route('workspace.show', ['module' => 'administration', 'tab' => 'Approval Matrix'])->with('status', $message);
    }
}
