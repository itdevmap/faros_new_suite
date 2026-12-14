<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$dir=__DIR__.'/../docs/evidence/ar-ap-reading/2026-12-13';$actor=App\Models\User::findOrFail(4);$mode=$argv[1]??'status';
$preserve=function():array{$out=[];foreach(['bank_allocations','reconciliation_cases','reconciliation_snapshots','sap_snapshots','sap_data_sources','bank_accounts','user_company_access','user_roles','role_permissions','ar_settlements','ap_settlements','ar_allocation_claims','ap_allocation_claims','cash_plan_lines'] as $t){$h=hash_init('sha256');$n=0;foreach(Illuminate\Support\Facades\DB::table($t)->orderByRaw('1')->cursor() as $r){hash_update($h,json_encode($r,JSON_THROW_ON_ERROR));$n++;}$out[$t]=['count'=>$n,'sha256'=>hash_final($h)];}return $out;};
if($mode==='queue'){
 if(is_file($dir.'/refresh-runs.json'))throw new RuntimeException('Refresh already requested; inspect status instead of duplicating.');
 file_put_contents($dir.'/preservation-before.json',json_encode($preserve(),JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
 $ids=[];$writes=[];Illuminate\Support\Facades\DB::listen(function($q)use(&$writes){if(preg_match('/^\s*(insert into|update|delete from)\s+[`"]?([a-z_]+)/i',$q->sql,$m))$writes[$m[2]]=($writes[$m[2]]??0)+1;});
 foreach([2=>'3841020c-a775-4abe-8b85-5a780a12f9fe',3=>'71908a44-119e-4ea3-8ed9-4ff841f91f8b'] as $sourceId=>$snapshotId){
  $snapshot=App\Models\SapSnapshot::where('sap_data_source_id',$sourceId)->findOrFail($snapshotId);
  foreach(['ar'=>App\Services\Reconciliation\ArAutomation::class,'ap'=>App\Services\Reconciliation\ApAutomation::class] as $module=>$class){
   app(App\Services\AccessControl::class)->authorize($actor,$module.'.reconcile',$snapshot->company_id);
   $run=app($class)->ensure($actor,$snapshot,'2026-12-12','IDR');if(!$run)throw new RuntimeException('Analysis module is not enabled.');
   $ids[]=['module'=>$module,'source_id'=>$sourceId,'run_id'=>$run->id,'status'=>$run->status];
   file_put_contents($dir.'/refresh-runs.json',json_encode($ids,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
  }
 }
 file_put_contents($dir.'/refresh-request-writes.json',json_encode($writes,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($ids).PHP_EOL;exit;
}
$ids=json_decode(file_get_contents($dir.'/refresh-runs.json'),true,flags:JSON_THROW_ON_ERROR);$out=[];
foreach($ids as $id){$module=$id['module'];$run=($module==='ar'?App\Models\ArAnalysisRun::class:App\Models\ApAnalysisRun::class)::findOrFail($id['run_id']);$r=$id+['reason'=>$run->reason_code];$r['status']=$run->status;
 if($run->status==='completed'&&$mode!=='quick'){$engine=app($module==='ar'?App\Services\Reconciliation\ArAnalysis::class:App\Services\Reconciliation\ApAnalysis::class);$p=$engine->verify($actor,$run);$r['authenticated']=true;$r['documents']=count($p['manifest']);$r['summary']=$p['summary'];$r['current_code']=$p['code']===$engine->code();$r['native_unknown']=count(array_filter($p['portfolio'],fn($v)=>$v['open']===null));$r['known_native_open']=App\Support\Decimal::sum(array_filter(array_column($p['portfolio'],'open'),fn($v)=>$v!==null));$r['native_open']=$r['native_unknown']?null:$r['known_native_open'];}
 $out[]=$r;
}
file_put_contents($dir.($mode==='quick'?'/refresh-quick-status.json':'/refresh-status.json'),json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
if($mode==='preserve'){
 $after=$preserve();$before=json_decode(file_get_contents($dir.'/preservation-before.json'),true,flags:JSON_THROW_ON_ERROR);$changed=[];foreach($after as $t=>$v)if($v!==$before[$t])$changed[]=$t;
 file_put_contents($dir.'/preservation-after.json',json_encode(['tables'=>$after,'changed'=>$changed],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
}
echo json_encode($out).PHP_EOL;
