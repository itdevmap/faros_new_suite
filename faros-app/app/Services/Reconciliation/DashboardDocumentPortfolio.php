<?php
namespace App\Services\Reconciliation;

use App\Services\Sap\SapLocalCurrency;
use App\Models\{ArAnalysisRun,ApAnalysisRun,SapDataSource,SapSnapshot,AuditEvent,User};
use App\Services\{AccessControl,AuditTrailService};
use App\Support\Decimal as D;
use DomainException;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Validation\Rule;

/** Display-only bridge to existing authenticated AR/AP analysis. Never settlement/forecast evidence. */
class DashboardDocumentPortfolio
{
    public function read(User $actor,array $input):array
    {
        $f=Validator::make($input,['company_ids'=>'required|array|min:1|max:100','company_ids.*'=>'required|integer|min:1|distinct','source_id'=>'nullable|integer|min:1','environment'=>['required',Rule::in(['Testing','Production'])],'currency'=>'required|regex:/^[A-Z]{3}$/D','cutoff'=>'required|date_format:Y-m-d|before_or_equal:today'])->validate();
        $f['company_ids']=array_map('intval',$f['company_ids']);
        return DB::transaction(function()use($actor,$f){
            $out=[];foreach(['ar','ap'] as $module){
                $out[$module]=$this->empty($module);
                if(!config('v2.'.$module.'_workspace'))continue;
                $out[$module]['enabled']=true;
                foreach($f['company_ids'] as $id){if(!app(AccessControl::class)->allows($actor,$module.'.view',$id)){$out[$module]['status']='NOT_AUTHORIZED';continue 2;}}
                $out[$module]=$this->module($actor,$f,$module);
            }
            app(AuditTrailService::class)->append('reports','reports.document_portfolio_viewed','dashboard',actorId:$actor->id,after:['environment'=>$f['environment'],'counts'=>['ar_sources'=>$out['ar']['verified_sources'],'ap_sources'=>$out['ap']['verified_sources']]]);
            return $out;
        },3);
    }

    public function defaultCutoff(User $actor,array $input):?string
    {
        $ids=array_map('intval',$input['company_ids']??[]);if(!$ids)return null;
        foreach($ids as $id){foreach(['ar.view','ap.view','reports.view'] as $right)if(!app(AccessControl::class)->allows($actor,$right,$id))return null;}
        $sources=SapDataSource::whereIn('company_id',$ids)->where('environment',$input['environment'])->where('is_active',true)->when($input['source_id']??null,fn($q,$id)=>$q->whereKey($id))->pluck('id');
        return collect([ArReconciliation::class, ApSourceSettlement::class])
            ->map(fn ($engine) => SapSnapshot::whereIn('sap_data_source_id', $sources)
                ->withRequiredObjects(app($engine)->requiredObjects())->max('period_end'))->filter()->min();
    }

    private function empty(string $module):array
    {
        return ['module'=>$module,'enabled'=>false,'status'=>'DISABLED','amount'=>null,'display_amount'=>null,'known_amount'=>'0.0000','overdue'=>null,'display_overdue'=>null,'known_overdue'=>'0.0000','due_soon'=>'0.0000','due_today'=>'0.0000','future'=>'0.0000','documents'=>0,'open_count'=>0,'unknown'=>0,'unknown_due'=>0,'overdue_count'=>0,'due_soon_count'=>0,'done'=>0,'partial_matches'=>0,'waiting'=>0,'review'=>0,'discrepancy'=>0,'unmatched'=>0,'strict_unknown'=>0,'aging'=>array_fill_keys(ArPortfolio::BUCKETS,'0.0000'),'as_of'=>[],'expected_sources'=>0,'verified_sources'=>0,'issues'=>[],'runs'=>[],'partial'=>false,'overdue_partial'=>false,'scope_complete'=>false];
    }

