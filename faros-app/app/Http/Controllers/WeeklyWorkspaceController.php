<?php
namespace App\Http\Controllers;
use App\Models\{BankAccount,Company,CashWorkflow,CashSnapshot};
use App\Services\{AccessControl,AuditTrailService};
use App\Services\WorkingCapital\{WeeklyPlanning,WeeklyInvoiceCatalog,WeeklyActual,CashEvidence};
use App\Support\Decimal as D;
use Carbon\CarbonImmutable as C;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WeeklyWorkspaceController extends Controller
{
    public function page(Request $r,array $definition,string $tab)
    {
        $u=$r->user();$access=app(AccessControl::class);$ids=$access->companyIds($u,'working_capital.view');if(!$ids)$access->authorize($u,'working_capital.view');
        $f=$r->validate(['company'=>['nullable','regex:/^(all|custom|[1-9][0-9]*)$/D'],'company_ids'=>'nullable|array|min:1|max:100','company_ids.*'=>'integer|distinct|min:1','bank_account_id'=>'nullable|integer|min:1','environment'=>['nullable',Rule::in(['Testing','Production'])],'currency'=>'nullable|regex:/^[A-Z]{3}$/D','cutoff'=>'nullable|date_format:Y-m-d|before_or_equal:'.C::now('Asia/Jakarta')->toDateString().'','week_start'=>'nullable|date_format:Y-m-d','search'=>'nullable|string|max:100','open_status'=>['nullable',Rule::in(['full','partial'])],'match_status'=>['nullable',Rule::in(['MATCHED','PARTIAL_MATCH','UNMATCHED','NEEDS_REVIEW','DISCREPANCY','WAITING_SOURCE'])],'due_from'=>'nullable|date_format:Y-m-d','due_to'=>'nullable|date_format:Y-m-d','invoice_page'=>'nullable|integer|between:1,10000','case_id'=>'nullable|uuid','version_id'=>'nullable|uuid','selected_only'=>'nullable|boolean','actual_from'=>'nullable|date_format:Y-m-d','actual_to'=>'nullable|date_format:Y-m-d|before_or_equal:'.C::now('Asia/Jakarta')->toDateString().'']);
        $f += $r->validate(['invoice_module' => ['nullable', Rule::in(['ar', 'ap'])],'funding_page'=>'nullable|integer|between:1,10000','actual_tx_page'=>'nullable|integer|between:1,10000','drawer'=>['nullable',Rule::in(['edit','opening','receipt','payment','projection','surplus','need'])]]);
        $invoiceModule=$f['invoice_module']??'ar';
        if(isset($f['case_id'])&&(!isset($f['cutoff'])||!isset($f['week_start']))){
            // Preserve old document bookmarks without mixing their workflow into today's table.
            $meta=CashWorkflow::whereIn('kind',WeeklyPlanning::KINDS)->whereIn('company_id',$ids)->findOrFail($f['case_id'],['id','company_id','bank_account_id','sap_data_source_id','environment','currency_code','cutoff','week_start']);
            $context=$r->attributes->get('faros.context');
            if(isset($f['environment']))abort_unless($f['environment']===$meta->environment,404);
            if($context&&$context['mode']==='operational')abort_unless($context['environment']===$meta->environment&&(!$context['source_id']||$context['source_id']===$meta->sap_data_source_id),404);
            foreach(['cutoff','week_start'] as $key)if(isset($f[$key]))abort_unless($f[$key]===$meta->$key,404);
            $url=$r->fullUrlWithQuery(['cutoff'=>$meta->cutoff,'week_start'=>$meta->week_start,'bank_account_id'=>$f['bank_account_id']??$meta->bank_account_id,'currency'=>$f['currency']??$meta->currency_code,'environment'=>$meta->environment]);
            return response('',302,['Location'=>$url,'Cache-Control'=>'private, no-store']);
        }
        $environment=$f['environment']??(app()->environment('production')?'Production':'Testing');$currency=$f['currency']??'IDR';$cutoff=$f['cutoff']??C::now('Asia/Jakarta')->toDateString();$week=$f['week_start']??C::parse($cutoff)->startOfWeek()->addWeek()->toDateString();
        abort_unless(C::parse($week)->dayOfWeekIso===1&&$week>$cutoff&&$cutoff>=C::parse($week)->subDays(7)->toDateString(),422);
        $companies=Company::whereIn('id',$ids)->where('is_active',true)->orderBy('company_code')->get();$selection=(string)($f['company']??'all');$selected=$selection==='all'?$ids:($selection==='custom'?array_map('intval',$f['company_ids']??[]):[(int)$selection]);abort_unless($selected&&!array_diff($selected,$ids),403);
        $accounts=BankAccount::whereIn('company_id',$selected)->where('environment',$environment)->where('currency_code',$currency)->where('is_active',true)->when($r->input('source_id'),fn($q,$id)=>$q->where('sap_data_source_id',(int)$id))->orderBy('company_id')->orderBy('bank_code')->orderBy('id')->limit(1001)->get();abort_if($accounts->count()>1000,422);
        $account=isset($f['bank_account_id'])?$accounts->firstWhere('id',(int)$f['bank_account_id']):$accounts->first();if(isset($f['bank_account_id']))abort_unless($account,404);
        if(config('weekly_workspace.prepared_display')&&(!app()->runningUnitTests()||config('weekly_workspace.test_prepared_display',false))&&!$r->attributes->get('faros.weekly_prepare')){
            $display=app(\App\Services\WorkingCapital\WeeklyBudgetDisplay::class)->read($r,$definition,$tab);
            if($r->expectsJson())return response(json_encode(['status'=>$display['status']],JSON_THROW_ON_ERROR),200,['Content-Type'=>'application/json','Cache-Control'=>'private, no-store']);
            if($display['status']==='READY')return view('workspace.pages.weekly-workspace',$display['data']+['preparedAt'=>$display['at']]);
            return view('workspace.pages.weekly.pending',compact('definition','tab','environment','currency','cutoff','week','companies','accounts','selected','display')+['module'=>'working-capital','operational'=>true,'preview'=>['company'=>'Sesuai hak akses','as_of'=>$cutoff]]);
        }
        $liquidity=app(\App\Services\WorkingCapital\AccountLiquidity::class);$service=app(WeeklyPlanning::class);$positions=[];$forecasts=[];$warnings=[];$plans=[];
        foreach($accounts as $a){$positions[$a->id]=$service->balance($u,$a->id,$cutoff);$positions[$a->id]+=$liquidity->split($positions[$a->id]['balance'],$liquidity->designation($a));if($tab!=='Budget Mingguan'&&$r->attributes->get('faros.weekly_prepare')&&$positions[$a->id]['status']!=='INVALID')$positions[$a->id]+=app(\App\Services\WorkingCapital\WeeklyBankDetails::class)->read($u,$a,$cutoff,$positions[$a->id]['balance']);try{$p=$service->current($a->id,$week);}catch(DomainException){$warnings[]='Bukti rencana salah satu rekening belum valid; rekening lain tetap ditampilkan.';continue;}if($p){$access->authorize($u,'working_capital.view',$p->company_id);$plans[$a->id]=$p;if($p->cutoff!==$cutoff){$warnings[]='Ada rencana dengan cut-off berbeda; revisi diperlukan sebelum digabung ke proyeksi.';continue;}try{$forecasts[$a->id]=$liquidity->forecast($service->forecast($u,$p),$liquidity->designation($a));}catch(DomainException){$warnings[]='Ada sumber rencana yang perlu diperbarui atau hak counterpart yang belum tersedia.';}}}
        $plan=$account?($plans[$account->id]??null):null;try{$case=isset($f['case_id'])?$service->read($u,$f['case_id']):($tab==='Saldo Cut-off'&&$account?$service->current($account->id,$week,'cutoff_plan'):$plan);}catch(DomainException){abort(409,'Sumber atau bukti rencana berubah. Muat ulang tanpa pilihan dokumen lama, lalu periksa konfigurasi rekening/sumber.');}
        if($case&&($case->week_start!==$week||$case->cutoff!==$cutoff)){
            if(isset($f['case_id']))abort(404);
            $warnings[]='Dokumen workflow memakai cut-off berbeda. Simpan draft pada periode terpilih sebelum mengajukan review.';$case=null;
        }
        if($case&&isset($f['case_id'])){
            if(isset($f['bank_account_id']))abort_unless($case->bank_account_id===$account?->id,404);
            $account=$accounts->firstWhere('id',$case->bank_account_id);abort_unless($account,404);$plan=$plans[$account->id]??null;
        }
        if($plan&&in_array($tab,['Budget Mingguan','Rencana AR','Rencana AP','Budget vs Actual'],true)){foreach(array_unique(array_column($plan->payload['data']['selections'],'module')) as $module)$access->authorize($u,$module.'.view',$plan->company_id);}
        if($case)abort_unless(in_array($case->company_id,$selected,true)&&$case->environment===$environment&&$case->currency_code===$currency,404);
        $cutoffCases=[];
        if($tab==='Saldo Cut-off')foreach($accounts as $bank){try{$entry=$bank->id===$account?->id&&$case?->kind==='cutoff_plan'?$case:$service->current($bank->id,$week,'cutoff_plan');if($entry&&$entry->cutoff===$cutoff)$cutoffCases[$bank->id]=$entry;}catch(DomainException){$warnings[]='Bukti draft cut-off salah satu rekening perlu diperiksa.';}}
        $catalog=null;$catalogError=null;$catalogs=['ar'=>null,'ap'=>null];$catalogErrors=['ar'=>null,'ap'=>null];
        $inlineAccountSelected=$account&&($r->filled('bank_account_id')||$r->query('drawer')==='edit'||$accounts->count()===1);
        if($inlineAccountSelected&&$tab==='Budget Mingguan')foreach(['ar','ap'] as $kind){
            if(!$access->allows($u,$kind.'.view',$account->company_id)){
                $catalogErrors[$kind]='Hak akses untuk melihat invoice '.strtoupper($kind).' belum tersedia. Hubungi administrator untuk memeriksa akses perusahaan dan modul.';
            }else{try{
                $filters=$kind===$invoiceModule?$f:array_diff_key($f,array_flip(['search','open_status','match_status','due_from','due_to','invoice_page','selected_only']));
                $catalogs[$kind]=app(WeeklyInvoiceCatalog::class)->page($u,$account,$kind,$filters);
                $catalogs[$kind]['rows']->appends(['invoice_module'=>$kind]+($kind===$invoiceModule?[]:array_fill_keys(['search','selected_only','open_status','match_status','due_from','due_to'],null)));
            }catch(DomainException){$catalogErrors[$kind]='Analisis invoice terbaru belum tersedia atau belum lolos verifikasi. Periksa hasil sync dan menu rekonsiliasi terkait.';}}
        }
        $catalog=$catalogs[$invoiceModule];$catalogError=$catalogErrors[$invoiceModule];
        $snapshots=CashSnapshot::where('kind','weekly_plan')->whereIn('bank_account_id',$accounts->modelKeys())->where('environment',$environment)->where('currency_code',$currency)->where('week_start',$week)->where('cutoff',$cutoff)->orderBy('approved_at')->orderBy('revision')->limit(1001)->get();abort_if($snapshots->count()>1000,422);
        $baseline=null;$actual=null;
        if($account){$baseline=isset($f['version_id'])?$snapshots->firstWhere('id',$f['version_id']):$snapshots->firstWhere('bank_account_id',$account->id);if(isset($f['version_id']))abort_unless($baseline&&$baseline->bank_account_id===$account->id,404);}
        if($baseline&&$tab==='Budget vs Actual'){try{$actual=app(WeeklyActual::class)->read($u,$baseline);}catch(DomainException){$warnings[]='Actual belum memenuhi bukti bank/klasifikasi yang dibutuhkan.';}}
        $actualTransactions=$account&&$tab==='Budget vs Actual'?\App\Models\BankTransaction::where('bank_account_id',$account->id)->where('environment',$environment)->where('currency_code',$currency)->whereBetween('transaction_date',[$f['actual_from']??$week,$f['actual_to']??min(C::parse($week)->addDays(6)->toDateString(),now('Asia/Jakarta')->toDateString())])->orderBy('transaction_date')->paginate(20,['id','transaction_date','debit_amount','credit_amount'],'actual_tx_page')->withQueryString():null;
        $actualCases=$account&&$tab==='Budget vs Actual'?CashWorkflow::where('kind','weekly_actual')->where('bank_account_id',$account->id)->where('week_start',$week)->where('cutoff',$cutoff)->orderByDesc('revision')->limit(100)->get():collect();
        foreach($actualCases as $entry)app(CashEvidence::class)->workflow($entry);
        $funding=CashWorkflow::where('kind','holding_leg')->whereIn('company_id',$ids)->whereIn('counterparty_company_id',$ids)->where('environment',$environment)->where('currency_code',$currency)->where('week_start',$week)->where('cutoff',$cutoff)->where(fn($q)=>$q->whereIn('company_id',$selected)->orWhereIn('counterparty_company_id',$selected))->orderByDesc('created_at')->paginate(20,['*'],'funding_page')->withQueryString();
        foreach($funding as $leg)app(CashEvidence::class)->workflow($leg);
        $holdingCompanyIds=app(\App\Services\WorkingCapital\HoldingConfiguration::class)->ids();
        $canConfigureHolding=$access->allows($u,'admin.companies');
        $effectiveFunding=$service->funding($u,$environment,$currency,$week,$cutoff);
        $abilities=[];foreach(['plan','submit','review','approve','request_funding','funding.approve','export','classify'] as $right)$abilities[$right]=$account&&$access->allows($u,'working_capital.'.$right,$account->company_id);
        $sum=function(string $key)use($accounts,$forecasts){$values=[];foreach($accounts as $a){$v=$forecasts[$a->id][match($key){'ending'=>'cash_ending','free_cash'=>'cash_free',default=>$key}]??null;if($v===null)return null;$values[]=$v;}return $values?D::sum($values):null;};
        $openingValues=array_filter(array_column($positions,'cash_balance'),fn($x)=>$x!==null);$missingCompanies=array_values(array_diff($selected,$accounts->pluck('company_id')->unique()->all()));
        $totals=['opening'=>!$missingCompanies&&count($openingValues)===$accounts->count()&&$accounts->isNotEmpty()?D::sum($openingValues):null,'opening_subtotal'=>$openingValues?D::sum($openingValues):null,'valid'=>count($openingValues),'accounts'=>$accounts->count(),'ar'=>$missingCompanies?null:$sum('ar'),'ap'=>$missingCompanies?null:$sum('ap'),'expense'=>$missingCompanies?null:$sum('expense'),'ending'=>$missingCompanies?null:$sum('ending'),'free'=>$missingCompanies?null:$sum('free_cash'),'funding_in'=>$missingCompanies?null:$sum('funding_in'),'funding_out'=>$missingCompanies?null:$sum('funding_out')];
        $totals['signed_opening']=$liquidity->sum(array_column($positions,'balance'));$totals['kmk_used']=$liquidity->sum(array_column($positions,'kmk_used'));$totals['kmk_accounts']=count(array_filter($positions,fn($p)=>($p['liquidity_type']??'operating')==='kmk'));
        if($missingCompanies)$warnings[]=count($missingCompanies).' perusahaan belum memiliki rekening aktif pada mata uang ini; total konsolidasi belum lengkap.';
        $companyForecasts=[];foreach($selected as $company){$subset=$accounts->where('company_id',$company);$group=['company_id'=>$company,'accounts'=>$subset->count()];foreach(['ar','ap','expense','before_funding','funding_in','funding_out','ending','reserve','restricted_cash','free_cash'] as $key){$values=[];foreach($subset as $bank){$values[]=$forecasts[$bank->id][match($key){'before_funding'=>'cash_before_funding','ending'=>'cash_ending','free_cash'=>'cash_free',default=>$key}]??null;}$group[$key]=$values&&!in_array(null,$values,true)?D::sum($values):null;}$companyForecasts[$company]=$group;}
        $totals['receipts']=$missingCompanies?null:$sum('receipts');
        foreach($companyForecasts as $company=>&$group){$subset=$accounts->where('company_id',$company);$values=$subset->map(fn($bank)=>$forecasts[$bank->id]['receipts']??null)->all();$group['receipts']=$values&&!in_array(null,$values,true)?D::sum($values):null;}unset($group);
        $actualCompany=[];
        if($tab==='Budget vs Actual')foreach($accounts as $bank){$base=$baseline&&$baseline->bank_account_id===$bank->id?$baseline:$snapshots->firstWhere('bank_account_id',$bank->id);$entry=null;if($base){try{$entry=$base->id===$baseline?->id?$actual:app(WeeklyActual::class)->read($u,$base);}catch(DomainException){$warnings[]='Actual salah satu rekening belum lolos verifikasi.';}}$company=$bank->company_id;$actualCompany[$company]??=['accounts'=>0,'approved'=>0,'complete'=>true,'planned'=>array_fill_keys(['ar','other_receipt','ap','expense','funding'],'0.0000'),'known'=>array_fill_keys(['ar','other_receipt','ap','expense','funding'],'0.0000')];$row=&$actualCompany[$company];$row['accounts']++;if(!$base||!$entry){$row['complete']=false;unset($row);continue;}$row['approved']++;$row['complete']=$row['complete']&&$entry['complete'];$proof=app(CashEvidence::class)->snapshot($base)['result'];foreach(['ar','other_receipt','ap','expense','funding'] as $category){$row['known'][$category]=D::add($row['known'][$category],$entry['known'][$category]);$planned=$category==='funding'?D::sub($proof['funding_in'],$proof['funding_out']):($proof[$category]??'0.0000');$row['planned'][$category]=D::add($row['planned'][$category],$planned);}unset($row);}
        $dailyAccounts=[];$dailyCompanies=[];$projector=app(\App\Services\WorkingCapital\WeeklyCashProjection::class);
        foreach($accounts as $bank){
            $legs=[];foreach($effectiveFunding as $leg){$fd=$leg->payload['input']['data'];if($leg->bank_account_id===$bank->id)$legs[]=['direction'=>'out','date'=>$fd['date'],'amount'=>$fd['amount']];if((int)$fd['target_account_id']===$bank->id)$legs[]=['direction'=>'in','date'=>$fd['date'],'amount'=>$fd['amount']];}
            $validPlan=isset($forecasts[$bank->id])?($plans[$bank->id]->payload['data']??null):null;
            $dailyAccounts[$bank->id]=$projector->account($week,$positions[$bank->id]['balance'],$validPlan,$legs);
            if(isset($forecasts[$bank->id])&&$dailyAccounts[$bank->id]['days'][6]['ending']!==$forecasts[$bank->id]['ending']){
                foreach($dailyAccounts[$bank->id]['days'] as &$day){$day['ending']=$day['free']=null;}unset($day);
                $warnings[]='Ada funding historis yang belum mempunyai jadwal harian sebanding; saldo setelah funding harian belum tersedia.';
            }
            $dailyAccounts[$bank->id]=$liquidity->daily($dailyAccounts[$bank->id],$positions[$bank->id]['balance'],$liquidity->designation($bank));
            $dailyAccounts[$bank->id]['lines']=array_values(array_filter($dailyAccounts[$bank->id]['lines'],fn($line)=>!in_array($line['category'],['ar','ap'],true)||$access->allows($u,$line['category'].'.view',$bank->company_id)));
            foreach($dailyAccounts[$bank->id]['lines'] as &$line){$line['bank_account_id']=$bank->id;$line['company_id']=$bank->company_id;$line['planning_status']=$plans[$bank->id]->status;}unset($line);
        }
        foreach($selected as $company)$dailyCompanies[$company]=$projector->combine($accounts->where('company_id',$company)->map(fn($bank)=>$dailyAccounts[$bank->id])->values()->all());
        $dailyTotal=$projector->combine(array_values($dailyCompanies));
        $draft=$plan?->payload['data']??['selections'=>[],'expenses'=>[],'minimum_cash'=>null];$editable=$abilities['plan']&&(!$plan||($plan->maker_id===$u->id&&in_array($plan->status,['draft','changes_requested','withdrawn'],true))||$plan->status==='approved');
        $operational=true;$module='working-capital';$preview=['company'=>'Sesuai hak akses','as_of'=>$cutoff];$financialPage=['schema'=>'faros.financial.v3.1','label'=>'DATA OPERASIONAL FAROS','note'=>'Perencanaan kas; sumber SAP read-only dan bukti bank lokal'];
        app(AuditTrailService::class)->append('working_capital','cash.weekly_workspace_viewed','workspace',actorId:$u->id,after:['entity_ids'=>$selected,'environment'=>$environment,'counts'=>['accounts'=>$accounts->count(),'valid'=>$totals['valid']],'label'=>'Weekly '.$week.' / '.$tab]);
        return view('workspace.pages.weekly-workspace',compact('definition','tab','module','operational','preview','financialPage','companies','accounts','account','selection','selected','environment','currency','cutoff','week','f','invoiceModule','positions','forecasts','companyForecasts','totals','plans','plan','case','draft','editable','warnings','catalog','catalogError','catalogs','catalogErrors','inlineAccountSelected','funding','effectiveFunding','snapshots','baseline','actual','actualCompany','actualTransactions','actualCases','abilities','holdingCompanyIds','canConfigureHolding','dailyAccounts','dailyCompanies','dailyTotal','cutoffCases'));
    }
    public function save(Request $r,string $kind)
    {
        try{
            $input=$r->all();if($r->filled('plan_payload')){$r->validate(['plan_payload'=>'required|json|max:1000000']);$payload=json_decode($r->input('plan_payload'),true,flags:JSON_THROW_ON_ERROR);$input=array_replace($input,array_intersect_key($payload,array_flip(['selections','expenses','receipts','minimum_cash','restricted_cash','confirmed'])));}
            $returnTab=$r->input('return_tab','Budget Mingguan');
            if(in_array($returnTab,['Rencana AR','Rencana AP','Forecast'],true))$returnTab='Budget Mingguan';
            $w=app(WeeklyPlanning::class)->save($r->user(),$kind,$input);
            $destination=['module'=>'working-capital','mode'=>'operational','tab'=>$returnTab,'bank_account_id'=>$w->bank_account_id,'cutoff'=>$w->cutoff,'week_start'=>$w->week_start,'case_id'=>$w->id];
            if($kind==='weekly_plan'&&in_array($r->input('invoice_module'),['ar','ap'],true))$destination['invoice_module']=$r->input('invoice_module');
            $url=route('workspace.show',$destination);
            if($r->expectsJson())return response()->json(['id'=>$w->id,'version'=>$w->version,'revision'=>$w->revision,'status'=>$w->status,'url'=>$url]);return redirect($url)->with('status','Draft tersimpan sebagai versi baru; tidak ada transaksi SAP/bank.');
        }catch(DomainException $e){return $this->failure($r,$e);}
    }
    public function transition(Request $r,string $weekly,string $action)
    {
        $d=$r->validate(['version'=>'required|integer|min:1','comment'=>'nullable|string|max:500']);
        try{$w=app(WeeklyPlanning::class)->transition($r->user(),$weekly,$action,(int)$d['version'],$d['comment']??'');if($r->expectsJson())return response()->json(['id'=>$w->id,'version'=>$w->version,'status'=>$w->status]);return back()->with('status','Status rencana diperbarui: '.$w->status.'. Tidak ada posting SAP atau transfer bank.');}catch(DomainException $e){return $this->failure($r,$e);}
    }
    public function cutoff(Request $r)
    {
        $d=$r->validate(['accounts'=>'required|array|min:1|max:100','accounts.*'=>'required|integer|distinct','cutoff'=>'required|date_format:Y-m-d|before_or_equal:'.C::now('Asia/Jakarta')->toDateString().'','week_start'=>'required|date_format:Y-m-d','operation'=>['required',Rule::in(['validate','draft','submit'])],'request_key'=>'required|uuid']);
        try{$result=DB::transaction(function()use($r,$d){$out=[];$service=app(WeeklyPlanning::class);sort($d['accounts']);foreach($d['accounts'] as $id){$a=$service->account($r->user(),(int)$id,'working_capital.plan');$proof=$service->balance($r->user(),$a->id,$d['cutoff']);if($d['operation']!=='draft'&&$proof['balance']===null)throw new DomainException('WEEKLY_CUTOFF_UNPROVEN');$out[]=$proof;if($d['operation']==='validate')continue;
            $request=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,$d['request_key'].'|'.$a->id.'|'.$d['operation']);$existing=CashWorkflow::where('maker_id',$r->user()->id)->where('request_key',hash('sha256',$request))->first();if($existing){$service->read($r->user(),$existing->id);if($existing->kind!=='cutoff_plan'||$existing->cutoff!==$d['cutoff']||$existing->week_start!==$d['week_start'])throw new DomainException('CASH_IDEMPOTENCY_CONFLICT');continue;}$old=$service->current($a->id,$d['week_start'],'cutoff_plan');$w=$service->save($r->user(),'cutoff_plan',['bank_account_id'=>$a->id,'cutoff'=>$d['cutoff'],'week_start'=>$d['week_start'],'base_id'=>$old?->id,'revision'=>$old?->status==='approved','reason'=>'Penetapan saldo cut-off dari bukti sumber','request_key'=>$request]);if($d['operation']==='submit')$service->transition($r->user(),$w->id,'submit',$w->version);
        }return $out;});if($r->expectsJson())return response()->json(['status'=>'success','accounts'=>$result]);return back()->with('status','Pemeriksaan cut-off selesai: '.count($result).' rekening.');}catch(DomainException $e){return $this->failure($r,$e);}
    }
    public function export(Request $r,string $snapshot)
    {
        $s=CashSnapshot::where('kind','weekly_plan')->findOrFail($snapshot);$w=app(WeeklyPlanning::class)->read($r->user(),$s->cash_workflow_id);app(AccessControl::class)->authorize($r->user(),'working_capital.export',$s->company_id);$p=app(CashEvidence::class)->snapshot($s);$data=$p['input']['data'];
        foreach(array_unique(array_column($data['selections'],'module')) as $module)app(AccessControl::class)->authorize($r->user(),$module.'.view',$s->company_id);
        $section=$r->query('section','plan');abort_unless(in_array($section,['plan','actual','funding'],true),422);$additional=[];
        foreach($p['result']['funding_snapshot_ids']??[] as $id){$leg=CashSnapshot::where('kind','holding_leg')->findOrFail($id);$fd=app(CashEvidence::class)->snapshot($leg)['input']['data'];foreach($fd['company_ids'] as $company)app(AccessControl::class)->authorize($r->user(),'working_capital.export',$company);$additional[]=['frozen_funding',$fd['leg'],$fd['date'],$fd['amount'],'approved snapshot '.$leg->id.' / source '.$leg->bank_account_id.' / target '.$fd['target_account_id'].' / '.$fd['mechanism']];}
        if($section==='funding')foreach(app(WeeklyPlanning::class)->funding($r->user(),$s->environment,$s->currency_code,$s->week_start,$s->cutoff) as $leg){$fd=$leg->payload['input']['data'];if(!in_array($s->bank_account_id,[$leg->bank_account_id,$fd['target_account_id']],true))continue;foreach($fd['company_ids'] as $company)app(AccessControl::class)->authorize($r->user(),'working_capital.export',$company);$additional[]=['funding_approved_asof',$fd['leg'],$fd['date'],$fd['amount'],'Separate approval / snapshot '.$leg->id.' / pool '.($fd['pool_id']??'contribution').' / source '.$leg->bank_account_id.' / target '.$fd['target_account_id'].' / '.$fd['mechanism']];}
        if($section==='actual'){$actual=app(WeeklyActual::class)->read($r->user(),$s);foreach(['ar','other_receipt','ap','expense','funding'] as $category){$additional[]=['actual_final',$category,$actual['as_of'],$actual['actual'][$category]??'UNKNOWN',$actual['status']];$additional[]=['actual_verified_subset',$category,$actual['as_of'],$actual['known'][$category],'Not a final total'];$additional[]=['variance_final',$category,$actual['as_of'],$actual['variance'][$category]??'UNKNOWN','Approved baseline '.$s->id];}foreach($actual['unfulfilled'] as $l)$additional[]=['unfulfilled',$l['key'],$l['date'],$l['remaining'],'overrun '.$l['overrun']];foreach($actual['unmatched'] as $l)$additional[]=['actual_unmatched',$l['id'],$l['date'],$l['amount'],$l['state']];foreach($actual['timing'] as $l)$additional[]=['timing',$l['line_key'],$l['date'],$l['amount'],$l['state']];}
        app(AuditTrailService::class)->append('working_capital','cash.weekly_exported','cash_snapshot',$s->id,$r->user()->id,$s->company_id,after:['checksum'=>$s->content_hash,'version'=>$s->revision]);
        if($r->query('format')==='print')return response()->view('workspace.pages.weekly.print',compact('s','data','p','additional','section'))->header('Cache-Control','private, no-store');
        return response()->streamDownload(function()use($s,$data,$p,$additional){$f=fopen('php://output','w');fwrite($f,"\xEF\xBB\xBF");fputcsv($f,['company_id','account_id','week','cutoff','currency','approved_revision','type','document_category','date','amount','notes'],';',escape:'');
            $prefix=[$s->company_id,$s->bank_account_id,$s->week_start,$s->cutoff,$s->currency_code,$s->revision];foreach($data['receipts']??[] as $l)fputcsv($f,[...$prefix,'non_ar',$this->csv($l['reference']),$l['date'],$l['amount'],$this->csv($l['description'])],';',escape:'');foreach($data['selections'] as $l)fputcsv($f,[...$prefix,$l['module'],$this->csv($l['doc_num']),$l['date'],$l['amount'],$this->csv($l['note']??'')],';',escape:'');foreach($data['expenses'] as $l)fputcsv($f,[...$prefix,'non_ap',$l['category'],$l['date'],$l['amount'],$this->csv($l['description'])],';',escape:'');foreach(['before_funding','funding_in','funding_out','ending','reserve','restricted_cash','free_cash'] as $k)fputcsv($f,[...$prefix,'forecast',$k,'',$p['result'][$k]??'UNKNOWN','Approved frozen plan'], ';',escape:'');foreach($additional as $line)fputcsv($f,[...$prefix,...array_map(fn($v)=>$this->csv((string)$v),$line)],';',escape:'');fclose($f);},'faros-weekly-'.$s->week_start.'-r'.$s->revision.'.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
    }
    public function exportScope(Request $r)
    {
        $f=$r->validate(['company_ids'=>'required|array|min:1|max:100','company_ids.*'=>'required|integer|distinct|min:1','environment'=>['required',Rule::in(['Testing','Production'])],'currency'=>'required|regex:/^[A-Z]{3}$/D','cutoff'=>'required|date_format:Y-m-d|before_or_equal:'.C::now('Asia/Jakarta')->toDateString(),'week_start'=>'required|date_format:Y-m-d','baseline'=>['nullable',Rule::in(['first','latest'])],'section'=>['nullable',Rule::in(['plan','funding','actual'])]]);
        abort_unless(C::parse($f['week_start'])->dayOfWeekIso===1&&$f['week_start']>$f['cutoff']&&$f['cutoff']>=C::parse($f['week_start'])->subDays(7)->toDateString(),422);
        try{$report=app(\App\Services\WorkingCapital\WeeklyScopeReport::class)->rows($r->user(),$f);}catch(DomainException $e){return $this->failure($r,$e);}
        app(AuditTrailService::class)->append('working_capital','cash.weekly_scope_exported','workspace',actorId:$r->user()->id,after:['entity_ids'=>$f['company_ids'],'counts'=>['accounts'=>$report['accounts'],'approved'=>$report['approved']],'label'=>$f['week_start'].' / '.($f['section']??'plan')]);
        return response()->streamDownload(function()use($report){$out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,['company_id','account_id','week','cutoff','currency','approved_revision','snapshot_id','type','document_category','date','amount','notes'],';',escape:'');foreach($report['rows'] as $row){$row[8]=$this->csv((string)$row[8]);$row[11]=$this->csv((string)$row[11]);fputcsv($out,$row,';',escape:'');}fclose($out);},'faros-weekly-scope-'.$f['week_start'].'-'.($f['section']??'plan').'.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
    }
    private function csv(string $v):string { if(preg_match('/^-?[0-9]+(?:\.[0-9]{1,4})?$/D',$v))return $v;return preg_match('/^[\s]*[=+@\-]/u',$v)?"'".$v:$v; }
    private function failure(Request $r,DomainException $e)
    {
        $code=preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'WEEKLY_EVIDENCE_UNAVAILABLE';
        $message=match($code){'WEEKLY_KMK_LIMIT_UNVERIFIED'=>'Rencana menambah pemakaian KMK, tetapi limit dan izin penarikan belum terverifikasi. Simpan draft untuk review fasilitas.','WEEKLY_KMK_FUNDING_POLICY_REQUIRED'=>'Rekening KMK memerlukan kebijakan penarikan/pelunasan terpisah. Gunakan rekening kas operasional untuk funding holding.','LOAN_SOURCE_REQUIRED'=>'Pilih cicilan atau leasing dari Master Cicilan & Leasing approved.','LOAN_COMMITTED_AMOUNT_EXCEEDED'=>'Nominal cicilan melampaui sisa alokasi lintas minggu/rekening.','LOAN_USE_NATIVE_AP'=>'Cicilan terkait AP dipilih melalui invoice Pembayaran AP.','LOAN_APPROVED_VERSION_CHANGED'=>'Master approved berubah. Muat ulang lalu pilih cicilan dari versi terbaru.','WEEKLY_RESTRICTED_EXCEEDS_RESERVE'=>'Porsi restricted cash tidak boleh melebihi saldo minimum total.','WEEKLY_CUTOFF_UNPROVEN'=>'Saldo cut-off belum terbukti. Lengkapi statement approved pada tanggal yang dipilih.','CASH_PLAN_CAPACITY_EXCEEDED'=>'Rencana melebihi outstanding atau sudah dialokasikan ke rencana lain.','CASH_REVISION_STALE','CASH_STALE_VERSION'=>'Versi berubah. Muat ulang agar tidak menimpa perubahan pengguna lain.','WEEKLY_HOLDING_NOT_CONFIGURED'=>'Perusahaan holding belum dikonfigurasi oleh Finance/Admin.','WEEKLY_RESERVE_REQUIRED'=>'Tetapkan minimum cash sebelum mengajukan review.','CASH_SEPARATION_REQUIRED'=>'Tahap ini membutuhkan reviewer/approver sesuai kebijakan pemisahan tugas.','WEEKLY_APPROVED_PLAN_REQUIRED'=>'Sumber dan tujuan harus mempunyai rencana mingguan approved.','CASH_FUNDING_CAPACITY_EXCEEDED'=>'Dana tersedia pada tanggal transfer tidak mencukupi setelah reserve dan komitmen.','WEEKLY_SOURCE_CHANGED'=>'Sumber invoice berubah. Muat ulang dan periksa kembali pilihan.',default=>'Proses belum dapat dilanjutkan. Periksa tanggal, status, izin dan bukti sumber ('.$code.').'};
        return $r->expectsJson()?response()->json(['message'=>$message,'code'=>$code],409):back()->withErrors(['weekly'=>$message])->withInput();
    }
}
