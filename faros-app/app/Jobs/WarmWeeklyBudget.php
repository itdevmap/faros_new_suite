<?php
namespace App\Jobs;

use App\Models\User;
use App\Services\WorkingCapital\WeeklyBudgetDisplay;
use Illuminate\Contracts\Queue\{ShouldBeUnique,ShouldQueue};
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache,Crypt};

class WarmWeeklyBudget implements ShouldQueue,ShouldBeUnique
{
    use Queueable;
    public int $tries=1;public int $timeout=420;public int $uniqueFor=450;
    public function __construct(public int $actorId,public string $encryptedInput,public string $scope){}
    public function uniqueVia(){return Cache::store('file');}
    public function uniqueId():string{return $this->scope;}
    public function handle():void
    {
        $input=json_decode(Crypt::decryptString($this->encryptedInput),true,512,JSON_THROW_ON_ERROR);
        $actor=User::findOrFail($this->actorId);$old=request();
        $r=Request::create(rtrim(config('app.url'),'/').'/workspace/working-capital','GET',$input['query']);$r->attributes->set('faros.context',$input['context']);$r->attributes->set('faros.scope_financial',($input['context']['mode']??null)==='operational');
        app()->instance('request',$r);
        // Auth's request-rebinding hook replaces the resolver. Bind the job actor afterwards.
        $r->setUserResolver(fn()=>$actor);
        try{app(WeeklyBudgetDisplay::class)->read($r,$input['definition'],$input['tab'],true,$this->scope);}
        finally{app()->instance('request',$old);}
    }
}
