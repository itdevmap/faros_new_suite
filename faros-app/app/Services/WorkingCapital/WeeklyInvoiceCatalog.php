<?php
namespace App\Services\WorkingCapital;

use App\Models\{ArAnalysisRun,ApAnalysisRun,ArDocumentResult,ApDocumentResult,AuditEvent,BankAccount,SapDataSource,SapSnapshot,User};
use App\Services\AccessControl;
use App\Services\Reconciliation\{ArAnalysis,ApAnalysis,ArPortfolioView,ArReconciliation,ApSourceSettlement,DocumentAnalysisPeriod};
use App\Support\Decimal as D;
use DomainException;

/** Planning adapter over authenticated local mirrors; never syncs or settles invoices. */
class WeeklyInvoiceCatalog
{
    private array $contexts=[];
    public function context(User $actor,BankAccount $a,string $module):array
    {
        if(!in_array($module,['ar','ap'],true))throw new DomainException('WEEKLY_MODULE_INVALID');
        app(AccessControl::class)->authorize($actor,$module.'.view',$a->company_id);
        $key=$actor->id.':'.$a->id.':'.$module;
        if(isset($this->contexts[$key]))return $this->contexts[$key];
        if ($a->sap_data_source_id === null) {
            throw new DomainException('WEEKLY_ACCOUNT_SAP_UNMAPPED');
        }
        $source = SapDataSource::whereKey($a->sap_data_source_id)->where('company_id', $a->company_id)
            ->where('environment', $a->environment)->where('is_active', true)->first();
        if (! $source) {
            throw new DomainException('WEEKLY_SOURCE_MISSING');
        }
        $objects = app($module === 'ar' ? ArReconciliation::class : ApSourceSettlement::class)->requiredObjects();
        $snapshot=SapSnapshot::withRequiredObjects($objects)->inPublicationOrder()
            ->where('company_id',$a->company_id)->where('sap_data_source_id',$source->id)->where('environment',$a->environment)->where('company_db',$source->company_db)
            ->first();
        if(!$snapshot||!$snapshot->publication_sequence)throw new DomainException('WEEKLY_SOURCE_MISSING');
        $class=$module==='ar'?ArAnalysisRun::class:ApAnalysisRun::class;$table=$module.'_analysis_runs';
        $run=DocumentAnalysisPeriod::fullRuns($class::query(), $module)->select($table.'.*')->selectSub(AuditEvent::select('sequence')->whereColumn('entity_id',$table.'.id')->where('action',$module.'.analysis_queued')->orderByDesc('sequence')->limit(1),'request_sequence')
            ->where('company_id',$a->company_id)->where('sap_data_source_id',$source->id)->where('environment',$a->environment)->where('company_db',$source->company_db)
            ->whereIn('sap_snapshot_id',app(\App\Services\Reconciliation\PublicationIdentity::class)->ids($snapshot))->where('cutoff',$snapshot->period_end)->where('currency_code',$a->currency_code)->orderByDesc('request_sequence')->first();
        if(!$run||$run->status!=='completed'||!$run->request_sequence)throw new DomainException('WEEKLY_ANALYSIS_NOT_READY');
        $engine=app($module==='ar'?ArAnalysis::class:ApAnalysis::class);$payload=$engine->verify($actor,$run);
        return $this->contexts[$key]=compact('run','source','snapshot','payload','engine');
    }
    public function item(User $actor,BankAccount $a,string $module,string $id):array
    {
        $c=$this->context($actor,$a,$module);$class=$module==='ar'?ArDocumentResult::class:ApDocumentResult::class;
        $row=$class::where($module.'_analysis_run_id',$c['run']->id)->where('family',$module==='ar'?'Invoices':'PurchaseInvoices')->findOrFail($id);
        $doc=$c['engine']->document($row);$p=$c['payload']['portfolio'][$id]??null;
        if(!$p||($doc['portfolio']??null)!==$p||($doc['cancelled']??true)||$p['open']===null||D::cmp($p['open'],'0')<=0||$row->currency_code!==$a->currency_code)throw new DomainException('WEEKLY_INVOICE_NOT_OPEN');
        return ['id'=>$row->id,'module'=>$module,'run_id'=>$c['run']->id,'snapshot_id'=>$c['snapshot']->id,'source_id'=>$a->sap_data_source_id,'source_version'=>$c['source']->version,
            'invoice_key'=>$row->source_key,'doc_num'=>$doc['doc_num'],'partner'=>$doc['card_name'],'due_date'=>$p['due_date'],'original'=>$p['total'],'outstanding'=>D::of($p['open']),
            'as_of'=>$p['as_of'],'matching_status'=>$row->matching_status,'currency'=>$a->currency_code];
    }
    public function page(User $actor,BankAccount $a,string $module,array $filters):array
    {
        $c=$this->context($actor,$a,$module);$class=$module==='ar'?ArDocumentResult::class:ApDocumentResult::class;$table=$module.'_document_results';
        $q=$class::where($module.'_analysis_run_id',$c['run']->id)->where('family',$module==='ar'?'Invoices':'PurchaseInvoices');
        app(ArPortfolioView::class)->join($q,app(ArPortfolioView::class)->index([$c['run']]),$table);
        $q->where('portfolio_open','>','0')->where('portfolio_state','!=','CANCELED');
        if(!empty($filters['match_status']))$q->where($table.'.matching_status',$filters['match_status']);
        if(($filters['open_status']??null)==='partial')$q->whereColumn('portfolio_open','<','portfolio_total');
        if(($filters['open_status']??null)==='full')$q->whereColumn('portfolio_open','=','portfolio_total');
        if(!empty($filters['due_from']))$q->where('portfolio_due','>=',$filters['due_from']);
        if(!empty($filters['due_to']))$q->where('portfolio_due','<=',$filters['due_to']);
        $search=trim((string)($filters['search']??''));
        if($search!==''){
            // Existing HMAC tokens support whole words only. Search authenticated encrypted
            // documents in bounded batches; never persist a plaintext name/reference index.
            // Apply every scope/filter first and search before server-side pagination.
            $matches=[];
            (clone $q)->select($table.'.*')->chunkById(250,function($batch)use(&$matches,$c,$search){
                foreach($batch as $row){
                    $document=$c['engine']->document($row);
                    if($this->matchesSearch($document,$search))$matches[]=$row->id;
                }
            },$table.'.id','id');
            $q->whereIn($table.'.id',$matches);
        }
        $rows=$q->orderBy('portfolio_due')->orderBy('source_key')->paginate(15,[$table.'.*'],'invoice_page',(int)($filters['invoice_page']??1))->withQueryString();
        $items=[];foreach($rows as $r)$items[]=$this->item($actor,$a,$module,$r->id);
        return ['rows'=>$rows,'items'=>$items,'run_id'=>$c['run']->id,'snapshot_cutoff'=>$c['run']->cutoff,'captured_at'=>$c['snapshot']->captured_at];
    }
    public function matchesSearch(array $document,string $search):bool
    {
        $needle=trim($search);
        if($needle==='')return true;
        foreach([$document['doc_num']??'', $document['card_name']??$document['partner']??'', $document['card_code']??'', ...($document['references']??[])] as $value){
            if(mb_stripos((string)$value,$needle)!==false)return true;
        }
        return false;
    }
}
