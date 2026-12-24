<?php
namespace App\Http\Controllers;

use App\Models\{CashWorkflow,CashSnapshot};
use App\Services\WorkingCapital\{LoanSchedules,WeeklyPlanning,CashEvidence};
use DomainException;
use Illuminate\Http\Request;

class LoanScheduleController extends Controller
{
    public function invoices(Request $r)
    {
        $v=$r->validate(['bank_account_id'=>'required|integer|min:1','search'=>'nullable|string|max:100','invoice_page'=>'nullable|integer|between:1,10000']);
        $this->queryScope($r,['search','invoice_page']);
        return $this->respond(function()use($r,$v){
            $a=app(WeeklyPlanning::class)->account($r->user(),(int)$v['bank_account_id']);
            app(\App\Services\AccessControl::class)->authorize($r->user(),'ap.view',$a->company_id);
            if(config('weekly_workspace.prepared_display')&&(!app()->runningUnitTests()||config('weekly_workspace.test_prepared_display'))){
                $prepared=app(\App\Services\WorkingCapital\WeeklyBudgetDisplay::class)->read($r,[],'InstallmentAP');
                if($prepared['status']==='READY')return $prepared['data'];
                return response()->json(['status'=>$prepared['status'],'message'=>'Invoice AP sedang disiapkan melalui worker.'],202);
            }
            return $this->preparedInvoices($r);
        });
    }

    public function preparedInvoices(Request $r):array
    {
        $a=app(WeeklyPlanning::class)->account($r->user(),(int)$r->input('bank_account_id'));
        $p=app(\App\Services\WorkingCapital\WeeklyInvoiceCatalog::class)->page($r->user(),$a,'ap',$r->only(['search','invoice_page']));
        return ['items'=>collect($p['items'])->map(fn($l)=>array_intersect_key($l,array_flip(['id','run_id','doc_num','partner','outstanding','as_of'])))->values()->all(),'page'=>$p['rows']->currentPage(),'last_page'=>$p['rows']->lastPage()];
    }
    public function index(Request $r)
    {
        $v=$r->validate(['bank_account_id'=>'required|integer|min:1','page'=>'nullable|integer|between:1,10000']);
        $this->queryScope($r,['page']);
        return $this->respond(function()use($r,$v){
            $a=app(WeeklyPlanning::class)->account($r->user(),(int)$v['bank_account_id']);
            if(config('weekly_workspace.prepared_display')&&(!app()->runningUnitTests()||config('weekly_workspace.test_prepared_display'))){
                $prepared=app(\App\Services\WorkingCapital\WeeklyBudgetDisplay::class)->read($r,[],'Installments');
                if($prepared['status']==='READY')return $prepared['data'];
                return response()->json(['status'=>$prepared['status'],'message'=>'Master sedang disiapkan melalui worker; bukti tetap diperiksa.'],202);
            }
            return $this->prepared($r);
        });
    }

    public function prepared(Request $r):array
    {
        $a=app(WeeklyPlanning::class)->account($r->user(),(int)$r->input('bank_account_id'));
        return app(LoanSchedules::class)->page($r->user(),$a,(int)$r->input('page',1))+['actor_id'=>$r->user()->id];
    }

    public function store(Request $r)
    {
        return $this->respond(function()use($r){$w=app(LoanSchedules::class)->save($r->user(),$r->all());return $w->only(['id','version','revision','status']);});
    }

    public function transition(Request $r,string $weekly,string $action)
    {
        $v=$r->validate(['version'=>'required|integer|min:1','comment'=>'nullable|string|max:500']);
        return $this->respond(function()use($r,$weekly,$action,$v){
            $w=app(WeeklyPlanning::class)->read($r->user(),$weekly);abort_unless($w->kind==='loan_schedule',404);
            $w=app(WeeklyPlanning::class)->transition($r->user(),$weekly,$action,(int)$v['version'],$v['comment']??'');return $w->only(['id','version','revision','status']);
        });
    }

