<?php
/** Read-only, secret-free completion evidence for the exact two loopback schemas. */
$mode = $argv[1] ?? '';
if (PHP_SAPI !== 'cli' || !in_array($mode, ['local', 'testing'], true)) exit(1);
putenv('APP_ENV='.$mode);
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $mode;
require dirname(__DIR__).'/faros-app/vendor/autoload.php';
$app = require dirname(__DIR__).'/faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c = config('database.connections.mysql');
if ($app->configurationIsCached() || config('database.default') !== 'mysql' || $c['host'] !== '127.0.0.1' || (int)$c['port'] !== 3307 || $c['database'] !== 'faros_phase01_'.$mode || !empty($c['url'])) exit(2);
try {
    $counts = [];
    foreach (['companies','sap_data_sources','bank_accounts','statement_imports','bank_transactions','reconciliation_cases','reconciliation_snapshots','ar_settlements','ap_settlements','holding_payment_links','cash_workflows','cash_snapshots','cash_plan_lines','cash_actual_classifications','cash_reports','management_reports'] as $table) if(Illuminate\Support\Facades\Schema::hasTable($table))$counts[$table] = Illuminate\Support\Facades\DB::table($table)->count();
    $qa = App\Models\Company::where('company_code','like','QAF\\_%')->pluck('id');
    $result = [
        'mode'=>$mode,
        'audit_chain_valid'=>app(App\Services\AuditTrailService::class)->verify(),
        'migration_count'=>Illuminate\Support\Facades\DB::table('migrations')->count(),
        'tables'=>$counts,
        'active_browser_qa_companies'=>App\Models\Company::whereIn('id',$qa)->where('is_active',true)->count(),
        'active_browser_qa_grants'=>Illuminate\Support\Facades\DB::table('user_company_access')->whereIn('company_id',$qa)->where(fn($q)=>$q->where('can_view',true)->orWhere('can_approve',true))->count(),
        'runtime_schema_privileges'=>array_map(fn($r)=>$r->PRIVILEGE_TYPE,Illuminate\Support\Facades\DB::select('SELECT PRIVILEGE_TYPE FROM information_schema.SCHEMA_PRIVILEGES WHERE TABLE_SCHEMA=DATABASE()')),
    ];
    if ($mode === 'local') {
        $result['active_user_count']=App\Models\User::where('is_active',true)->count();
        $result['existing_user_1_roles']=App\Models\User::findOrFail(1)->roles()->pluck('code')->all();
        $result['existing_user_1_finance_approval_grants']=Illuminate\Support\Facades\DB::table('user_company_access')->where('user_id',1)->where('can_approve',true)->count();
    }
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT);
} catch (Throwable $e) { fwrite(STDERR,'Audit failed: '.get_class($e)."; details withheld.\n"); exit(3); }
