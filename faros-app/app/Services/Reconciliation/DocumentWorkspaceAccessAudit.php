<?php
namespace App\Services\Reconciliation;
use App\Jobs\RecordDocumentWorkspaceView;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
/** Keep canonical access audit without waiting on a long financial transaction. */
class DocumentWorkspaceAccessAudit
{
    public function record(string $module,User $actor,?int $companyId,string $scope):void
    {
        $r=['id'=>(string)Str::uuid(),'module'=>$module,'actor_id'=>$actor->id,'company_id'=>$companyId,'scope'=>$scope,'viewed_at'=>gmdate('c')];
        $job=new RecordDocumentWorkspaceView($r,hash_hmac('sha256',json_encode($r,JSON_THROW_ON_ERROR),config('app.key')));
        $original=(int)DB::selectOne('SELECT @@SESSION.innodb_lock_wait_timeout AS n')->n;
        DB::statement('SET SESSION innodb_lock_wait_timeout=1');
        try{$job->handle();}
        catch(\Illuminate\Database\QueryException $e){
            if(!in_array((int)($e->errorInfo[1]??0),[1205,1213],true))throw $e;
            RecordDocumentWorkspaceView::dispatch($r,$job->mac)->onQueue(config('v2.dashboard_queue','reconciliation_dashboard'))->afterCommit();
            app(DashboardRuntime::class)->ensure();
        }finally{DB::statement('SET SESSION innodb_lock_wait_timeout='.max(1,$original));}
    }
}