    public function history(Request $r,string $weekly)
    {
        return $this->respond(function()use($r,$weekly){
            $w=app(WeeklyPlanning::class)->read($r->user(),$weekly);abort_unless($w->kind==='loan_schedule',404);$root=app(LoanSchedules::class)->root($w);
            $rows=CashWorkflow::where('kind','loan_schedule')->where(fn($q)=>$q->whereKey($root)->orWhere('revision_of_id',$root))->orderByDesc('revision')->limit(101)->get();
            if($rows->count()>100)throw new DomainException('LOAN_HISTORY_LIMIT');$out=[];
            foreach($rows as $row){app(CashEvidence::class)->workflow($row);$s=CashSnapshot::where('cash_workflow_id',$row->id)->first();if($s)app(CashEvidence::class)->snapshot($s);$comments=[];
                $events=\App\Models\AuditEvent::where('entity_id',$row->id)->where('action','cash.weekly_comment')->orderBy('sequence')->limit(101)->get();if($events->count()>100)throw new DomainException('LOAN_HISTORY_LIMIT');
                foreach($events as $event){if(!app(\App\Services\AuditTrailService::class)->authenticate($event->id))throw new DomainException('CASH_AUDIT_INTEGRITY');$text=\Illuminate\Support\Facades\Crypt::decryptString($event->after_data['description']);if(!hash_equals($event->after_data['checksum'],hash('sha256',$text)))throw new DomainException('CASH_AUDIT_INTEGRITY');$comments[]=['actor_id'=>$event->actor_id,'comment'=>$text];}
                $out[]=['id'=>$row->id,'revision'=>$row->revision,'status'=>$row->status,'as_of'=>$row->cutoff,'amount'=>$row->payload['data']['amount'],'created_at'=>$row->created_at?->toIso8601String(),'approved_at'=>$s?->approved_at,'snapshot_id'=>$s?->id,'maker_id'=>$row->maker_id,'reviewer_id'=>$row->reviewer_id,'approver_id'=>$row->approver_id,'comments'=>$comments];
            }return ['versions'=>$out];
        });
    }

    private function respond(callable $fn)
    {
        try{$value=$fn();return ($value instanceof \Illuminate\Http\JsonResponse?$value:response()->json($value))->header('Cache-Control','private, no-store');}
        catch(DomainException $e){$code=preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'LOAN_EVIDENCE_UNAVAILABLE';
            $hint=match($code){'LOAN_AP_SOURCE_INVALID'=>'Pilih ulang invoice AP dan periksa nominal serta tanggal ekstraksi sumber SAP; tanggal sisa jadwal harus sesuai bukti.','LOAN_USE_NATIVE_AP'=>'Cicilan terkait invoice AP harus dipilih melalui Pembayaran AP.','LOAN_COMMITTED_AMOUNT_EXCEEDED'=>'Sisa cicilan sudah dialokasikan atau nominal melampaui jadwal.','LOAN_SOURCE_REQUIRED'=>'Pilih cicilan dari master approved.','LOAN_APPROVED_VERSION_CHANGED'=>'Versi master approved berubah. Muat ulang dan pilih versi terbaru.','LOAN_REFERENCE_DUPLICATE'=>'Referensi kontrak sudah terdaftar. Buka master existing untuk revisi.',default=>'Periksa sumber, tanggal, nominal, versi dan hak akses sebelum melanjutkan.'};
            return response()->json(['message'=>$hint.' ('.$code.')','code'=>$code],409)->header('Cache-Control','private, no-store');}
    }

    private function queryScope(Request $r,array $fields):void
    {
        // Keep applied source isolation; ignore unrelated UI/query keys rather than multiplying display cache entries.
        $allowed=array_merge(['bank_account_id','environment','source_id','company','company_id','company_ids'],$fields);
        $r->query->replace(array_intersect_key($r->query(),array_flip($allowed)));
    }
}
