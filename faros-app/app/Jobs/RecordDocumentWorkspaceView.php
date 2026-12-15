<?php
namespace App\Jobs;
use App\Models\AuditEvent;
use App\Services\AuditTrailService;
use Illuminate\Contracts\Queue\{ShouldBeUnique,ShouldQueue};
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\{Cache,DB};
class RecordDocumentWorkspaceView implements ShouldQueue,ShouldBeUnique
{
    use Queueable;
    public int $tries=3;public int $timeout=60;public int $uniqueFor=86400;
    public function __construct(public array $record,public string $mac){}
    public function uniqueId():string{return $this->record['id'];}
    public function uniqueVia(){return Cache::store('file');}
    public function handle():void
    {
        if(!in_array($this->record['module']??null,['ar','ap'],true)||!hash_equals($this->mac,hash_hmac('sha256',json_encode($this->record,JSON_THROW_ON_ERROR),config('app.key'))))throw new \DomainException('DOCUMENT_VIEW_AUDIT_INTEGRITY');
        DB::transaction(function(){
            $r=$this->record;$action=$r['module'].'.workspace_display_viewed';
            if(AuditEvent::where('action',$action)->where('entity_id',$r['id'])->exists())return;
            app(AuditTrailService::class)->append($r['module'],$action,'document_workspace',$r['id'],$r['actor_id'],$r['company_id'],
                after:['checksum'=>$r['scope'],'status'=>'ACCESS_AUTHORIZED','description'=>'Prepared workspace read requested at '.$r['viewed_at'].'; original source and permission checks passed.']);
        });
    }
}
