<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'bank.match.view',1);
$snapshot=App\Models\SapSnapshot::where('company_id',1)->where('sap_data_source_id',2)->where('environment','Production')->orderByDesc('period_end')->orderByDesc('captured_at')->firstOrFail();
$stage=$argv[1]??'before';if(!preg_match('/^[a-z-]+$/D',$stage))exit(2);
$out=['snapshot'=>$snapshot->id,'snapshot_end'=>$snapshot->period_end,'accounts'=>[]];
$guard=[];foreach(['bank_allocations','reconciliation_cases','reconciliation_snapshots','bank_transactions','sap_snapshots','sap_data_sources','bank_accounts','user_company_access','user_roles','role_permissions'] as $table){$hash=hash_init('sha256');$n=0;foreach(Illuminate\Support\Facades\DB::table($table)->orderByRaw('1')->cursor() as $record){hash_update($hash,json_encode((array)$record,JSON_THROW_ON_ERROR));$n++;}$guard[$table]=['count'=>$n,'sha256'=>hash_final($hash)];}
$out['preservation']=$guard;
foreach(App\Models\BankAccount::where('company_id',1)->where('sap_data_source_id',2)->where('environment','Production')->where('is_active',true)->orderBy('id')->get() as $account){
 $row=['id'=>$account->id];
 try{
  $ga=app(App\Services\Reconciliation\BankGlAnalysis::class)->read($actor,$account,$snapshot->id,$snapshot->period_end,deferBuild:true);
  $summary=app(App\Services\Reconciliation\BankWorkspaceSummary::class)->read($actor,$account,$snapshot,$snapshot->period_end,deferBuild:true);
  $row['analysis']=$ga?['statement_id'=>$ga['statement_id'],'comparison'=>$ga['comparison'],'movement'=>$ga['movement'],'daily_total'=>$ga['daily']['total']]:null;
  $row['summary']=$summary['difference'];
  if($ga){$overview=app(App\Services\Reconciliation\BankBalanceOverview::class)->read($actor,$snapshot->id,$snapshot->period_end,$ga['comparison']['window'][1],$ga['statement_id']);
   foreach($overview['groups'] as $group)foreach($group['rows'] as $o)if($o['id']===$account->id){$row['overview']=['date'=>$overview['date'],'bank'=>$o['bank_balance'],'gl'=>$o['gl_balance'],'difference'=>$o['difference'],'pending'=>$o['pending'],'statement_id'=>$o['statement_id']];}
   $d=App\Support\Decimal::class;$totals=['bank_in'=>'0.0000','bank_out'=>'0.0000','gl_in'=>'0.0000','gl_out'=>'0.0000','difference'=>'0.0000'];
   $allDays=$ga['daily']['rows'];for($page=2;$page<=$ga['daily']['last'];$page++)$allDays=array_merge($allDays,app(App\Services\Reconciliation\BankGlAnalysis::class)->read($actor,$account,$snapshot->id,$snapshot->period_end,$ga['statement_id'],['day_page'=>$page],deferBuild:true)['daily']['rows']);
   foreach($allDays as $day)foreach($totals as $key=>$value)$totals[$key]=$d::add($value,$day[$key]);
   $row['daily_totals']=$totals;
   $row['consistent']=$row['overview']['statement_id']===$ga['statement_id'] && $summary['difference']['statement_id']===$ga['statement_id'] && $summary['difference']['comparison']===$ga['comparison'] && $row['overview']['gl']===$ga['comparison']['gl_closing'] && $row['overview']['bank']===$ga['comparison']['bank_closing'] && $row['overview']['difference']===$ga['comparison']['closing_difference'] && $totals['difference']===$ga['comparison']['movement_difference'];
   foreach(['bank_in','bank_out','gl_in','gl_out'] as $key)$row['consistent']=$row['consistent']&&$totals[$key]===$ga['movement'][$key];
  }
 }catch(DomainException $e){$row['code']=$e->getMessage();}
 $out['accounts'][]=$row;
}
Illuminate\Support\Facades\Http::assertNothingSent();
$dir=__DIR__.'/../docs/evidence/bank-gl-consistency/2026-12-12';if(!is_dir($dir))mkdir($dir,0777,true);
file_put_contents($dir.'/'.$stage.'.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);
