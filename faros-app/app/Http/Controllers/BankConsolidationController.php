<?php

namespace App\Http\Controllers;

use App\Models\{BankAccount, Company, SapDataSource};
use App\Services\{AccessControl, AuditTrailService};
use App\Services\Reporting\{BankBalanceConsolidation, DashboardDisplayProjection};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BankConsolidationController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['company_id' => 'nullable|integer|min:1', 'source_id' => 'nullable|integer|min:1',
            'environment' => ['nullable', Rule::in(['Testing','Production'])],
            'cutoff' => 'nullable|date_format:Y-m-d|before_or_equal:today', 'currency' => 'nullable|regex:/^[A-Z]{3}$/D',
            'q' => 'nullable|string|max:100', 'sort' => ['nullable',Rule::in(['company','accounts','verified','difference'])],
            'direction' => ['nullable',Rule::in(['asc','desc'])], 'status' => ['nullable',Rule::in(['VALID','REVIEW','PROVISIONAL','MISSING'])],
            'issue' => ['nullable',Rule::in(['difference','gl_missing'])],
            'format' => ['nullable',Rule::in(['csv'])], 'refresh' => 'nullable|boolean']);
        $service = app(BankBalanceConsolidation::class); $allowed = $service->allowed($request->user());
        abort_unless($allowed, 403);
        $context = $request->attributes->get('faros.context');
        if (($context['mode'] ?? null) === 'preview') { return redirect()->route('context.index')->with('control_error', 'Pilih sumber operasional untuk konsolidasi saldo aktual.'); }
        $ids = !empty($data['company_id']) ? [(int)$data['company_id']] : $allowed;
        $input = ['company_ids' => $ids, 'source_id' => isset($data['source_id']) ? (int)$data['source_id'] : null,
            'environment' => $data['environment'] ?? (app()->environment('production') ? 'Production' : 'Testing'),
            'cutoff' => $data['cutoff'] ?? now('Asia/Jakarta')->toDateString(), 'currency' => 'IDR'];
        $service->authorize($request->user(), $input);
        if ($input['source_id']) {
            abort_unless(SapDataSource::whereKey($input['source_id'])->whereIn('company_id',$ids)->where('environment',$input['environment'])->where('is_active',true)->exists(), 404);
        }
        if (empty($data['cutoff'])) {
            $accountIds=BankAccount::whereIn('company_id',$ids)->where('environment',$input['environment'])->where('is_active',true)
                ->when($input['source_id'],fn($q,$id)=>$q->where('sap_data_source_id',$id))->select('id');
            $latest=\App\Models\ApprovedStatementSnapshot::whereIn('bank_account_id',$accountIds)->whereIn('company_id',$ids)
                ->where('environment',$input['environment'])->where('period_end','<=',now('Asia/Jakarta')->toDateString())->max('period_end');
            if($latest)$input['cutoff']=$latest;
        }
        $companies = Company::whereIn('id', $allowed)->orderBy('company_code')->get();
        // Account metadata is cheap and authorized independently of financial proof.
        // Keep the workspace useful while the worker verifies monetary values.
        $accountSummary = BankAccount::whereIn('company_id',$ids)->where('environment',$input['environment'])->where('is_active',true)
            ->when($input['source_id'],fn($q,$id)=>$q->where('sap_data_source_id',$id))
            ->selectRaw('company_id, currency_code, COUNT(*) AS account_count')->groupBy('company_id','currency_code')->get();
        $currencies = $accountSummary->pluck('currency_code')->unique()->sort()->values()->all();
        $currency = $data['currency'] ?? ($currencies[0] ?? 'IDR');
        try { $display = app(DashboardDisplayProjection::class)->read('bank_consolidation', $request->user(), $input); }
        catch (\DomainException) { $display = ['status'=>'FAILED','data'=>null,'prepared_at'=>null]; }
        $canExport = !array_filter($ids,fn($id)=>!app(AccessControl::class)->allows($request->user(),'reports.export',$id));
        $model = $display['data'];
        if ($request->input('format') === 'csv') {
            abort_unless($canExport,403); abort_unless($model,409,'Ringkasan masih disiapkan; ekspor setelah siap.');
            app(AuditTrailService::class)->append('reports','reports.bank_consolidation_exported','dashboard',actorId:$request->user()->id,
                after:['environment'=>$input['environment'],'description'=>'Exact cutoff '.$input['cutoff']]);
            return response()->streamDownload(function () use ($model,$input,$data,$currency) {
                $f=fopen('php://output','w'); fwrite($f,"\xEF\xBB\xBF");
                fputcsv($f,['Company','Bank','Account (last six)','Currency','Cut-off','Verified bank','Provisional bank','Evidence date','SAP GL','Bank minus GL','Status','Statement snapshot','Source ID','Last sync'],escape:'');
                foreach($model['companies'] as $company) foreach($company['rows'] as $r) {
                    if($r['currency']!==$currency || (!$this->matches($company,$r,$data)))continue;
                    $values=[$company['code'],$r['bank'],$r['account'],$r['currency'],$input['cutoff'],$r['verified'],$r['provisional'],$r['evidence_date'],$r['gl'],$r['difference'],$r['status'],$r['snapshot_id'],$r['source_id'],$r['last_sync']];
                    fputcsv($f,array_map(fn($v)=>is_string($v)&&preg_match('/^[=+@\t\r-]/',$v)&&!is_numeric($v)?"'".$v:$v,$values),escape:'');
                } fclose($f);
            },'faros-bank-consolidation-'.$input['cutoff'].'.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
        }
        $visible=[];
        foreach($model['companies']??[] as $company) {
            $company['visible_rows']=array_values(array_filter($company['rows'],fn($r)=>$r['currency']===$currency && $this->matches($company,$r,$data)));
            if((!empty($data['status'])||!empty($data['issue'])) && !$company['visible_rows'])continue;
            if(!empty($data['q']) && !$company['visible_rows'] && !str_contains(mb_strtolower($company['code'].' '.$company['name']),mb_strtolower($data['q'])))continue;
            $visible[]=$company;
        }
        $sort=$data['sort']??'company'; $direction=($data['direction']??'asc')==='desc'?-1:1;
        usort($visible,function($a,$b)use($sort,$currency,$direction){
            if($sort==='company')return $direction*strcmp($a['code'],$b['code']);
            if($sort==='accounts')return $direction*($a['accounts']<=>$b['accounts']);
            $x=$a['groups'][$currency][$sort]??null;$y=$b['groups'][$currency][$sort]??null;
            if($x===null||$y===null)return $x===$y?0:($x===null?1:-1);
            return $direction*\App\Support\Decimal::cmp($x,$y);
        });
        $revision=$model?hash('sha256',json_encode($model,JSON_THROW_ON_ERROR)):null;
        if($request->boolean('refresh'))return response()->json([
            'status'=>!empty($model['pending'])?'PREPARING':$display['status'],'revision'=>$revision,
        ])->header('Cache-Control','private, no-store');
        app(AuditTrailService::class)->append('reports','reports.bank_consolidation_viewed','dashboard',actorId:$request->user()->id,
            after:['environment'=>$input['environment'],'status'=>$display['status'],'counts'=>['companies'=>count($ids)],'description'=>'Exact cutoff '.$input['cutoff']]);
        $operational=true;$dashboard2=true;$dashboardWorkspace=true;$preview=[];
        return response()->view('workspace.pages.bank-consolidation',compact('input','display','model','visible','currency','currencies','companies','accountSummary','data','canExport','operational','dashboard2','dashboardWorkspace','preview','revision'))->header('Cache-Control','private, no-store');
    }

    private function matches(array $company,array $r,array $data): bool
    {
        if(($data['issue']??null)==='difference' && ($r['difference']===null || \App\Support\Decimal::cmp($r['difference'],'0')===0))return false;
        if(($data['issue']??null)==='gl_missing' && ($r['verified']===null || $r['gl']!==null))return false;
        return (empty($data['status'])||$r['status']===$data['status']) && (empty($data['q'])||str_contains(mb_strtolower(implode(' ',[$company['code'],$company['name'],$r['bank'],$r['account'],$r['coa']??''])),mb_strtolower($data['q'])));
    }
}
