<?php
namespace App\Services\Reconciliation;

use App\Jobs\ProcessReconciliationBatch;
use App\Models\{ReconciliationBatch,ReconciliationBatchItem,ReconciliationCase,SapDataSource,User};
use App\Services\{AccessControl,AuditTrailService};
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** A batch calls the same single-case checks. Each item commits independently. */
class ReconciliationBatches {
    private function permission(string $module,string $action): string {
        return $module==='bank' ? 'bank.match.'.(in_array($action,['return','reject'],true)?'review':$action) : $module.'.'.(in_array($action,['return','reject'],true)?'review':$action);
    }
    public function request(User $actor,array $input): ReconciliationBatch {
        if(!config('v2.batch_actions')){throw new DomainException('RECON_BATCH_DISABLED');}
        $d=Validator::make($input,['action'=>['required',Rule::in(['submit','review','return','reject','approve'])],'request_key'=>['required','uuid'],'items'=>['required','array','min:1','max:100'],'items.*.id'=>['required','uuid','distinct'],'items.*.version'=>['required','integer','min:1']])->validate();
        usort($d['items'],fn($a,$b)=>strcmp($a['id'],$b['id']));
        $items=array_map(fn($i)=>['id'=>$i['id'],'version'=>(int)$i['version']],$d['items']);
        $cases=ReconciliationCase::whereIn('id',array_column($items,'id'))->orderBy('id')->get();
        if($cases->count()!==count($items)||$cases->pluck('sap_data_source_id')->unique()->count()!==1||$cases->pluck('module')->unique()->count()!==1||!in_array($cases->first()->module,['bank','ar','ap'],true)){throw new DomainException('RECON_BATCH_SCOPE');}
        $first=$cases->first();if($first->environment!==config('faros.data_partition')){throw new DomainException('RECON_BATCH_SCOPE');}$permission=$this->permission($first->module,$d['action']);
        app(AccessControl::class)->authorize($actor,$permission,$first->company_id);
        if ($cases->contains(fn ($case) => $case->module === 'bank' && $case->status === 'matched')) { throw new DomainException('BANK_ALLOCATION_RECORDED'); }
        return DB::transaction(function()use($actor,$d,$items,$cases,$first,$permission){
            app(AccessControl::class)->lockForMutation($actor,$permission,$first->company_id);
            $source=SapDataSource::whereKey($first->sap_data_source_id)->lockForUpdate()->firstOrFail();
            $p=['actor_id'=>$actor->id,'company_id'=>$first->company_id,'sap_data_source_id'=>$source->id,'environment'=>$first->environment,'company_db'=>$first->company_db,'module'=>$first->module,'source_version'=>$source->version,'action'=>$d['action'],'items'=>$items];
            $hash=app(MatchingEvidence::class)->hash($p);$key=hash('sha256',$d['request_key']);
            if($old=ReconciliationBatch::where('actor_id',$actor->id)->where('request_key',$key)->first()){
                $this->verify($old);if(!hash_equals($old->content_hash,$hash)){throw new DomainException('RECON_BATCH_IDEMPOTENCY_CONFLICT');}return $old;
            }
            foreach($cases as $c){
                app(AccessControl::class)->authorize($actor,$permission,$c->company_id);app(ReconciliationWorkflow::class)->integrity($c);
                if($c->company_id!==$first->company_id||$c->environment!==$first->environment||$c->company_db!==$first->company_db){throw new DomainException('RECON_BATCH_SCOPE');}
            }
            $b=ReconciliationBatch::create(['id'=>(string)Str::uuid(),'company_id'=>$first->company_id,'sap_data_source_id'=>$source->id,'environment'=>$first->environment,'company_db'=>$first->company_db,'actor_id'=>$actor->id,'module'=>$first->module,'action'=>$d['action'],'request_key'=>$key,'payload'=>$p,'content_hash'=>$hash,'status'=>'queued','total'=>count($items)]);
            foreach($items as $i){ReconciliationBatchItem::create(['id'=>(string)Str::uuid(),'reconciliation_batch_id'=>$b->id,'reconciliation_case_id'=>$i['id'],'expected_version'=>$i['version'],'status'=>'pending']);}
            app(AuditTrailService::class)->append('reconciliation','recon.batch_queued','reconciliation_batch',$b->id,$actor->id,$b->company_id,after:['checksum'=>$hash,'status'=>'queued','counts'=>['total'=>$b->total]]);
            ProcessReconciliationBatch::dispatch($b->id)->onQueue('reconciliation_batches')->afterCommit();return $b;
        },3);
    }
    public function verify(ReconciliationBatch $b): array {
        $p=$b->payload;if(!hash_equals($b->content_hash,app(MatchingEvidence::class)->hash($p))){throw new DomainException('RECON_BATCH_INTEGRITY');}
        foreach(['actor_id','company_id','sap_data_source_id','environment','company_db','module','action'] as $f){if($p[$f]!==$b->$f){throw new DomainException('RECON_BATCH_INTEGRITY');}}
        if(count($p['items'])!==$b->total){throw new DomainException('RECON_BATCH_INTEGRITY');}
        app(MatchingEvidence::class)->event('recon.batch_queued',$b->id,$b->content_hash);
        if (!in_array($b->status, ['queued','running','interrupted','completed'], true) || $b->processed > $b->total) { throw new DomainException('RECON_BATCH_INTEGRITY'); }
        if ($b->status === 'completed') {
            $items = ReconciliationBatchItem::where('reconciliation_batch_id', $b->id)->get();
            foreach ($items as $item) { $this->verifyItem($item, $p); }
            $event = app(MatchingEvidence::class)->event('recon.batch_completed', $b->id, $b->content_hash);
            $counts = ['total'=>$b->total,'succeeded'=>$items->where('status','succeeded')->count(),'failed'=>$items->where('status','failed')->count()];
            if ($b->processed !== $b->total || $items->count() !== $b->total || $items->contains(fn($i)=>$i->status==='pending') || app(MatchingEvidence::class)->hash($event->after_data['counts'] ?? []) !== app(MatchingEvidence::class)->hash($counts)) { throw new DomainException('RECON_BATCH_INTEGRITY'); }
        }
        return $p;
    }
    public function verifyItem(ReconciliationBatchItem $i, ?array $manifest = null): void {
        if ($manifest !== null) {
            $expected = collect($manifest['items'])->firstWhere('id', $i->reconciliation_case_id);
            if (!$expected || $expected['version'] !== $i->expected_version) { throw new DomainException('RECON_BATCH_INTEGRITY'); }
        }
        if (!in_array($i->status, ['pending','succeeded','failed','skipped'], true)) { throw new DomainException('RECON_BATCH_INTEGRITY'); }
        if ($i->status === 'pending' && ($i->result_hash !== null || $i->reason_code !== null || $i->snapshot_id !== null)) { throw new DomainException('RECON_BATCH_INTEGRITY'); }
        if(in_array($i->status,['succeeded','failed','skipped'],true)){
            $h=app(MatchingEvidence::class)->hash($i->only(['id','reconciliation_batch_id','reconciliation_case_id','expected_version','status','reason_code','snapshot_id']));
            if(!hash_equals($i->result_hash??'',$h)){throw new DomainException('RECON_BATCH_INTEGRITY');}
            app(MatchingEvidence::class)->event('recon.batch_item_completed',$i->id,$h);
        }
    }
    public function execute(string $id): void {
        $b=ReconciliationBatch::findOrFail($id);
        if ($b->environment !== config('faros.data_partition')) { return; }
        $p=$this->verify($b);
        if($b->status==='completed'){return;}
        foreach($p['items'] as $expected){
            app(ReconciliationRuntime::class)->heartbeat();
            DB::transaction(function()use($id,$p,$expected){
                $batch=ReconciliationBatch::whereKey($id)->lockForUpdate()->firstOrFail();$this->verify($batch);
                $item=ReconciliationBatchItem::where('reconciliation_batch_id',$id)->where('reconciliation_case_id',$expected['id'])->lockForUpdate()->sole();
                $this->verifyItem($item, $p);
                if($item->status!=='pending'){return;}
                if($item->expected_version!==$expected['version']){throw new DomainException('RECON_BATCH_INTEGRITY');}
                $actor=User::findOrFail($batch->actor_id);$snapshot=null;$code=null;$status='succeeded';
                try {
                    // Nested savepoint rolls back only this case when any check fails.
                    $snapshot=DB::transaction(function()use($actor,$batch,$p,$expected){
                        app(AccessControl::class)->lockForMutation($actor,$this->permission($batch->module,$batch->action),$batch->company_id);
                        $source=SapDataSource::whereKey($batch->sap_data_source_id)->lockForUpdate()->firstOrFail();
                        if(!config('v2.batch_actions')||!$source->is_active||$source->version!==$p['source_version']||$source->company_db!==$batch->company_db){throw new DomainException('RECON_BATCH_SOURCE_CHANGED');}
                        return app(ReconciliationWorkflow::class)->transition($actor,$expected['id'],$batch->action,$expected['version']);
                    });
                } catch(DomainException|AuthorizationException $e){$status='failed';$code=$e instanceof AuthorizationException?'RECON_BATCH_PERMISSION_REVOKED':(preg_match('/^[A-Z][A-Z0-9_]{1,95}$/D',$e->getMessage())?$e->getMessage():'RECON_BATCH_REFUSED');}
                $values=['status'=>$status,'reason_code'=>$code,'snapshot_id'=>$snapshot?->id];
                $h=app(MatchingEvidence::class)->hash(array_replace($item->only(['id','reconciliation_batch_id','reconciliation_case_id','expected_version']),$values));
                $item->update($values+['result_hash'=>$h]);
                app(AuditTrailService::class)->append('reconciliation','recon.batch_item_completed','reconciliation_batch_item',$item->id,$actor->id,$batch->company_id,after:['checksum'=>$h,'status'=>$status,'reason_code'=>$code]);
                $batch->update(['status'=>'running','processed'=>$batch->processed+1]);
            },3);
        }
        DB::transaction(function()use($id){$b=ReconciliationBatch::whereKey($id)->lockForUpdate()->firstOrFail();if($b->status==='completed'){return;}
            $items=ReconciliationBatchItem::where('reconciliation_batch_id',$id)->get();foreach($items as $i){$this->verifyItem($i);}
            if($items->count()!==$b->total||$items->contains(fn($i)=>$i->status==='pending')||$b->processed!==$b->total){throw new DomainException('RECON_BATCH_INCOMPLETE');}
            $b->update(['status'=>'completed']);app(AuditTrailService::class)->append('reconciliation','recon.batch_completed','reconciliation_batch',$b->id,$b->actor_id,$b->company_id,after:['checksum'=>$b->content_hash,'status'=>'completed','counts'=>['total'=>$b->total,'succeeded'=>$items->where('status','succeeded')->count(),'failed'=>$items->where('status','failed')->count()]]);
        },3);
    }
    public function interrupted(string $id):void {
        DB::transaction(function()use($id){$b=ReconciliationBatch::whereKey($id)->lockForUpdate()->first();if(!$b||$b->status==='completed'){return;}$this->verify($b);$b->update(['status'=>'interrupted']);app(AuditTrailService::class)->append('reconciliation','recon.batch_interrupted','reconciliation_batch',$b->id,$b->actor_id,$b->company_id,after:['checksum'=>$b->content_hash,'status'=>'interrupted','reason_code'=>'RECON_BATCH_WORKER_FAILED','counts'=>['processed'=>$b->processed,'total'=>$b->total]]);},3);
    }
}
