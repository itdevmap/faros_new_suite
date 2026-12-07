<?php
if(PHP_SAPI!=='cli'){exit(1);}$mode=in_array('--testing',$argv,true)?'testing':'local';putenv('APP_ENV='.$mode);$_ENV['APP_ENV']=$_SERVER['APP_ENV']=$mode;
$root=dirname(__DIR__,5).'/faros-app';require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();$c=config('database.connections.mysql');
if(($c['host']??'')!=='127.0.0.1'||(int)($c['port']??0)!==3307||($c['database']??'')!=='faros_phase01_'.$mode||($c['username']??'')!=='faros_p01_'.$mode||$app->configurationIsCached()||!empty($c['url'])||config('database.default')!=='mysql'){exit(2);}
config(['database.connections.mysql.username'=>getenv('FAROS_SETUP_ADMIN_USER')?:'root','database.connections.mysql.password'=>getenv('FAROS_SETUP_ADMIN_PASSWORD')?:'']);Illuminate\Support\Facades\DB::purge('mysql');
try{
 if(in_array('--rebuild-empty-testing',$argv,true)){
  if($mode!=='testing'){throw new RuntimeException('Testing only');}
  foreach(['ar_analysis_runs','ar_document_results','ar_allocation_claims','ar_exception_tasks'] as $table){if(Illuminate\Support\Facades\DB::table($table)->exists()){throw new RuntimeException('Retained history');}}
  $migration=require $root.'/database/migrations/2026_11_19_000026_create_ar_workspace_tables.php';$migration->down();$migration->up();echo "Owned four empty Testing tables down/up verified; original tables/migration history retained.\n";
 }else{$code=Illuminate\Support\Facades\Artisan::call('migrate',['--path'=>'database/migrations/2026_11_19_000026_create_ar_workspace_tables.php','--force'=>true]);if($code!==0){throw new RuntimeException();}}
 echo 'Guarded additive AR migration applied: '.$mode."\n";
}catch(Throwable $e){echo 'Migration refused: '.get_class($e)."\n";exit(1);}
