<?php
// Exact authorized Testing document, guarded local namespace, no parsing/re-upload/approval.
if(PHP_SAPI!=='cli'){exit(1);}
putenv('APP_ENV=local');$_ENV['APP_ENV']=$_SERVER['APP_ENV']='local';
$root=dirname(__DIR__).'/faros-app';require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c=config('database.connections.mysql');
if(app()->environment()!=='local'||($c['host']??'')!=='127.0.0.1'||(int)($c['port']??0)!==3307||($c['database']??'')!=='faros_phase01_local'||($c['username']??'')!=='faros_p01_local'||$app->configurationIsCached()||!empty($c['url'])){exit(1);}
try {
    $role=App\Models\Role::where('code','super_user')->where('is_active',true)->sole();
    {
        $run=App\Models\StatementParseRun::whereIn('statement_import_id',App\Models\StatementImport::where('id','like','1cf8ae3b%')->select('id'))->latest()->firstOrFail();
        $user=App\Models\User::findOrFail($run->actor_id);
    }
    if (!$user->roles()->where('roles.id',$role->id)->exists()) {throw new DomainException('Expected uploader role not found');}
    $i=App\Models\StatementImport::where('id','like','1cf8ae3b%')->sole();
    $s=App\Models\BankStatement::where('statement_import_id',$i->id)->latest()->firstOrFail();
    $before=App\Models\ApprovedStatementSnapshot::where('bank_statement_id',$s->id)->count();
    if (in_array('--enable', $argv, true)) {app(App\Services\TestingWorkflowAccess::class)->configure($user,$role->id,true);}
    $a=app(App\Services\AccessControl::class);
    echo json_encode(['role_code'=>$role->code,'mode_enabled'=>app(App\Services\TestingWorkflowAccess::class)->allows($user,'Testing',$i->company_id),'production_exception'=>app(App\Services\TestingWorkflowAccess::class)->allows($user,'Production',$i->company_id),'actions'=>['review'=>$a->allows($user,'bank.statement.review',$i->company_id),'approve'=>$a->allows($user,'bank.statement.approve',$i->company_id)],'statement_status'=>$s->status,'approved_snapshots_before'=>$before,'approved_snapshots_after'=>App\Models\ApprovedStatementSnapshot::where('bank_statement_id',$s->id)->count(),'migrations'=>Illuminate\Support\Facades\DB::table('migrations')->count(),'audit_valid'=>app(App\Services\AuditTrailService::class)->verify()],JSON_PRETTY_PRINT)."\n";
} catch (Throwable $e) {fwrite(STDERR,'Local setup refused: '.get_class($e).". Details withheld.\n");exit(1);}
