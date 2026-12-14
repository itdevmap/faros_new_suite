<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();$actor=App\Models\User::findOrFail(4);$access=app(App\Services\AccessControl::class);$access->authorize($actor,'bank.match.view',1);
$s=App\Models\SapSnapshot::where('company_id',1)->where('sap_data_source_id',2)->where('environment','Production')->orderByDesc('period_end')->orderByDesc('captured_at')->firstOrFail();
if($s->id!=='3841020c-a775-4abe-8b85-5a780a12f9fe')throw new RuntimeException('REVIEW_NEW_SNAPSHOT_FIRST');
$D=App\Support\Decimal::class;$result=['snapshot'=>$s->id,'date'=>'2026-12-10','method'=>'Exploratory exact amount cancellation, same-date first; not financial matching/approval','accounts'=>[]];
function tags(string $text):array{$keys=['BCA','PANIN','JATIM','TRANSFER','TRSF','BIAYA','ADMIN','BUNGA','SETOR','PINDAH','ANTAR','RTGS','KLIRING','GIRO'];$out=[];foreach($keys as $key)if(str_contains(strtoupper($text),$key))$out[]=$key;return $out;}
foreach(App\Models\BankAccount::where('company_id',1)->where('sap_data_source_id',2)->where('environment','Production')->where('is_active',true)->orderBy('id')->get() as $a){
 $ga=app(App\Services\Reconciliation\BankGlAnalysis::class)->read($actor,$a,$s->id,$s->period_end,deferBuild:false);if(!$ga)throw new RuntimeException('STATEMENT_REQUIRED');
 $p=app(App\Services\Reconciliation\BankWorkspaceProjection::class)->read($actor,$a->id,$s->id,$s->period_end,linesOnly:true);
 $window=$ga['comparison']['window'];$bank=[];$gl=[];
 foreach(App\Models\BankTransaction::where('company_id',1)->where('bank_account_id',$a->id)->where('environment','Production')->whereIn('id',Illuminate\Support\Facades\DB::table('statement_transaction_links')->where('approved_statement_snapshot_id',$ga['statement_id'])->select('bank_transaction_id'))->orderBy('transaction_date')->orderBy('id')->get() as $t)$bank[]=['id'=>$t->id,'date'=>$t->transaction_date,'signed'=>$D::sub($t->credit_amount,$t->debit_amount),'tags'=>tags($t->description)];
 foreach($p['lines'] as $l)if($l['date']>=$window[0]&&$l['date']<=$window[1])$gl[]=['key'=>$l['key'],'journal'=>$l['journal_key'],'date'=>$l['date'],'signed'=>$l['signed'],'tags'=>tags($l['description']??'')];
 $unusedB=$bank;$unusedG=$gl;$pairs=[];
 foreach([true,false] as $sameDate)foreach($unusedB as $bi=>$b)foreach($unusedG as $gi=>$g)if($D::cmp($b['signed'],$g['signed'])===0&&(!$sameDate||$b['date']===$g['date'])){$pairs[]=['bank_date'=>$b['date'],'gl_date'=>$g['date'],'amount'=>$b['signed'],'journal'=>$g['journal']];unset($unusedB[$bi],$unusedG[$gi]);break;}
 $row=['account_id'=>$a->id,'bank'=>$a->bank_code,'last_four'=>$a->last_four,'coa'=>$a->gl_account,'window'=>$window,'comparison'=>$ga['comparison'],'movement'=>$ga['movement'],'daily'=>$ga['daily']['rows'],'bank_count'=>count($bank),'gl_count'=>count($gl),'exploratory_pairs'=>count($pairs),'date_differences'=>array_values(array_filter($pairs,fn($x)=>$x['bank_date']!==$x['gl_date'])),'bank_residual'=>array_values($unusedB),'gl_residual'=>array_values($unusedG)];
 $row['residual_net']=$D::sub($D::sum(array_column($unusedB,'signed')),$D::sum(array_column($unusedG,'signed')));
 $row['residual_agrees']=$D::cmp($row['residual_net'],$ga['comparison']['movement_difference'])===0;
 $result['accounts'][]=$row;
}
Illuminate\Support\Facades\Http::assertNothingSent();$dir=__DIR__.'/../docs/evidence/bank-gl-difference-analysis/2026-12-12';if(!is_dir($dir))mkdir($dir,0777,true);file_put_contents($dir.'/analysis.json',json_encode($result,JSON_PRETTY_PRINT));
foreach($result['accounts'] as $r)echo json_encode(array_diff_key($r,['date_differences'=>true,'daily'=>true]),JSON_UNESCAPED_SLASHES).PHP_EOL;
