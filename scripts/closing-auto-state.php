<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local'))exit(2);$out=[];
foreach(App\Models\ClosingAutomaticSource::all()as$r){$state=$r->state;$run=$r->pending_run_id?App\Models\SapSyncRun::find($r->pending_run_id):null;$out[]=['source_id'=>$r->sap_data_source_id,'status'=>$r->status,'reason'=>$r->reason_code,'pending_run'=>$run?->only(['id','status','period_start','period_end','fetched_count','error_code']),'remaining'=>count($state['plan']??[]),'last_snapshot'=>$state['last_snapshot_id']??null,'failures'=>$state['failures']??0];}echo json_encode($out,JSON_PRETTY_PRINT);
