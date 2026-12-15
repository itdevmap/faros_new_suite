<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local'))exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();$actor=App\Models\User::findOrFail(4);$company=App\Models\Company::where('company_code','MAP')->firstOrFail();
app(App\Services\AccessControl::class)->authorize($actor,'bank.statement.view',$company->id);
$out=['at'=>gmdate('c'),'company'=>$company->id,'accounts'=>[],'snapshots'=>App\Models\SapSnapshot::where('company_id',$company->id)->orderByDesc('captured_at')->limit(3)->get(['id','sap_data_source_id','environment','period_start','period_end','captured_at'])->toArray()];
foreach(App\Models\BankAccount::where('company_id',$company->id)->where('environment','Production')->where('is_active',true)->get() as $a){
 $s=App\Models\BankStatement::where('bank_account_id',$a->id)->whereNotIn('status',['superseded'])->orderByDesc('period_end')->latest()->first();
 $r=['account_id'=>$a->id,'bank'=>$a->bank_code,'last_six'=>$a->last_six,'coa'=>$a->gl_account];
 if($s){$p=app(App\Services\Parsing\StatementEvidence::class)->check($s);$r+=['statement'=>$s->id,'date'=>$s->period_end,'opening'=>$s->opening_balance,'closing'=>$s->closing_balance,'status'=>$s->status,'validated'=>$p['validation']['validated'],'rows'=>count($p['rows']),'debit'=>$p['validation']['total_debit'],'credit'=>$p['validation']['total_credit']];}
 $out['accounts'][]=$r;
 if($a->bank_code==='PANIN'&&$s){
  $i=App\Models\StatementImport::findOrFail($s->statement_import_id);$run=App\Models\StatementParseRun::findOrFail($s->statement_parse_run_id);
  $raw=app(App\Services\Parsing\SourceExtractor::class)->extract(app(App\Services\Intake\StatementIntake::class)->privatePath($i),$i->format,$run->mapping,fn()=>null);
  $out['panin_source']=[];
  foreach($raw['grid'] as $row){$cells=$row['cells'];
   if(isset($cells[1],$cells[2],$cells[9])&&ctype_digit(trim($cells[1]))&&preg_match('~^\d{1,2}/\d{1,2}/\d{4}$~D',trim($cells[2])))$out['panin_source'][]=['row'=>$row['source_row'],'date'=>$cells[2],'debit'=>$cells[5]??null,'credit'=>$cells[7]??null,'balance'=>$cells[9]];
  }
 }
}
$audit=app(App\Services\AuditTrailService::class);
$id=$audit->append('bank','bank.balance_source_inspected','company',$company->id,$actor->id,$company->id,after:['checksum'=>hash('sha256',json_encode($out,JSON_THROW_ON_ERROR)),'counts'=>['accounts'=>count($out['accounts'])],'label'=>'2026-12-10','reason_code'=>'USER_REQUESTED_NEGATIVE_BALANCE_EXPLANATION']);
$out['audit_id']=$id;$out['audit_authenticated']=$audit->authenticate($id);
$dir=__DIR__.'/../docs/evidence/map-balance/2026-12-14';if(!is_dir($dir))mkdir($dir,0700,true);file_put_contents($dir.'/source-balances.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out,JSON_PRETTY_PRINT);
