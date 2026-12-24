<?php
require __DIR__.'/../faros-app/vendor/autoload.php'; $app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local'))exit(2);
$ac=app(App\Services\AccessControl::class);$ids=App\Models\Company::where('is_active',true)->pluck('id')->all();$out=['actors'=>[],'companies'=>App\Models\Company::where('is_active',true)->get(['id','company_code'])->toArray()];
foreach(App\Models\User::where('is_active',true)->get()as$u){try{$ac->authorize($u,'sap.connection.manage');foreach($ids as$id){$ac->authorize($u,'sap.sync.execute',$id);foreach(array_keys(App\Services\Closing\ClosingAccess::TABS)as$t)app(App\Services\Closing\ClosingAccess::class)->authorize($u,$t,[$id],true);}$out['actors'][]=$u->id;}catch(Throwable){}}
$out['sources']=App\Models\SapDataSource::where('is_active',true)->get(['id','company_id','environment','company_db','version'])->toArray();
$out['jobs']=Illuminate\Support\Facades\DB::table('jobs')->selectRaw('queue, COUNT(*) as count')->groupBy('queue')->get()->toArray();
echo json_encode($out,JSON_PRETTY_PRINT);
