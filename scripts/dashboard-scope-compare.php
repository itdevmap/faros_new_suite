<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
class DashboardScopeHashRecorder extends App\Services\Reconciliation\MatchingEvidence {
 public array $scopes=[];
 public function hash(array $value): string {$h=parent::hash($value);if(($value[0]??null)==='bank_consolidation')$this->scopes[]=['parts'=>$value,'hash'=>$h];return $h;}
}
$recorder=new DashboardScopeHashRecorder;$app->instance(App\Services\Reconciliation\MatchingEvidence::class,$recorder);
$actor=App\Models\User::findOrFail(4);$r=Illuminate\Http\Request::create('http://127.0.0.1:8871/dashboard');$app->instance('request',$r);$context=app(App\Services\GlobalSourceContext::class)->select($actor,'faros:Production',null);$r->attributes->set('faros.context',$context);$r->attributes->set('faros.scope_financial',true);
$input=['company_ids'=>[1,2,3,4],'source_id'=>null,'environment'=>'Production','cutoff'=>'2026-12-10','currency'=>'IDR'];$method=new ReflectionMethod(App\Services\Reporting\DashboardDisplayProjection::class,'scope');
Illuminate\Support\Facades\DB::transaction(function()use($r,$actor,$input,$method){$method->invoke(app(App\Services\Reporting\DashboardDisplayProjection::class),'bank_consolidation',$actor,$input);$r->attributes->remove('faros.context');$r->attributes->remove('faros.scope_financial');$method->invoke(app(App\Services\Reporting\DashboardDisplayProjection::class),'bank_consolidation',$actor,$input);});
$names=['kind','runtime','host','port','database','actor','input','rights','date','v2','currencies','weekly','parsing','intake','version'];$diff=[];foreach($recorder->scopes[0]['parts'] as $i=>$p){if($p!==$recorder->scopes[1]['parts'][$i])$diff[]=$names[$i];}
$out=['at'=>gmdate('c'),'different_outer_parts'=>$diff,'hashes'=>array_column($recorder->scopes,'hash'),'outer_parts'=>array_map(fn($s)=>array_combine($names,array_map(fn($p)=>hash('sha256',json_encode($p,JSON_THROW_ON_ERROR)),$s['parts'])),$recorder->scopes)];
$label=preg_replace('/[^a-z0-9_-]/i','',$argv[1]??'comparison');$target=__DIR__.'/../docs/evidence/dashboard-load-investigation/2026-12-14/d2-scope-'.$label.'.json';if(is_file($target))exit(2);file_put_contents($target,json_encode($out,JSON_PRETTY_PRINT));echo json_encode(array_diff_key($out,['outer_parts'=>true]));
