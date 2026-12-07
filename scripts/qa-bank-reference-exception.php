<?php
if(PHP_SAPI!=='cli'||!app()->environment('testing')||config('database.connections.mysql.database')!=='faros_phase01_testing'){throw new RuntimeException('DEDICATED_TESTING_REQUIRED');}
return new class {
 public function seed(string $password):array {
  $service=app(\App\Services\Reconciliation\BankReferenceException::class);
  if($service->enabled($service->current())){throw new RuntimeException('OTHER_TESTING_REFERENCE_EXCEPTION_PRESERVED');}
  $qa=require __DIR__.'/qa-bank-workbench.php';$f=$qa->seed($password);
  $p=$service->configure(\App\Models\User::findOrFail($f['user']['id']),true);$f['reference_exception_id']=$p['event_id'];return $f;
 }
 public function disable(array $f):bool {
  $service=app(\App\Services\Reconciliation\BankReferenceException::class);$p=$service->current();
  if(($p['definition']['configured_by']??null)!==$f['user']['id']){throw new RuntimeException('PARALLEL_REFERENCE_POLICY_PRESERVED');}
  if($service->enabled($p)){$service->configure(\App\Models\User::findOrFail($f['user']['id']),false);}
  $qa=require __DIR__.'/qa-bank-workbench.php';return $qa->disable($f);
 }
};
