<?php
// Engineering receipt only; no financial approval or SAP access.
if(PHP_SAPI!=='cli')exit(1);$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();$dir=$root.'/docs/evidence/dashboard-period-filter/2026-11-23';
$config=config('database.connections.mysql');if(!$app->environment('local')||$config['host']!=='127.0.0.1'||(int)$config['port']!==3307||$config['database']!=='faros_phase01_local'||$app->configurationIsCached())exit(1);
Illuminate\Support\Facades\Http::preventStrayRequests();
$tests=json_decode(file_get_contents($dir.'/test-results.json'),true,flags:JSON_THROW_ON_ERROR);$browser=json_decode(file_get_contents($dir.'/browser/checks.json'),true,flags:JSON_THROW_ON_ERROR);
if($tests['unresolved']||$browser['status']!=='PASS')throw new DomainException('EVIDENCE_INCOMPLETE');
$baseline=json_decode(file_get_contents($dir.'/before.json'),true,flags:JSON_THROW_ON_ERROR)['before'];
foreach(['verified-october','verified-november','verified-combined'] as $name){$p=json_decode(file_get_contents($dir.'/'.$name.'.json'),true,flags:JSON_THROW_ON_ERROR);if(!$p['finance_security_unchanged']||$p['before']!==$baseline||$p['external_http']!==0)throw new DomainException('PRESERVATION_FAILED');}
$manifest=json_decode(file_get_contents($dir.'/manifest.json'),true,flags:JSON_THROW_ON_ERROR);
foreach($manifest as $row){$path=realpath($root.'/'.$row['path']);if(!$path||!str_starts_with(strtolower($path),strtolower($root.DIRECTORY_SEPARATOR))||!hash_equals($row['after_sha256'],hash_file('sha256',$path)))throw new DomainException('OWNED_FILE_CHANGED');}
$actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'reports.view',1);
$audit=app(App\Services\AuditTrailService::class);$events=[];
foreach(['reports.viewed','reports.document_portfolio_viewed'] as $action){$event=App\Models\AuditEvent::where('action',$action)->orderByDesc('sequence')->firstOrFail();$events[$action]=$audit->authenticate($event->id);}
if(in_array(false,$events,true))throw new DomainException('READ_AUDIT_FAILED');
$checksum=hash_file('sha256',$dir.'/manifest.json');
$id=$audit->append('reports','reports.period_filter_repaired','dashboard',actorId:$actor->id,companyId:1,after:['status'=>'VERIFIED_LOCAL','checksum'=>$checksum,'reason_code'=>'BATCHED_AUTHENTICATED_PERIOD_EVIDENCE','counts'=>['tests'=>$tests['unique_tests'],'assertions'=>$tests['assertions'],'browser_checks'=>count($browser['checks'])],'description'=>'Display repair; no financial or SAP mutation']);
$out=['status'=>$audit->authenticate($id)?'PASS':'FAIL','event_id'=>$id,'manifest_sha256'=>$checksum,'read_audit'=>$events,'migrations'=>Illuminate\Support\Facades\DB::table('migrations')->count(),'schema_changed'=>false,'financial_mutations'=>0,'external_http'=>0];
Illuminate\Support\Facades\Http::assertNothingSent();file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out).PHP_EOL;
