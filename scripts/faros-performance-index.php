<?php
/** Exact additive index, loopback local/Testing only. No data or old migration changes. */
if(PHP_SAPI!=='cli')exit(2);
$mode=in_array('--testing',$argv,true)?'testing':'local';putenv('APP_ENV='.$mode);$_ENV['APP_ENV']=$_SERVER['APP_ENV']=$mode;
$root=dirname(__DIR__).'/faros-app';require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try{
    $config=config('database.connections.mysql');
    if(app()->configurationIsCached()||$config['host']!=='127.0.0.1'||(int)$config['port']!==3307||$config['database']!=='faros_phase01_'.$mode||$config['username']!=='faros_p01_'.$mode||!empty($config['url']))throw new DomainException('EXACT_LOOPBACK_REQUIRED');
    $pdo=new PDO('mysql:host=127.0.0.1;port=3307;dbname='.$config['database'],getenv('FAROS_SETUP_ADMIN_USER')?:'root',getenv('FAROS_SETUP_ADMIN_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $guards=$pdo->query("SELECT TRIGGER_NAME,EVENT_OBJECT_TABLE,EVENT_MANIPULATION,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE IN ('sap_snapshot_rows','sap_snapshots')")->fetchAll(PDO::FETCH_ASSOC);
    $out=['mode'=>$mode,'at_utc'=>gmdate('c'),'guards'=>array_map(fn($r)=>['name'=>$r['TRIGGER_NAME'],'table'=>$r['EVENT_OBJECT_TABLE'],'verb'=>$r['EVENT_MANIPULATION'],'unconditional_rejection'=>preg_match('/^SIGNAL\s+SQLSTATE\s+\x2745000\x27/i',trim($r['ACTION_STATEMENT']))===1],$guards)];
    if(in_array('--apply',$argv,true)){
        config(['database.connections.mysql.username'=>getenv('FAROS_SETUP_ADMIN_USER')?:'root','database.connections.mysql.password'=>getenv('FAROS_SETUP_ADMIN_PASSWORD')?:'']);Illuminate\Support\Facades\DB::purge('mysql');
        $start=microtime(true);$code=Illuminate\Support\Facades\Artisan::call('migrate',['--path'=>'database/migrations/2026_12_12_000002_index_bank_display_row_identity.php','--force'=>true]);if($code!==0)throw new DomainException('INDEX_MIGRATION_FAILED');$out['migration_seconds']=microtime(true)-$start;$out['applied']=true;
    }
    $indexRows=fn()=>$pdo->query("SHOW INDEX FROM sap_snapshot_rows WHERE Key_name='sap_rows_display_identity'")->fetchAll(PDO::FETCH_ASSOC);
    if(in_array('--roundtrip',$argv,true)){
        if($mode!=='testing'||count($indexRows())!==8)throw new DomainException('TESTING_OWNED_INDEX_REQUIRED');
        config(['database.connections.mysql.username'=>getenv('FAROS_SETUP_ADMIN_USER')?:'root','database.connections.mysql.password'=>getenv('FAROS_SETUP_ADMIN_PASSWORD')?:'']);Illuminate\Support\Facades\DB::purge('mysql');
        $migration=require $root.'/database/migrations/2026_12_12_000002_index_bank_display_row_identity.php';
        $before=(int)$pdo->query('SELECT COUNT(*) FROM migrations')->fetchColumn();$start=microtime(true);
        try{$migration->down();$out['owned_index_down_verified']=count($indexRows())===0;}
        finally{if(!$indexRows())$migration->up();}
        $out['owned_index_up_verified']=count($indexRows())===8;$out['migration_history_unchanged']=$before===(int)$pdo->query('SELECT COUNT(*) FROM migrations')->fetchColumn();$out['roundtrip_seconds']=microtime(true)-$start;
        if(!$out['owned_index_down_verified']||!$out['owned_index_up_verified']||!$out['migration_history_unchanged'])throw new DomainException('ROUNDTRIP_VERIFICATION_FAILED');
    }
    $out['index_columns']=array_column($indexRows(),'Column_name');$out['migrations']=(int)$pdo->query('SELECT COUNT(*) FROM migrations')->fetchColumn();
    $out['index_size_stats']=$pdo->query("SELECT stat_name,stat_value FROM mysql.innodb_index_stats WHERE database_name=DATABASE() AND table_name='sap_snapshot_rows' AND index_name='sap_rows_display_identity' AND stat_name IN ('size','n_leaf_pages')")->fetchAll(PDO::FETCH_ASSOC);
    $out['innodb_page_size']=(int)$pdo->query('SELECT @@innodb_page_size')->fetchColumn();
    $dir=dirname(__DIR__).'/docs/evidence/faros-v2-performance/2026-12-12/implementation';if(!is_dir($dir))mkdir($dir,0777,true);file_put_contents($dir.'/index-'.$mode.'-'.gmdate('His').'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
}catch(Throwable $e){echo json_encode(['status'=>'BLOCKED','class'=>get_class($e),'safe_code'=>$e instanceof DomainException?$e->getMessage():'METADATA_OR_MIGRATION_UNAVAILABLE']);exit(1);}
