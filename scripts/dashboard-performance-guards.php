<?php
/** Read-only guard verification through the existing loopback setup connection. */
if(PHP_SAPI!=='cli')exit(2);$mode=in_array('--testing',$argv,true)?'testing':'local';putenv('APP_ENV='.$mode);$_ENV['APP_ENV']=$_SERVER['APP_ENV']=$mode;
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try{
 $c=config('database.connections.mysql');if(app()->configurationIsCached()||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_'.$mode||$c['username']!=='faros_p01_'.$mode||!empty($c['url']))throw new DomainException('EXACT_LOOPBACK_REQUIRED');
 $pdo=new PDO('mysql:host=127.0.0.1;port=3307;dbname='.$c['database'],getenv('FAROS_SETUP_ADMIN_USER')?:'root',getenv('FAROS_SETUP_ADMIN_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 $rows=$pdo->query("SELECT TRIGGER_NAME,EVENT_OBJECT_TABLE,EVENT_MANIPULATION,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE IN ('ar_document_results','ap_document_results','sap_snapshot_rows','sap_snapshots')")->fetchAll(PDO::FETCH_ASSOC);
 $out=['at_utc'=>gmdate('c'),'environment'=>$mode,'migrations'=>(int)$pdo->query('SELECT COUNT(*) FROM migrations')->fetchColumn()];
 foreach($rows as $row)$out['guards'][]=['name'=>$row['TRIGGER_NAME'],'table'=>$row['EVENT_OBJECT_TABLE'],'operation'=>$row['EVENT_MANIPULATION'],'unconditional_rejection'=>preg_match('/^SIGNAL\s+SQLSTATE\s+\x2745000\x27/i',trim($row['ACTION_STATEMENT']))===1];
 foreach(['ar_document_results','ap_document_results','sap_snapshot_rows','sap_snapshots'] as $table)foreach(['UPDATE','DELETE'] as $verb)if(!array_filter($out['guards']??[],fn($g)=>$g['table']===$table&&$g['operation']===$verb&&$g['unconditional_rejection']))throw new DomainException('IMMUTABILITY_GUARD_MISSING');
 $out['verified']=true;file_put_contents(__DIR__.'/../docs/evidence/dashboard-performance/2026-12-13/guards-'.$mode.'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out).PHP_EOL;
}catch(Throwable $e){echo json_encode(['failed'=>true,'reason'=>$e instanceof DomainException?$e->getMessage():'GUARD_VERIFICATION_UNAVAILABLE']).PHP_EOL;exit(1);}
