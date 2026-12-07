<?php
// Temporary Testing-only transport table, preserving every pre-existing queued job.
putenv('APP_ENV=testing');$_ENV['APP_ENV']=$_SERVER['APP_ENV']='testing';
$root=dirname(__DIR__).'/faros-app';require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
App\Services\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());
$table=$argv[1]??'';
if(PHP_SAPI!=='cli'||!preg_match('/^scan_qa_jobs_[a-f0-9]{10}$/D',$table)){exit(1);}
config(['database.connections.mysql.username'=>getenv('FAROS_SETUP_ADMIN_USER')?:'root','database.connections.mysql.password'=>getenv('FAROS_SETUP_ADMIN_PASSWORD')?:'']);Illuminate\Support\Facades\DB::purge('mysql');
try{
    if(in_array('--drop-empty',$argv,true)){
        if(Illuminate\Support\Facades\DB::table($table)->count()!==0){exit(1);}
        Illuminate\Support\Facades\DB::statement('DROP TABLE `'.$table.'`');
    }else{Illuminate\Support\Facades\DB::statement('CREATE TABLE `'.$table.'` LIKE `jobs`');}
    echo "Testing QA transport table operation complete.\n";
}catch(Throwable){fwrite(STDERR,"QA transport operation refused.\n");exit(1);}
