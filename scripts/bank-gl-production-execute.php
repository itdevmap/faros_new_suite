<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$dir=__DIR__.'/../docs/evidence/bank-gl-production/2026-12-12';$request=json_decode(file_get_contents($dir.'/request.json'),true);$id=$request['snapshot_id'];$run=$request['state']['run_id'];if($id!=='3841020c-a775-4abe-8b85-5a780a12f9fe'||!Illuminate\Support\Str::isUuid($run))exit(2);
$source=App\Models\SapDataSource::findOrFail(2);if($source->company_id!==1||$source->company_db!=='SMA'||$source->environment!=='Production'||$source->version!==4)exit(2);
$service=app(App\Services\Reconciliation\BankGlOpeningEvidence::class);$out=[];
for($slice=0;$slice<12;$slice++){
 $state=$service->state($id);if(($state['run_id']??null)!==$run)break;
 if(in_array($state['status'],['failed','completed'],true))break;
 $service->execute(4,$id,$run);$state=$service->state($id);$safe=Illuminate\Support\Arr::except($state,['lease_owner','actor_id']);$out[]=$safe;
 file_put_contents($dir.'/execution-progress.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($safe).PHP_EOL;flush();
 if(in_array($state['status'],['failed','completed'],true))break;
}
