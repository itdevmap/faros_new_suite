<?php
if(PHP_SAPI!=='cli')exit(1);$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(1);
Illuminate\Support\Facades\Http::preventStrayRequests();$timings=[];
$bank=new class extends App\Services\Reconciliation\BankReconciliation {
 public array $timings=[];
 public function bankBatch(iterable $tx,string $cutoff):array { $s=microtime(true);try{return parent::bankBatch($tx,$cutoff);}catch(DomainException $e){$this->timings['bankBatch_error']=$e->getMessage();throw $e;}finally{$this->timings['bankBatch_ms']=round((microtime(true)-$s)*1000);} }
 public function bankConsumedBatch(iterable $ids):array { $s=microtime(true);try{return parent::bankConsumedBatch($ids);}catch(DomainException $e){$this->timings['consumedBatch_error']=$e->getMessage();throw $e;}finally{$this->timings['consumedBatch_ms']=round((microtime(true)-$s)*1000);} }
 public function bankConsumed(string $id):string {$this->timings['single_consumed']=($this->timings['single_consumed']??0)+1;return parent::bankConsumed($id);}
};app()->instance(App\Services\Reconciliation\BankReconciliation::class,$bank);
$cash=new class extends App\Services\WorkingCapital\CashEvidence {
 public array $timings=[];
 public function source(string $id,array $objects,string $cutoff,bool $current=true):array {$s=microtime(true);$out=['cutoff'=>$cutoff,'current'=>$current];try{return parent::source($id,$objects,$cutoff,$current);}catch(DomainException $e){$out['error']=$e->getMessage();throw $e;}finally{$out['ms']=round((microtime(true)-$s)*1000);$this->timings[]=$out;} }
};
if (($argv[1]??'')==='full') {
 app()->instance(App\Services\WorkingCapital\CashEvidence::class,$cash);$s=microtime(true);
 $p=['company_ids'=>[1],'source_id'=>1,'environment'=>'Testing','currency'=>'IDR','period_start'=>'2026-10-01','cutoff'=>'2026-11-18','sla_hours'=>48];
 $a=app(App\Services\Reporting\ManagementReports::class)->calculate(App\Models\User::findOrFail(4),$p);$reportMs=round((microtime(true)-$s)*1000);$s=microtime(true);
 $b=app(App\Support\OperationalDashboard::class)->build(App\Models\User::findOrFail(4),$a,$p);$reasons=['report_ms'=>$reportMs,'dashboard_ms'=>round((microtime(true)-$s)*1000),'progress'=>$b['progress']];
} else {$txs=App\Models\BankTransaction::where('bank_account_id',1)->get();$s=microtime(true);$matches=$cash->matchedBatch($txs,'2026-11-18');$reasons=[];foreach($matches as $match){$key=$match['reason']??'MATCHED';$reasons[$key]=($reasons[$key]??0)+1;}}
$out=['ms'=>round((microtime(true)-$s)*1000),'bank'=>$bank->timings,'sources'=>$cash->timings,'reasons'=>$reasons];file_put_contents($root.'/docs/evidence/dashboard-period-filter/2026-11-23/profile'.(($argv[1]??'')==='full'?'-full':'').'.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);
