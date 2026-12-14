<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$dir=__DIR__.'/../docs/evidence/dashboard-2-loading/2026-12-13';
$manifest=$dir.'/delivery-manifest.json';$summary=json_decode(file_get_contents($manifest),true,flags:JSON_THROW_ON_ERROR);
if(!$summary['all_passed']||!$summary['reverse_patch_checked']||$summary['tests']!==29||$summary['browser_checks']!==23||$summary['non_audit_writes']!==[])throw new RuntimeException('DELIVERY_NOT_VERIFIED');
foreach($summary['files'] as $name=>$hashes)if(!hash_equals($hashes['after_sha256'],hash_file('sha256',__DIR__.'/../'.$name)))throw new RuntimeException('DELIVERY_FILE_CHANGED');
$actor=App\Models\User::findOrFail(4);$service=app(App\Services\Reporting\BankBalanceConsolidation::class);$service->authorize($actor,['company_ids'=>$service->allowed($actor)]);
$checksum=hash_file('sha256',$manifest);$audit=app(App\Services\AuditTrailService::class);
$prior=App\Models\AuditEvent::where('action','reports.bank_consolidation_loading_repaired')->orderByDesc('sequence')->limit(20)->get()->first(fn($e)=>($e->after_data['checksum']??null)===$checksum);
$id=$prior?->id??$audit->append('reports','reports.bank_consolidation_loading_repaired','dashboard',actorId:$actor->id,
 after:['environment'=>'Production','status'=>'VERIFIED_LOCAL','checksum'=>$checksum,'counts'=>['tests'=>$summary['tests'],'assertions'=>$summary['assertions'],'browser_checks'=>$summary['browser_checks']],
 'description'=>'Dashboard 2 authorized metadata during preparation, longer bounded GET monitoring and explicit retry; no finance/SAP/approval changes; native controlled polling is not business UAT']);
$out=['audit_id'=>$id,'authenticated'=>$audit->authenticate($id),'manifest_checksum'=>$checksum,'at'=>gmdate('c')];
if(!$out['authenticated'])throw new RuntimeException('DELIVERY_AUDIT_INVALID');
file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out).PHP_EOL;