    private function module(User $actor,array $f,string $module):array
    {
        $out=$this->empty($module);$out['enabled']=true;
        $sources=SapDataSource::whereIn('company_id',$f['company_ids'])->where('environment',$f['environment'])->where('is_active',true)->when($f['source_id']??null,fn($q,$id)=>$q->whereKey($id))->orderBy('id')->limit(101)->get();
        if($sources->count()>100)throw new DomainException('DASHBOARD_SOURCE_LIMIT');
        $out['expected_sources']=$sources->count();
        if(!$sources->count()||array_diff($f['company_ids'],$sources->pluck('company_id')->all()))$out['issues'][]='SOURCE_MISSING';
        $runClass=$module==='ar'?ArAnalysisRun::class:ApAnalysisRun::class;$service=app($module==='ar'?ArAnalysis::class:ApAnalysis::class);$family=$module==='ar'?'Invoices':'PurchaseInvoices';$table=$module.'_document_results';$runColumn=$module.'_analysis_run_id';$unclassified=0;
        foreach($sources as $source){
            if (app(SapLocalCurrency::class)->resolve($source) === null) {
                $out['issues'][] = 'SAP_LOCAL_CURRENCY_REQUIRED';
                continue;
            }
            $objects = app($module === 'ar' ? ArReconciliation::class : ApSourceSettlement::class)->requiredObjects();
            $snapshot = SapSnapshot::where('sap_data_source_id', $source->id)
                ->where('period_start', '<=', $f['cutoff'])->where('period_end', '>=', $f['cutoff'])
                ->withRequiredObjects($objects)->inPublicationOrder()->first();
            if(!$snapshot){$out['issues'][]='SNAPSHOT_MISSING';continue;}
            $run=$runClass::where('sap_data_source_id',$source->id)->where('sap_snapshot_id',$snapshot->id)->where('cutoff',$f['cutoff'])->where('currency_code',$f['currency'])->select($module.'_analysis_runs.*')->selectSub(AuditEvent::select('sequence')->whereColumn('entity_id',$module.'_analysis_runs.id')->where('action',$module.'.analysis_queued')->orderByDesc('sequence')->limit(1),'request_sequence')->orderByDesc('request_sequence')->first();
            if(!$run||$run->status!=='completed'){$out['issues'][]=$run&&in_array($run->status,['queued','running'],true)?'ANALYSIS_PENDING':'ANALYSIS_MISSING';continue;}
            try{$p=$service->verify($actor,$run);$index=app(ArPortfolioView::class)->index([$run]);$rows=DB::table($table)->where($runColumn,$run->id)->where('family',$family)->get(['id','matching_status','open_amount']);if($rows->count()!==count($index))throw new DomainException('DASHBOARD_PORTFOLIO_INTEGRITY');}
            catch(DomainException){$out['issues'][]='ANALYSIS_UNVERIFIED';continue;}
            $out['verified_sources']++;$out['as_of'][]=\Carbon\CarbonImmutable::parse($snapshot->captured_at,'UTC')->timezone('Asia/Jakarta')->toDateString();$out['runs'][]=['source_id'=>$source->id,'company_id'=>$source->company_id,'id'=>$run->id,'snapshot_id'=>$snapshot->id];$unclassified+=(int)($p['coverage']['unclassified_currency']['invoices']??0);
            foreach($rows as $row){$v=$index[$row->id]??null;if(!$v)throw new DomainException('DASHBOARD_PORTFOLIO_INTEGRITY');$out['documents']++;$out['as_of'][]=$v['as_of'];if($row->open_amount===null)$out['strict_unknown']++;
                $key=match($row->matching_status){'MATCHED'=>'done','PARTIAL_MATCH'=>'partial_matches','WAITING_SOURCE'=>'waiting','NEEDS_REVIEW'=>'review','DISCREPANCY'=>'discrepancy',default=>'unmatched'};$out[$key]++;
                if($v['open']===null){$out['unknown']++;continue;}$out['known_amount']=D::add($out['known_amount'],$v['open']);if(D::cmp($v['open'],'0')<=0)continue;$out['open_count']++;
                foreach($v['aging'] as $bucket=>$amount)$out['aging'][$bucket]=D::add($out['aging'][$bucket],$amount);
                foreach(['overdue'=>'known_overdue','due_soon'=>'due_soon','due_today'=>'due_today','not_due'=>'future'] as $from=>$to)$out[$to]=D::add($out[$to],$v[$from]);
                if(D::cmp($v['overdue'],'0')>0)$out['overdue_count']++;if(D::cmp($v['due_soon'],'0')>0)$out['due_soon_count']++;if(D::cmp($v['aging']['unknown'],'0')>0)$out['unknown_due']++;
            }
        }
        $out['as_of']=array_values(array_unique($out['as_of']));if(count($out['as_of'])>1)$out['issues'][]='EXTRACTION_DATES_DIFFER';if($unclassified)$out['issues'][]='CURRENCY_UNCLASSIFIED';$out['issues']=array_values(array_unique($out['issues']));
        $out['scope_complete']=!$out['issues']&&$out['expected_sources']>0&&$out['verified_sources']===$out['expected_sources'];
        if($out['scope_complete']){
            $out['amount']=$out['unknown']?null:$out['known_amount'];$out['overdue']=$out['unknown']||$out['unknown_due']?null:$out['known_overdue'];
            $hasKnown=$out['documents']>$out['unknown'];$out['display_amount']=$out['amount']??($hasKnown?$out['known_amount']:null);$out['display_overdue']=$out['overdue']??($hasKnown?$out['known_overdue']:null);
            $out['partial']=$out['amount']===null&&$out['display_amount']!==null;$out['overdue_partial']=$out['overdue']===null&&$out['display_overdue']!==null;
        }
        $out['status']=!$out['scope_complete']?'WAITING_SOURCE':($out['unknown']||$out['unknown_due']?'PARTIAL':'AVAILABLE');return $out;
    }
}
