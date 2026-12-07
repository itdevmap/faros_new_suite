<?php
/** Owned additive read index only. Never migrates unrelated pending work. */
$mode=$argv[1]??'';if(PHP_SAPI!=='cli'||!in_array($mode,['local','testing'],true))exit(1);putenv('APP_ENV='.$mode);$_ENV['APP_ENV']=$_SERVER['APP_ENV']=$mode;
$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();$out=['mode'=>$mode,'at'=>gmdate('c')];
try{
 $c=config('database.connections.mysql');if($app->configurationIsCached()||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_'.$mode||$c['username']!=='faros_p01_'.$mode||!empty($c['url']))throw new DomainException('EXACT_LOCAL_SCHEMA_REQUIRED');if($mode==='testing')App\Services\TestDatabaseGuard::assertSafe(app()->environment(),$c,false);
 $name='2026_11_22_120000_index_sap_snapshot_object_scan';$file=$root.'/faros-app/database/migrations/'.$name.'.php';$ran=Illuminate\Support\Facades\DB::table('migrations')->pluck('migration')->all();$pending=[];foreach(glob($root.'/faros-app/database/migrations/*.php')as$p){if(!in_array(basename($p,'.php'),$ran,true))$pending[]=basename($p,'.php');}if($pending!==[$name]||count($ran)!==32)throw new DomainException('ONLY_OWNED_INDEX_MAY_BE_PENDING');
 $index=fn()=>array_map(fn($r)=>['column'=>$r->Column_name,'position'=>(int)$r->Seq_in_index,'non_unique'=>(int)$r->Non_unique],Illuminate\Support\Facades\DB::select("SHOW INDEX FROM sap_snapshot_rows WHERE Key_name='sap_rows_snapshot_object_id'"));
 $rows=fn()=>Illuminate\Support\Facades\DB::table('sap_snapshot_rows')->count();$out['rows_before']=$rows();$out['indexes_before']=$index();if($out['indexes_before'])throw new DomainException('INDEX_ALREADY_EXISTS');
 config(['database.connections.mysql.username'=>getenv('FAROS_SETUP_ADMIN_USER')?:'root','database.connections.mysql.password'=>getenv('FAROS_SETUP_ADMIN_PASSWORD')?:'']);Illuminate\Support\Facades\DB::purge('mysql');$out['installer']='Existing guarded setup identity; no grants or config file change';
 foreach($mode==='testing'?['up','down','up']:['up'] as $step){
  if($step==='up'){if(Illuminate\Support\Facades\Artisan::call('migrate',['--path'=>'database/migrations/'.$name.'.php','--force'=>true])!==0)throw new DomainException('MIGRATION_FAILED');}else{(require $file)->down();Illuminate\Support\Facades\DB::table('migrations')->where('migration',$name)->delete();}
  $expected=$step==='up'?[['column'=>'sap_snapshot_id','position'=>1,'non_unique'=>1],['column'=>'object_type','position'=>2,'non_unique'=>1],['column'=>'id','position'=>3,'non_unique'=>1]]:[];
  if($index()!==$expected||$rows()!==$out['rows_before'])throw new DomainException('INDEX_OR_ROW_COUNT_CHANGED');$out['steps'][]=['operation'=>$step,'indexes'=>$index(),'rows'=>$rows()];
 }
 $out['migrations_after']=Illuminate\Support\Facades\DB::table('migrations')->count();$out['tables_after']=count(Illuminate\Support\Facades\DB::select('SHOW TABLES'));$out['status']='PASS';
}catch(Throwable $e){$out['status']='BLOCKED';$out['failure']=['class'=>get_class($e),'line'=>$e->getLine(),'reason'=>$e instanceof DomainException?$e->getMessage():'INDEX_MIGRATION_REFUSED'];}
file_put_contents($root.'/docs/evidence/bank-matching-latency/2026-11-22/index-'.$mode.'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_THROW_ON_ERROR).PHP_EOL;exit($out['status']==='PASS'?0:1);
