<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c=config('database.connections.mysql');
if(PHP_SAPI!=='cli'||!$app->environment('local')||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_local'||!empty($c['url']))exit(2);
try {
 $pdo=new PDO('mysql:host=127.0.0.1;port=3307;dbname=faros_phase01_local;charset=utf8mb4',getenv('FAROS_SETUP_ADMIN_USER')?:'root',getenv('FAROS_SETUP_ADMIN_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 $pdo->exec('SET SESSION TRANSACTION READ ONLY');
 $q=$pdo->query("SELECT TRIGGER_NAME AS name, EVENT_OBJECT_TABLE AS table_name, ACTION_TIMING AS timing, EVENT_MANIPULATION AS event_name, ACTION_STATEMENT AS body FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA='faros_phase01_local' AND EVENT_OBJECT_TABLE IN ('audit_events','sap_snapshot_rows','evidence_read_generations','ar_analysis_runs','ap_analysis_runs')");
 $rows=$q->fetchAll(PDO::FETCH_ASSOC);$names=array_column($rows,'name');
 $expected=['audit_events_no_update','audit_events_no_delete','sap_snapshot_rows_no_update','sap_snapshot_rows_no_delete','sap_rows_read_generation','sap_rows_storage_generation','evidence_read_generations_u','evidence_read_generations_d','ar_analysis_runs_u','ap_analysis_runs_u'];
 $out=['at'=>gmdate('c'),'read_only_inspection'=>true,'runtime_grants_changed'=>false,'installed_migration_contracts'=>app(App\Services\Reporting\DashboardVersionGuards::class)->read(),'expected_triggers_present'=>!array_diff($expected,$names),'triggers'=>array_map(fn($r)=>array_diff_key($r,['body'=>true])+['body_sha256'=>hash('sha256',$r['body'])],$rows)];
 file_put_contents(__DIR__.'/../docs/evidence/dashboard-load-investigation/2026-12-14/installed-guard-contracts-admin.json',json_encode($out,JSON_PRETTY_PRINT));
 echo json_encode(['expected_triggers_present'=>$out['expected_triggers_present'],'contracts'=>$out['installed_migration_contracts']]).PHP_EOL;
 if(!$out['expected_triggers_present'])exit(1);
} catch(Throwable $e){echo json_encode(['inspection'=>'FAILED','class'=>get_class($e)]).PHP_EOL;exit(1);}
