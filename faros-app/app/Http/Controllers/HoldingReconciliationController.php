<?php

namespace App\Http\Controllers;

use App\Models\ReconciliationCase;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Support\OperationMessage;
use DomainException;
use Illuminate\Http\Request;

class HoldingReconciliationController extends Controller
{
    public function create(Request $r)
    {
        try {
            $c = app(ReconciliationWorkflow::class)->createHolding($r->user(), $r->only('ap_snapshot_id', 'bank_transaction_id', 'invoice_key', 'application_key', 'amount', 'request_key'));

            return redirect()->route('workspace.show', ['module' => 'ap', 'mode' => 'operational', 'tab' => 'Alokasi', 'environment' => $c->environment, 'holding_case_id' => $c->id])->with('status', 'Draft atribusi Holding tersimpan. AP tetap mengikuti clearing independen; tidak ada tambahan alokasi kas atau posting SAP.');
        } catch (DomainException $e) {
            app(AuditTrailService::class)->append('ap', 'holding.operation_rejected', 'holding_reconciliation', actorId: $r->user()->id, after: ['reason_code' => preg_match('/^[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'HOLDING_POLICY_REJECTED']);

            return back()->with('control_error', OperationMessage::forCode($e->getMessage()));
        }
    }

    public function transition(Request $r, string $case, string $action)
    {
        $d = $r->validate(['version' => ['required', 'integer', 'min:1']]);
        $ids = app(AccessControl::class)->companyIds($r->user(), 'ap.view');
        $c = ReconciliationCase::where('module', 'ap_hold')->whereIn('company_id', $ids)->findOrFail($case);
        try {
            app(ReconciliationWorkflow::class)->transition($r->user(), $c->id, $action, (int) $d['version']);

            return back()->with('status', 'Tindakan atribusi Holding tersimpan. Status dan nilai AP tidak diubah oleh linking ini.');
        } catch (DomainException $e) {
            return back()->with('control_error', OperationMessage::forCode($e->getMessage()));
        }
    }
}
