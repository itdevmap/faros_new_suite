<?php

namespace App\Http\Controllers;

use App\Models\{BankAccount, Company, SapDataSource};
use App\Services\{AccessControl, AuditTrailService, ManagedWorkerSupervisor};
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
        $export = ($data['format'] ?? null) === 'csv';
        $canExport = !array_filter($ids,fn($id)=>!app(AccessControl::class)->allows($request->user(),'reports.export',$id));
        abort_if($export && !$canExport, 403);

        try { $display = app(DashboardDisplayProjection::class)->read('bank_consolidation', $request->user(), $input); }
        catch (\DomainException) { $display = ['status'=>'FAILED','data'=>null,'prepared_at'=>null]; }
        $model = $display['data'];
        $status = match (true) {
            !empty($display['refresh_error']) => 'FAILED',
            !empty($model['pending']) && in_array($display['status'], ['READY','PREPARING','REFRESHING'], true)
                && app(ManagedWorkerSupervisor::class)->state('dashboard')['state'] === 'waiting_memory' => 'WAITING_MEMORY',
            $display['status'] === 'READY' && !empty($model['pending']) => 'PREPARING',
            default => $display['status'],
        };
        $bankOnly = !empty($model['bank_only']);
        $canExport = $canExport && !$bankOnly;
        $revision=$model?hash('sha256',json_encode($model,JSON_THROW_ON_ERROR)):null;
        if ($request->boolean('refresh') && !$export) {
            return response()->json(['status'=>$status,'revision'=>$revision])->header('Cache-Control','private, no-store');
        }

        $filtered = isset($data['q']) || isset($data['status']) || isset($data['issue']);
        $visible = [];
        foreach ($model['companies'] ?? [] as $company) {
            $company['visible_rows'] = array_values(array_filter($company['rows'], fn ($row) =>
                $row['currency'] === $currency && $this->matches($company, $row, $data)));
            if ($filtered && !$company['visible_rows']) {
                continue;
            }
            $visible[] = $company;
        }
        $sort=$data['sort']??'company'; $direction=($data['direction']??'asc')==='desc'?-1:1;
        usort($visible,function($a,$b)use($sort,$currency,$direction){
            if($sort==='company')return $direction*strcmp($a['code'],$b['code']);
            if($sort==='accounts')return $direction*(($a['groups'][$currency]['accounts']??0)<=>($b['groups'][$currency]['accounts']??0));
            $x=$a['groups'][$currency][$sort]??null;$y=$b['groups'][$currency][$sort]??null;
            if($x===null||$y===null)return $x===$y?0:($x===null?1:-1);
            return $direction*\App\Support\Decimal::cmp($x,$y);
        });
        $visibleAccounts = array_sum(array_map(fn ($company) => count($company['visible_rows']), $visible));
        if ($export) {
            abort_if($bankOnly,409,'Saldo bank sudah tersedia. Ekspor dibuka setelah pemeriksaan GL dan rekonsiliasi selesai.');
            abort_unless($model,409,'Ringkasan belum tersedia. Muat ulang sebelum mengekspor.');
            return $this->export($request, $input, $visible);
        }
        app(AuditTrailService::class)->append('reports','reports.bank_consolidation_viewed','dashboard',actorId:$request->user()->id,
            after:['environment'=>$input['environment'],'status'=>$status,'counts'=>['companies'=>count($ids)],'description'=>'Exact cutoff '.$input['cutoff']]);
        $operational=true;$dashboard2=true;$dashboardWorkspace=true;$preview=[];
        return response()->view('workspace.pages.bank-consolidation',compact('input','display','status','model','bankOnly','visible','visibleAccounts','filtered','currency','currencies','companies','accountSummary','data','canExport','operational','dashboard2','dashboardWorkspace','preview','revision'))->header('Cache-Control','private, no-store');
    }

    private function export(Request $request, array $input, array $visible)
    {
        app(AuditTrailService::class)->append('reports','reports.bank_consolidation_exported','dashboard',actorId:$request->user()->id,
            after:['environment'=>$input['environment'],'description'=>'Exact cutoff '.$input['cutoff']]);

        return response()->streamDownload(function () use ($visible, $input) {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file,['Company','Bank','Account (last six)','Currency','Cut-off','Verified bank','Provisional bank','Evidence date','SAP GL','Bank minus GL','Status','Statement snapshot','Source ID','Last sync'],escape:'');
            foreach ($visible as $company) {
                foreach ($company['visible_rows'] as $row) {
                    $values = [$company['code'],$row['bank'],$row['account'],$row['currency'],$input['cutoff'],$row['verified'],$row['provisional'],$row['evidence_date'],$row['gl'],$row['difference'],$row['status'],$row['snapshot_id'],$row['source_id'],$row['last_sync']];
                    fputcsv($file,array_map(fn($value)=>is_string($value)&&preg_match('/^[=+@\t\r-]/',$value)&&!is_numeric($value)?"'".$value:$value,$values),escape:'');
                }
            }
            fclose($file);
        },'faros-bank-consolidation-'.$input['cutoff'].'.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
    }

    private function matches(array $company,array $r,array $data): bool
    {
        if(($data['issue']??null)==='difference' && ($r['difference']===null || \App\Support\Decimal::cmp($r['difference'],'0')===0))return false;
        if(($data['issue']??null)==='gl_missing' && ($r['verified']===null || $r['gl']!==null))return false;
        return (!isset($data['status'])||$r['status']===$data['status']) && (!isset($data['q'])||str_contains(mb_strtolower(implode(' ',[$company['code'],$company['name'],$r['bank'],$r['account'],$r['coa']??''])),mb_strtolower($data['q'])));
    }
}
