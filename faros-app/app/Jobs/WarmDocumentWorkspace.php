<?php
namespace App\Jobs;
use App\Models\User;
use App\Services\Reconciliation\DocumentWorkspaceDisplay;
use Illuminate\Contracts\Queue\{ShouldBeUnique,ShouldQueue};
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\{Cache,Crypt};
class WarmDocumentWorkspace implements ShouldQueue,ShouldBeUnique
{
    use Queueable;
    public int $tries=1;public int $timeout=420;public int $uniqueFor=450;
    public function __construct(public int $actorId,public string $module,public string $encryptedInput,public string $scope){}
    public function uniqueVia(){return Cache::store('file');}
    public function uniqueId():string{return $this->scope;}
    public function handle():void
    {
        [$filters,$tab,$search]=unserialize(Crypt::decryptString($this->encryptedInput),['allowed_classes'=>false]);
        $query=array_merge(array_diff_key($filters,['_pagination'=>true]),$filters['_pagination']??[],['tab'=>$tab,'mode'=>'operational']);
        $old=request();$r=\Illuminate\Http\Request::create(rtrim(config('app.url'),'/').'/workspace/'.$this->module,'GET',$query);
        app()->instance('request',$r);
        try{app(DocumentWorkspaceDisplay::class)->read($this->module,User::findOrFail($this->actorId),$filters,$tab,$search,true,$this->scope);}
        finally{app()->instance('request',$old);}
    }
}
