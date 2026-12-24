<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || !$app->environment('local'))exit(2);
$actor=App\Models\User::findOrFail(4);$out=[];
foreach(App\Models\SapDataSource::where('is_active',true)->where('environment','Production')->get() as $s){
 app(App\Services\Closing\ClosingAccess::class)->authorize($actor,'cash-flow',[$s->company_id],true);
 $events=App\Models\AuditEvent::where('action','bank.gl_opening_completed')->where('company_id',$s->company_id)->get();
 $rows=[];foreach($events as $e){$snapshot=App\Models\SapSnapshot::find($e->entity_id);if(!$snapshot||$snapshot->sap_data_source_id!==$s->id)continue;$rows[]=['event_id'=>$e->id,'snapshot_id'=>$snapshot->id,'period_start'=>$snapshot->period_start,'period_end'=>$snapshot->period_end,'verified_through'=>$e->after_data['label']??null,'counts'=>$e->after_data['counts']??null,'signed'=>app(App\Services\AuditTrailService::class)->authenticate($e->id)];}
 $out[]=['source_id'=>$s->id,'company_db'=>$s->company_db,'existing_bank_opening_proofs'=>$rows];
}
echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
