<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local'))exit(1);
Illuminate\Support\Facades\Http::preventStrayRequests();
$runtime=app(App\Services\Intake\IntakeRuntime::class);$path=$runtime->path();$meta=is_file($path.'.json')?json_decode(file_get_contents($path.'.json'),true):[];
$out=['at'=>gmdate('c'),'connection'=>config('queue.default'),'worker'=>$runtime->worker(),'worker_pid'=>$meta['pid']??null,'busy_until'=>$meta['busy_until']??0,'scanner'=>app(App\Services\Intake\ScannerHealth::class)->check(),'queues'=>Illuminate\Support\Facades\DB::table('jobs')->selectRaw('queue,count(*) as job_count')->groupBy('queue')->get(),'gd'=>extension_loaded('gd')];
if(($argv[1]??'')==='scan' && $out['scanner']['ready'])$out['actual_fixture_scan']=app(App\Services\Intake\MalwareScanner::class)->scan(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.xls'));
Illuminate\Support\Facades\Http::assertNothingSent();file_put_contents(__DIR__.'/../docs/evidence/excel-auto/2026-12-12/runtime-'.($argv[1]??'before').'.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);
