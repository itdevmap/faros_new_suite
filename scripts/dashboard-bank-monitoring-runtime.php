<?php
/** Display-only verification against retained local data; no SAP or finance actions. */
require dirname(__DIR__).'/faros-app/vendor/autoload.php';
$app=require dirname(__DIR__).'/faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local'||config('database.connections.mysql.host')!=='127.0.0.1'||(int)config('database.connections.mysql.port')!==3307)exit(1);
Illuminate\Support\Facades\Http::preventStrayRequests();
$actor=App\Models\User::findOrFail(4);
$tables=['bank_statements','approved_statement_snapshots','bank_transactions','bank_match_current','reconciliation_cases','reconciliation_snapshots','bank_allocations','ar_analysis_runs','ap_analysis_runs','cash_plan_lines'];
$counts=fn()=>collect($tables)->mapWithKeys(fn($t)=>[$t=>Illuminate\Support\Facades\DB::table($t)->count()])->all();
$fingerprints=fn()=>collect(array_merge($tables,['user_company_access','user_roles','role_permissions']))->mapWithKeys(fn($t)=>[$t=>hash('sha256',Illuminate\Support\Facades\DB::table($t)->orderByRaw('1')->get()->toJson())])->all();
$before=$counts();$beforeHashes=$fingerprints();$sequence=Illuminate\Support\Facades\DB::table('audit_events')->max('sequence');$out=['at'=>gmdate('c')];
foreach(['default'=>[], 'november'=>['period_start'=>'2026-11-01','period_end'=>'2026-11-18']] as $key=>$extra){
 $input=['environment'=>'Testing','company_id'=>1,'source_id'=>1]+$extra;
 $data=app(App\Services\Reconciliation\BankCommandCenter::class)->data($actor,$input);
 $out[$key]=['start'=>$data['start'],'end'=>$data['end'],'metrics'=>$data['metrics'],'account_receipts'=>$data['receipts']];
}
$r=Illuminate\Http\Request::create('/dashboard','GET',['environment'=>'Testing','company_id'=>1,'source_id'=>1]);$r->setUserResolver(fn()=>$actor);
$v=app(App\Http\Controllers\BankMatchingController::class)->center($r,[],dashboard:true)->getData();
$html='<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
foreach(['faros','premium','dashboard-v3','control-v3','operations-v3','reconciliation-v2'] as $css)$html.='<link rel="stylesheet" href="file:///'.str_replace(' ','%20',str_replace('\\','/',public_path('css/'.$css.'.css'))).'">';
$html.='<body class="premium-page"><main class="v3-control v3-operations" style="padding:20px"><h1>Monitoring Rekonsiliasi — SMA Testing</h1><p>Periode bank '.$v['start'].' — '.$v['end'].' · Pratinjau komponen dari data aktual tersimpan, bukan sesi browser pengguna.</p>'.view('workspace.pages.bank-monitoring-kpis',$v)->render().'<p>Statement diterima dihitung sebagai dokumen; belum diterima dihitung sebagai rekening tanpa dokumen pada periode ini. Kewajiban terlambat belum dapat dihitung karena jadwal belum diatur.</p></main>';
file_put_contents(dirname(__DIR__).'/docs/evidence/dashboard-bank-monitoring/2026-11-22/actual-component.html',$html);
$out['controller']=['start'=>$v['start'],'end'=>$v['end'],'portfolio_cutoff'=>$v['portfolioInput']['cutoff'],'ar'=>$v['dashboardPortfolios']['ar']['amount'],'ap'=>$v['dashboardPortfolios']['ap']['amount']];
$out['preserved']=$before===$counts()&&$beforeHashes===$fingerprints();$out['counts']=$before;$out['preservation_hashes']=$beforeHashes;
$events=Illuminate\Support\Facades\DB::table('audit_events')->where('sequence','>',$sequence)->where('action','bank.command_center_viewed')->get();
$out['read_audits']=['count'=>$events->count(),'authenticated'=>$events->every(fn($e)=>app(App\Services\AuditTrailService::class)->authenticateRecord($e))];
$out['status']=$out['preserved']&&$out['read_audits']['authenticated']&&$out['default']['metrics']['total_transactions']===259&&$out['default']['metrics']['auto_matched']===223&&$out['default']['metrics']['received_documents']===1&&$out['default']['metrics']['accounts_without_documents']===1&&$out['november']['metrics']['total_transactions']===0&&$out['controller']['portfolio_cutoff']==='2026-11-18'?'PASS':'FAIL';
$dir=dirname(__DIR__).'/docs/evidence/dashboard-bank-monitoring/2026-11-22';
file_put_contents($dir.'/actual.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
exit($out['status']==='PASS'?0:1);
