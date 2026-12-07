<?php
/** Owned synthetic Testing fixture only; no SAP, actual users or finance mutation. */
if(PHP_SAPI!=='cli')exit(1);putenv('APP_ENV=testing');$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();App\Services\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());
$mode=$argv[1]??'';$path=$argv[2]??'';$private=realpath($root.'/faros-app/storage/app/private/runtime');if(realpath(dirname($path))!==$private||!preg_match('/^qa-multi-company-[a-f0-9]{12}\.json$/D',basename($path)))exit(1);
try{
 if($mode==='seed'){
  if(file_exists($path)||strlen(getenv('FAROS_QA_PASSWORD')?:'')<20)throw new DomainException('NEW_OWNED_FIXTURE_REQUIRED');
  $f=Illuminate\Support\Facades\DB::transaction(function(){
   $tag=bin2hex(random_bytes(6));$f=['tag'=>$tag,'users'=>[],'companies'=>[]];
   foreach(['admin'=>'system_admin','target'=>'accounting_staff'] as $name=>$role){$u=App\Models\User::factory()->create(['name'=>'QAF Multi '.$name.' '.$tag,'email'=>'multi-'.$tag.'-'.$name.'@faros-qa.example.invalid','password'=>getenv('FAROS_QA_PASSWORD')]);Illuminate\Support\Facades\DB::table('user_roles')->insert(['user_id'=>$u->id,'role_id'=>App\Models\Role::where('code',$role)->value('id')]);$f['users'][$name]=['id'=>$u->id,'email'=>$u->email];}
   $admin=App\Models\User::findOrFail($f['users']['admin']['id']);foreach(['A','B','C','D'] as $letter){$c=app(App\Services\SecurityAdministration::class)->company($admin,['company_code'=>'QAF_ACCESS_'.strtoupper($tag).'_'.$letter,'company_name'=>'QA Multi Company '.$letter]);$f['companies'][]=['id'=>$c->id,'code'=>$c->company_code];}
   app(App\Services\AuditTrailService::class)->append('qa','qa.multi_company_created','qa',actorId:$admin->id,after:['counts'=>['companies'=>4,'users'=>2]]);return $f;
  });file_put_contents($path,json_encode($f,JSON_THROW_ON_ERROR));echo json_encode($f,JSON_THROW_ON_ERROR).PHP_EOL;
 }else{
  $f=json_decode(file_get_contents($path),true,flags:JSON_THROW_ON_ERROR);foreach($f['users'] as $u){$row=App\Models\User::findOrFail($u['id']);if($row->email!==$u['email']||!str_ends_with($row->email,'@faros-qa.example.invalid'))throw new DomainException('OWNED_USER_REQUIRED');}
  foreach($f['companies'] as $c){$row=App\Models\Company::findOrFail($c['id']);if($row->company_code!==$c['code']||!str_starts_with($row->company_code,'QAF_ACCESS_'.strtoupper($f['tag']).'_'))throw new DomainException('OWNED_COMPANY_REQUIRED');}
  if($mode==='verify'){
   $u=App\Models\User::findOrFail($f['users']['target']['id']);$ids=app(App\Services\AccessControl::class)->companyIds($u,'ar.view');sort($ids);$expected=array_column(array_slice($f['companies'],0,3),'id');sort($expected);
   $events=App\Models\AuditEvent::where('action','company.access_changed')->where('entity_id',(string)$u->id)->get();$valid=$events->count()===3;foreach($events as $e)$valid=$valid&&app(App\Services\AuditTrailService::class)->authenticate($e->id);
   $rejections=App\Models\AuditEvent::where('action','source_context.rejected')->where('actor_id',$u->id)->get();$rejectionValid=true;foreach($rejections as $e)$rejectionValid=$rejectionValid&&app(App\Services\AuditTrailService::class)->authenticate($e->id);
   $out=['three_company_access'=>$ids===$expected,'no_unselected_access'=>!in_array($f['companies'][3]['id'],$ids,true),'audit_events'=>$events->count(),'signed_events_valid'=>$valid,'context_rejections'=>$rejections->count(),'context_rejection_signatures_valid'=>$rejectionValid];if(in_array(false,$out,true))throw new DomainException('QA_VERIFICATION_FAILED');echo json_encode($out,JSON_THROW_ON_ERROR).PHP_EOL;
  }elseif($mode==='retire'){
   Illuminate\Support\Facades\DB::transaction(function()use($f){$admin=App\Models\User::findOrFail($f['users']['admin']['id']);app(App\Services\SecurityAdministration::class)->grantCompanies($admin,$f['users']['target']['id'],array_column($f['companies'],'id'),false,false);app(App\Services\AuditTrailService::class)->append('qa','qa.multi_company_retired','qa',actorId:$admin->id,after:['counts'=>['companies'=>4,'users'=>2]]);$ids=array_column($f['users'],'id');Illuminate\Support\Facades\DB::table('companies')->whereIn('id',array_column($f['companies'],'id'))->update(['is_active'=>false]);Illuminate\Support\Facades\DB::table('users')->whereIn('id',$ids)->update(['is_active'=>false]);Illuminate\Support\Facades\DB::table('user_roles')->whereIn('user_id',$ids)->delete();Illuminate\Support\Facades\DB::table('sessions')->whereIn('user_id',$ids)->delete();});echo json_encode(['retired'=>true]).PHP_EOL;
  }else throw new DomainException('EXPLICIT_QA_OPERATION_REQUIRED');
 }
}catch(Throwable $e){fwrite(STDERR,json_encode(['class'=>get_class($e),'file'=>basename($e->getFile()),'line'=>$e->getLine()]));exit(1);}
