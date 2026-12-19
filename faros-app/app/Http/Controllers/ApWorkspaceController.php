<?php
namespace App\Http\Controllers;
use App\Models\{ApAnalysisRun,ApDocumentResult,ApExceptionTask,Company,ReconciliationCase,User};
use App\Services\{AccessControl,AuditTrailService};
use App\Services\Reconciliation\{ApAnalysis,ApWorkspace,ApProposals,ApExceptions,ReconciliationWorkflow};
use App\Support\OperationMessage;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt,Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ApWorkspaceController extends Controller {
    private function enabled():void{abort_unless(config('v2.ap_workspace'),404);}
    private function filters(Request $r):array{return $r->validate(['balance_basis'=>'nullable|in:snapshot,cutoff','due_state'=>'nullable|in:OVERDUE,DUE_TODAY,DUE_SOON,NOT_YET_DUE,DUE_DATE_UNVERIFIED,UNKNOWN,SETTLED,CANCELED','source_id'=>'nullable|integer|min:1','snapshot_id'=>'nullable|uuid','company_id'=>'nullable|integer|min:1','environment'=>['nullable',Rule::in(['Testing','Production'])],'cutoff'=>'nullable|date_format:Y-m-d|before_or_equal:today','currency'=>'nullable|regex:/^[A-Z]{3}$/D','document_key'=>'nullable|string|max:128','selected'=>'nullable|uuid','holding_case_id'=>'nullable|uuid','case_id'=>'nullable|uuid','task_id'=>'nullable|uuid','search'=>'nullable|uuid','card_hash'=>'nullable|regex:/^[a-f0-9]{64}$/D','sap_status'=>'nullable|in:OPEN,CLOSED,CANCELED,UNKNOWN,ACTIVE','workflow_status'=>'nullable|in:NO_REVIEW,draft,submitted,reviewed,approved,changes_requested,rejected','balance_finding'=>['nullable',Rule::in(array_keys(\App\Services\Reconciliation\InvoiceBalanceFinding::LABELS))],'matching_status'=>['nullable',Rule::in(['MATCHED','PARTIAL_MATCH','UNMATCHED','NEEDS_REVIEW','DISCREPANCY','WAITING_SOURCE','EXCLUDED',...array_keys(\App\Services\Reconciliation\InvoiceMatchingStatus::LABELS)])],'aging_bucket'=>'nullable|in:not_due,0_30,31_60,61_90,90_plus,unknown','evidence_type'=>['nullable',Rule::in(\App\Services\Reconciliation\InvoiceEvidenceFilter::TYPES)],'payment_from'=>'nullable|date_format:Y-m-d','payment_to'=>'nullable|date_format:Y-m-d','date_from'=>'nullable|date_format:Y-m-d','date_to'=>'nullable|date_format:Y-m-d|after_or_equal:date_from','amount_min'=>'nullable|string|max:32','amount_max'=>'nullable|string|max:32','sort'=>'nullable|in:invoice,date,due,amount,open,score','direction'=>'nullable|in:asc,desc','per_page'=>'nullable|integer|in:8,10,15,25,50','payment_state'=>'nullable|in:UNAPPLIED,PARTIALLY_APPLIED,APPLIED,PENDING_VERIFICATION'] + \App\Services\Reconciliation\DocumentAnalysisPeriod::rules());}
    public function refreshSource(Request $r,int $source){
        $this->enabled();$d=$r->validate(['cutoff'=>'required|date_format:Y-m-d|before_or_equal:today','request_key'=>'required|uuid']);
        try{
            $run=app(\App\Services\Sap\SapSync::class)->request($r->user(),$source,['coverage_mode'=>'ap_open_items','period_start'=>\Carbon\CarbonImmutable::parse($d['cutoff'])->subDays(89)->toDateString(),'period_end'=>$d['cutoff'],'objects'=>\App\Services\Sap\SapApCollector::OBJECTS,'request_key'=>$d['request_key']]);
            return redirect()->route('workspace.show',['module'=>'ap','mode'=>'operational','tab'=>'Dashboard AP','source_id'=>$source,'cutoff'=>$d['cutoff']])->with('status','Refresh AP mengantre: invoice lama yang terbuka, aktivitas 90 hari, dan dokumen referensi akan dicari otomatis. Analisis berjalan setelah sync selesai.');
        }catch(DomainException $e){return $this->refused($e);}
    }

    public function page(Request $r,array $definition,string $tab){
        $this->enabled();$f=$this->filters($r);$f['balance_basis']??='snapshot';
        \App\Http\WorkspacePeriod::rememberAnalysis($r, $f);
        $search = app(\App\Http\WorkspaceDocumentSearch::class)->query($r, 'ap', $f['search'] ?? null);
        $handoff = null;
        $handoffId = $r->validate(['handoff_id' => 'nullable|uuid'])['handoff_id'] ?? null;
        if ($handoffId) {
            $service = app(\App\Services\Reconciliation\BankDocumentHandoff::class);
            try {
                $handoff = $service->read($r->user(), $handoffId, 'ap');
                $f = array_replace($f, $service->filters($handoff));
            } catch (DomainException $error) {
                abort(409, OperationMessage::forCode($error->getMessage()));
            }
        }
        try{
            if(config('performance.prepared_workspaces') && app(\App\Services\EvidencePayloadStore::class)->schemaReady()){
                $f['_pagination']=$r->validate(['page'=>'nullable|integer|min:1|max:100000','tasks_page'=>'nullable|integer|min:1|max:100000','cases_page'=>'nullable|integer|min:1|max:100000']);
                $display=app(\App\Services\Reconciliation\DocumentWorkspaceDisplay::class)->read('ap',$r->user(),$f,$tab,$search);
                if($r->boolean('display_status'))return response(json_encode(['status'=>!empty($display['refreshing'])?'PREPARING':$display['status']],JSON_THROW_ON_ERROR),200,['Content-Type'=>'application/json','Cache-Control'=>'private, no-store']);
                if($display['status']!=='READY')return response()->view('workspace.pages.document-workspace-preparing',['definition'=>$definition,'module'=>'ap','operational'=>true,'preview'=>[],'display'=>$display,'tab'=>$tab])->header('Cache-Control','private, no-store');
                $data=$display['data'];$data['documentDisplay']=array_intersect_key($display,array_flip(['status','at','refreshing','refresh_error']));
                app(\App\Services\Reconciliation\DocumentWorkspaceAccessAudit::class)->record('ap',$r->user(),count($data['sources'])===1?$data['sources']->first()->company_id:null,$display['scope']);
            }else{$data=app(ApWorkspace::class)->data($r->user(),$f,$tab,$search);}
        }catch(DomainException $e){app(AuditTrailService::class)->append('ap','ap.operation_rejected','ap_workspace',actorId:$r->user()->id,after:['reason_code'=>'AP_READ_REFUSED']);abort(409,OperationMessage::forCode('AP_ANALYSIS_INTEGRITY'));}
        $data['sourceRefreshes']=\App\Models\SapSyncRun::whereIn('sap_data_source_id',$data['sources']->pluck('id'))->where('coverage_mode','ap_open_items')->whereIn('status',['queued','running'])->get(['id','sap_data_source_id','status','fetched_count']);
        $data['processing']=array_values(array_unique([...$data['processing'],...$data['sourceRefreshes']->pluck('id')->all()]));
        $case=null;if(!empty($f['case_id'])){$case=ReconciliationCase::where('module','ap')->whereIn('sap_data_source_id',$data['sources']->pluck('id'))->findOrFail($f['case_id']);app(ReconciliationWorkflow::class)->integrity($case);}
        $task=null;if(!empty($f['task_id'])){$task=ApExceptionTask::whereIn('sap_data_source_id',$data['sources']->pluck('id'))->findOrFail($f['task_id']);app(ApExceptions::class)->verify($task);}
        $resolutionResultId=$task?ApDocumentResult::whereIn('ap_analysis_run_id',collect($data['runs'])->where('sap_data_source_id',$task->sap_data_source_id)->pluck('id'))->where('family',$task->family)->where('source_key',$task->source_key)->where('matching_status','MATCHED')->value('id'):null;
        if (! isset($data['documentDisplay'])) {
            $data['supplierOptions'] = app(\App\Http\WorkspacePartnerOptions::class)
                ->complete($r->user(), 'ap', $data['supplierOptions'], $data['runs']);
        }
        $data['runsById'] = collect($data['runs'])->keyBy('id');
        $data['companiesById'] = Company::whereIn('id', $data['runsById']->pluck('company_id')->unique())
            ->get(['id', 'company_code', 'company_name'])->keyBy('id');
        $selectedRun = $data['runsById']->get($data['selected']?->ap_analysis_run_id);
        $bankLinks=[];$selected=$data['selectedData'];
        $paymentKeys = $selected === null ? [] : ($selected['family'] === 'VendorPayments'
            ? [$selected['source_key']]
            : array_values(array_unique(array_column(array_filter($selected['applications'], fn ($a) => $a['kind'] === 'payment'), 'source_key'))));
        if ($paymentKeys && $selectedRun && app(AccessControl::class)->allows($r->user(), 'bank.match.view', $selectedRun->company_id)) {
            foreach(\App\Models\ReconciliationSnapshot::where('module','bank')->where('sap_data_source_id',$selectedRun->sap_data_source_id)->where('cutoff','<=',$data['cutoff'])->orderByDesc('approved_at')->limit(100)->get() as $s){
                $bankCase=ReconciliationCase::findOrFail($s->reconciliation_case_id);app(ReconciliationWorkflow::class)->integrity($bankCase);
                if($bankCase->status!=='approved'||!hash_equals($s->content_hash,app(\App\Services\Reconciliation\SnapshotEvidence::class)->hash($s->payload))||$bankCase->content_hash!==$s->content_hash){throw new DomainException('AP_BANK_TRACE_INTEGRITY');}
                foreach(['company_id','sap_data_source_id','environment','company_db','sap_snapshot_id','cutoff','currency_code'] as $field){if($s->$field!==$bankCase->$field){throw new DomainException('AP_BANK_TRACE_INTEGRITY');}}
                app(\App\Services\Reconciliation\MatchingEvidence::class)->event('recon.snapshot_completed',$s->id,$s->content_hash);
                foreach($s->payload['document_evidence']??[] as $d){if(($d['family']??null)==='VendorPayments'&&in_array((string)($d['source_key']??''),$paymentKeys,true)){$bankLinks[]=['snapshot_id'=>$s->id,'case_id'=>$s->reconciliation_case_id,'account_id'=>$s->payload['account_id'],'cutoff'=>$s->cutoff];}}
            }
        }
        $assignees=[];if($task&&app(AccessControl::class)->allows($r->user(),'ap.review',$task->company_id)){foreach(User::where('is_active',true)->limit(200)->get() as $u){if(app(AccessControl::class)->allows($u,'ap.reconcile',$task->company_id)&&app(AccessControl::class)->allows($u,'ap.view',$task->company_id)){$assignees[]=$u;}}}
        $holding=$tab==='Pembayaran Holding'?app(\App\Services\Reconciliation\ApHoldingWorkspace::class)->data($r->user(),$data,$f['holding_case_id']??null):[];
        return view('workspace.pages.ap-workspace',$holding+$data+['searchQuery'=>$search,'handoff'=>$handoff,'apEnhanced'=>true,'arEnhanced'=>true,'definition'=>$definition,'module'=>'ap','operational'=>true,'preview'=>['company'=>'Sesuai hak akses','as_of'=>$data['cutoff']],'case'=>$case,'task'=>$task,'resolutionResultId'=>$resolutionResultId,'assignees'=>$assignees,'bankLinks'=>$bankLinks,'selectedRun'=>$selectedRun,'error'=>null]);
    }
    private function refused(DomainException $e){$code=preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'AP_OPERATION_REFUSED';app(AuditTrailService::class)->append('ap','ap.operation_rejected','ap_workspace',actorId:auth()->id(),after:['reason_code'=>$code]);return back()->with('control_error',OperationMessage::forCode($code));}
    public function analyze(Request $r)
    {
        $this->enabled();
        $period = $r->validate(\App\Services\Reconciliation\DocumentAnalysisPeriod::rules(required: true));
        try {
            $run = app(\App\Services\Reconciliation\DocumentAnalysisResults::class)->request('ap', $r->user(), $r->all());
            \App\Http\WorkspacePeriod::rememberAnalysis($r, $period);
            $message = match ($run->status) {
                'completed' => 'Hasil analisis AP yang tersedia dipakai untuk rentang pilihan.',
                'failed' => OperationMessage::forCode($run->reason_code),
                default => 'Analisis AP untuk rentang yang dipilih mengantre.',
            };

            return redirect()->route('workspace.show', [
                'module' => 'ap', 'mode' => 'operational', 'tab' => 'Matching Workspace',
                'source_id' => $run->sap_data_source_id, 'snapshot_id' => $run->sap_snapshot_id,
                'cutoff' => $run->cutoff, 'currency' => $run->currency_code,
            ] + $period)->with($run->status === 'failed' ? 'control_error' : 'status', $message);
        } catch (DomainException $e) {
            return $this->refused($e);
        }
    }
    public function search(Request $r)
    {
        $this->enabled();
        $data = $r->validate([
            'query' => 'nullable|string|max:128',
            'return_tab' => ['required', Rule::in(ApWorkspace::TABS)],
        ]);

        return app(\App\Http\WorkspaceDocumentSearch::class)->redirect(
            $r, 'ap', $data['return_tab'], $this->filters($r), $data['query'] ?? null,
        );
    }
    public function proposal(Request $r){$this->enabled();if($r->has('edges')){$d=$r->validate(['run_id'=>'required|uuid','edges'=>'required|array|min:1|max:100','edges.*'=>'required|string|max:180','amounts'=>'required|array']);$matrixRun=ApAnalysisRun::findOrFail($d['run_id']);app(ApAnalysis::class)->verify($r->user(),$matrixRun);$lines=[];foreach($d['edges'] as $edge){$parts=explode('|',$edge);abort_unless(count($parts)===2,422);$row=ApDocumentResult::where('ap_analysis_run_id',$d['run_id'])->where('family','PurchaseInvoices')->findOrFail($parts[0]);$p=app(ApAnalysis::class)->document($row);$lines[]=['invoice_key'=>$p['source_key'],'payment_key'=>$parts[1],'amount'=>$d['amounts'][$edge]??''];}$r->merge(['lines'=>$lines]);}try{$case=app(ApProposals::class)->create($r->user(),$r->all());return redirect()->route('workspace.show',['module'=>'ap','mode'=>'operational','tab'=>'Approval','case_id'=>$case->id,'cutoff'=>$case->cutoff,'currency'=>$case->currency_code])->with('status','Draft atribusi FAROS disimpan. Saldo dan alokasi SAP tetap mengikuti bukti sumber.');}catch(DomainException $e){return $this->refused($e);}}
    public function taskOpen(Request $r){$this->enabled();$d=$r->validate(['document_id'=>'required|uuid','category'=>'required|string|max:48']);try{$task=app(ApExceptions::class)->open($r->user(),$d['document_id'],$d['category']);return redirect()->route('workspace.show',['module'=>'ap','mode'=>'operational','tab'=>'Exception & Review','task_id'=>$task->id])->with('status','Exception AP tersimpan.');}catch(DomainException $e){return $this->refused($e);}}
    public function task(Request $r,string $task,string $action){$this->enabled();$d=$r->validate(['version'=>'required|integer|min:1','assignee_id'=>'nullable|integer','note'=>'nullable|string|max:2000','result_id'=>'nullable|uuid']);try{app(ApExceptions::class)->change($r->user(),$task,(int)$d['version'],$action,$d);return back()->with('status','Tindak lanjut AP tersimpan.');}catch(DomainException $e){return $this->refused($e);}}
    public function attach(Request $r,string $task){$this->enabled();$d=$r->validate(['version'=>'required|integer|min:1','evidence'=>'required|file|max:12288']);$t=ApExceptionTask::findOrFail($task);app(AccessControl::class)->authorize($r->user(),'ap.reconcile',$t->company_id);app(ApExceptions::class)->verify($t);$file=$r->file('evidence');$path=null;
        try{$extension=app(\App\Services\Intake\FileValidator::class)->inspect($file->getRealPath(),$file->getClientOriginalName());if(app(\App\Services\Intake\MalwareScanner::class)->scan($file->getRealPath())!=='clean'){throw new DomainException('AP_ATTACHMENT_NOT_CLEAN');}$bytes=file_get_contents($file->getRealPath());$id=(string)Str::uuid();$path='ap-evidence/'.$task.'/'.$id.'.enc';Storage::disk('statements')->put($path,Crypt::encryptString(base64_encode($bytes)));$meta=['id'=>$id,'path'=>$path,'sha256'=>hash('sha256',$bytes),'extension'=>$extension,'scan'=>'clean','actor_id'=>$r->user()->id,'at'=>now('UTC')->toIso8601String()];app(ApExceptions::class)->change($r->user(),$task,(int)$d['version'],'attach',['attachment'=>$meta]);return back()->with('status','Bukti privat sudah dipindai dan disimpan.');}catch(\Throwable $e){if($path){Storage::disk('statements')->delete($path);}if($e instanceof DomainException){return $this->refused($e);}throw $e;}
    }
    public function download(Request $r,string $task,string $attachment){$this->enabled();$t=ApExceptionTask::findOrFail($task);app(AccessControl::class)->authorize($r->user(),'ap.view',$t->company_id);app(ApExceptions::class)->verify($t);$a=collect($t->payload['attachments'])->firstWhere('id',$attachment);abort_unless($a,404);$bytes=base64_decode(Crypt::decryptString(Storage::disk('statements')->get($a['path'])),true);abort_unless($bytes!==false&&$a['scan']==='clean'&&hash_equals($a['sha256'],hash('sha256',$bytes)),409);app(AuditTrailService::class)->append('ap','ap.attachment_viewed','ap_exception_task',$t->id,$r->user()->id,$t->company_id,after:['checksum'=>$a['sha256']]);return response($bytes,200,['Content-Type'=>'application/octet-stream','Content-Disposition'=>'attachment; filename="evidence.'.$a['extension'].'"','Cache-Control'=>'private, no-store']);}
    public function activity(Request $r,string $event){$this->enabled();$e=\App\Models\AuditEvent::where('module','ap')->whereIn('company_id',app(AccessControl::class)->companyIds($r->user(),'ap.view'))->findOrFail($event);abort_unless(app(AuditTrailService::class)->authenticate($e->id),409);$types=['ap_analysis_run'=>ApAnalysisRun::class,'ap_exception_task'=>ApExceptionTask::class,'ap_allocation_claim'=>\App\Models\ApAllocationClaim::class];abort_unless(isset($types[$e->entity_type]),404);$entity=$types[$e->entity_type]::findOrFail($e->entity_id);abort_unless($entity->company_id===$e->company_id,404);app(AuditTrailService::class)->append('ap','ap.activity_viewed','audit_event',$e->id,$r->user()->id,$e->company_id);return view('workspace.pages.ap-activity',['event'=>$e,'module'=>'ap','operational'=>true,'preview'=>['company'=>'Sesuai hak akses','as_of'=>now('Asia/Jakarta')->toDateString()]]);}
}
