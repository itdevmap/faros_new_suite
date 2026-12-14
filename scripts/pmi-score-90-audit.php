<?php
if(PHP_SAPI!=='cli')exit(2);
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$dir=__DIR__.'/../docs/evidence/pmi-score-90/2026-12-13';$file=$dir.'/delivery-manifest.json';$m=json_decode(file_get_contents($file),true,flags:JSON_THROW_ON_ERROR);
if(!$m['all_passed']||!$m['reverse_patch_checked']||$m['tests']!==22||$m['browser_checks']!==14||$m['new_ranked_results']<1||count($m['preserved_finance_source_security_tables'])!==11)throw new RuntimeException('DELIVERY_NOT_VERIFIED');
foreach($m['files'] as $name=>$hashes)if(!hash_equals($hashes['after_sha256'],hash_file('sha256',__DIR__.'/../'.$name)))throw new RuntimeException('OWNED_FILE_CHANGED');
$source=App\Models\SapDataSource::findOrFail(3);if($source->company_id!==3||$source->company_db!=='PMI'||$source->environment!=='Production'||app(App\Services\Reconciliation\BankConfidenceSelection::class)->threshold(3)!==90)throw new DomainException('EXACT_PMI_REQUIRED');
$policy=app(App\Services\Reconciliation\BankMatchingAutomation::class)->policy();$actor=App\Models\User::findOrFail($policy['definition']['executor_id']);app(App\Services\AccessControl::class)->authorize($actor,'bank.match.create',3);
$audit=app(App\Services\AuditTrailService::class);$checksum=hash_file('sha256',$file);
$prior=App\Models\AuditEvent::where('action','matching.confidence_selection_delivered')->where('entity_id','3')->where('after_data->checksum',$checksum)->first();
$id=$prior?->id??$audit->append('bank','matching.confidence_selection_delivered','sap_data_source','3',$actor->id,3,
 after:['environment'=>'Production','source_id'=>3,'status'=>'VERIFIED_LOCAL','checksum'=>$checksum,'counts'=>['tests'=>$m['tests'],'assertions'=>$m['assertions'],'browser_checks'=>$m['browser_checks'],'ranked_matches'=>$m['new_ranked_results']],
 'description'=>'PMI inclusive score90 unique highest eligible provisional matching; ties and hard constraints held; existing exact-only financial approval directive unchanged; five source-scoped canonical runs completed; synthetic tests/browser are not business UAT']);
$out=['audit_id'=>$id,'authenticated'=>$audit->authenticate($id),'manifest_checksum'=>$checksum,'at'=>gmdate('c')];if(!$out['authenticated'])throw new RuntimeException('DELIVERY_AUDIT_INVALID');
file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);
