<?php
namespace App\Services\WorkingCapital;

use App\Http\Controllers\WeeklyWorkspaceController;
use App\Models\User;
use App\Services\{AccessControl,AuditTrailService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache,Crypt,DB,Schema};

/** Encrypted, actor-specific prepared view. Commands always revalidate original evidence. */
class WeeklyBudgetDisplay
{
    public function read(Request $request,array $definition,string $tab,bool $prepare=false,?string $expected=null):array
    {
        $actor=$request->user();$scope=$this->scope($request,$tab);
        if($expected!==null&&!hash_equals($scope,$expected))return ['status'=>'SUPERSEDED'];
        $key='faros:weekly-budget:v1:'.$scope;$cache=Cache::store('file');
        if(!$prepare&&is_string($raw=$cache->get($key))){try{
            $json=Crypt::decryptString($raw);$value=json_decode(gzdecode($json,32*1024*1024),true,512,JSON_THROW_ON_ERROR);
            if(($value['scope']??'')===$scope&&$value['at']>=time()-900&&$value['at']<=time())return ['status'=>'READY','data'=>$this->decode($value['data']),'at'=>$value['at']];
        }catch(\Throwable){$cache->forget($key);}}
        if(!$prepare){
            if(config('queue.default')==='sync')return ['status'=>'WORKER_REQUIRED'];
            if($cache->add($key.':requested',true,30)){
                \App\Jobs\WarmWeeklyBudget::dispatch($actor->id,Crypt::encryptString(json_encode(['query'=>$request->query(),'context'=>$request->attributes->get('faros.context'),'definition'=>$definition,'tab'=>$tab],JSON_THROW_ON_ERROR)),$scope)->onQueue(config('v2.display_queue','reconciliation_display'))->afterCommit();
                app(\App\Services\Reconciliation\DisplayRuntime::class)->ensure();
            }
            return ['status'=>$cache->get($key.':failed')?'FAILED':'PREPARING'];
        }
        $lock=$cache->lock($key.':building',450);if(!$lock->get())return ['status'=>'PREPARING'];
        try{
            $request->attributes->set('faros.weekly_prepare',true);
            $view=app(\App\Services\Reconciliation\BankDisplayReadScope::class)->run(fn()=>match($tab){
                'Installments'=>app(\App\Http\Controllers\LoanScheduleController::class)->prepared($request),
                'InstallmentAP'=>app(\App\Http\Controllers\LoanScheduleController::class)->preparedInvoices($request),
                default=>app(WeeklyWorkspaceController::class)->page($request,$definition,$tab)});
            if(!hash_equals($scope,$this->scope($request,$tab)))return ['status'=>'SUPERSEDED'];
            $data=is_array($view)?$view:$view->getData();
            if(isset($data['catalog']['rows']))$data['catalog']['rows']->setCollection(collect($data['catalog']['items']));
            foreach($data['catalogs']??[] as $entry)if(isset($entry['rows']))$entry['rows']->setCollection(collect($entry['items']));
            $value=['scope'=>$scope,'at'=>time(),'data'=>$this->encode($data)];
            $bytes=json_encode($value,JSON_THROW_ON_ERROR);if(strlen($bytes)>32*1024*1024)throw new \DomainException('WEEKLY_DISPLAY_SIZE');
            $cache->put($key,Crypt::encryptString(gzencode($bytes,6)),900);$cache->forget($key.':failed');
            app(AuditTrailService::class)->append('working_capital','cash.weekly_display_prepared','workspace',actorId:$actor->id,after:['checksum'=>$scope,'status'=>'READY']);
            return ['status'=>'READY','data'=>$data,'at'=>$value['at']];
        }catch(\Throwable $e){$cache->put($key.':failed',true,30);throw $e;}
        finally{$lock->release();$cache->forget($key.':requested');}
    }

    private function scope(Request $r,string $tab):string
    {
        $access=app(AccessControl::class);$ids=$access->companyIds($r->user(),'working_capital.view');if(!$ids)$access->authorize($r->user(),'working_capital.view');sort($ids);
        $parts=[];
        // No payload scans, SAP reads or source document parsing in HTTP.
        foreach(['companies','bank_accounts','sap_data_sources','cash_workflows','cash_snapshots','approved_statement_snapshots','bank_statements','statement_parse_runs','bank_transactions','sap_snapshots','ar_analysis_runs','ap_analysis_runs','reconciliation_cases'] as $table){
            if(!Schema::hasTable($table))continue;
            $columns=Schema::getColumnListing($table);$fields=array_values(array_intersect(['id','company_id','sap_data_source_id','environment','company_db','currency_code','is_active','is_holding','version','status','revision','content_hash','updated_at','completed_at','approved_at','transaction_date','approved_statement_snapshot_id','credit_amount','debit_amount','running_balance','reference_hash'],$columns));
            if(in_array($table,['companies','bank_accounts','sap_data_sources'],true))$fields=$columns;
            $q=\App\Services\Sap\SapPublicationPurpose::nativeMetadata(DB::table($table),$table);if($table==='companies')$q->whereIn('id',$ids);elseif(in_array('company_id',$columns,true))$q->whereIn('company_id',$ids);
            if(in_array('environment',$columns,true))$q->where('environment',$r->input('environment',app()->environment('production')?'Production':'Testing'));
            $hash=hash_init('sha256');foreach($q->orderBy('id')->select($fields)->cursor() as $row)hash_update($hash,json_encode((array)$row,JSON_THROW_ON_ERROR));$parts[$table]=hash_final($hash);
        }
        // Only this actor's permitted environment can contribute source evidence.
        // Testing/other-company sync must not continuously supersede a Production build.
        $sources=DB::table('sap_data_sources')->whereIn('company_id',$ids)->where('environment',$r->input('environment',app()->environment('production')?'Production':'Testing'))->pluck('id');
        $parts['generation']=['sap'=>\App\Services\Sap\SapPublicationPurpose::nativeGeneration($sources),'other'=>DB::table('evidence_read_generations')->whereIn('sap_data_source_id',$sources)->where('module','<>','sap')->max('id')];
        if($tab!=='Budget Mingguan')$parts['gl_evidence']=DB::table('audit_events')->whereIn('company_id',$ids)->where('action','bank.gl_opening_completed')->max('sequence');
        $rights=[];foreach(['working_capital.view','working_capital.plan','working_capital.submit','working_capital.review','working_capital.approve','working_capital.request_funding','working_capital.funding.approve','working_capital.export','working_capital.classify','ar.view','ap.view','admin.companies'] as $right)$rights[$right]=$access->companyIds($r->user(),$right);
        $query=$r->only(['mode','tab','company','company_id','company_ids','source_id','environment','currency','bank_account_id','cutoff','week_start','invoice_module','search','open_status','match_status','due_from','due_to','invoice_page','case_id','version_id','selected_only','actual_from','actual_to','funding_page','actual_tx_page','drawer']);ksort($query);$context=$r->attributes->get('faros.context');
        // These panes are local drawer navigation, not different financial data.
        // Edit remains distinct because it prepares the invoice catalog.
        if(($query['drawer']??null)!=='edit')unset($query['drawer']);
        if(!in_array($tab,['Installments','InstallmentAP'],true)){
            $query['cutoff']=$query['cutoff']??now('Asia/Jakarta')->toDateString();
            $query['week_start']=$query['week_start']??\Carbon\CarbonImmutable::parse($query['cutoff'])->startOfWeek()->addWeek()->toDateString();
        }
        if($tab==='Budget Mingguan'){
            // The data scope is stable across reapplying the same global source.
            // Mutation forms obtain the NEW revision from the current request at render time.
            if(is_array($context))unset($context['revision']);
            $query['tab']=$tab;
            $query['company']=$query['company']??'all';
            $query['currency']=$query['currency']??'IDR';
            $query['invoice_module']=$query['invoice_module']??'ar';
        }
        ksort($query);
        if($tab==='Installments')$query['page']=(int)$r->input('page',1);
        $files=[];foreach(array_merge(glob(app_path('Services/WorkingCapital/*.php')),[app_path('Http/Controllers/WeeklyWorkspaceController.php'),app_path('Http/Controllers/LoanScheduleController.php')]) as $file)$files[]=hash_file('sha256',$file);
        return hash('sha256',json_encode([config('database.connections.mysql.database'),app()->environment(),$r->user()->id,$ids,$rights,$query,$context,$tab,$parts,$files,config('weekly_workspace')],JSON_THROW_ON_ERROR));
    }

    private const MODELS=[\App\Models\Company::class,\App\Models\BankAccount::class,\App\Models\CashWorkflow::class,\App\Models\CashSnapshot::class,\App\Models\BankTransaction::class];
    private function encode(mixed $v):mixed
    {
        if($v instanceof \DateTimeInterface)return ['@type'=>'date','value'=>$v->format('Y-m-d\TH:i:s.uP')];
        if($v instanceof \Illuminate\Database\Eloquent\Model){if(!in_array($v::class,self::MODELS,true))throw new \DomainException('WEEKLY_DISPLAY_MODEL');return ['@type'=>'model','class'=>$v::class,'attributes'=>$v->getAttributes()];}
        if($v instanceof \Illuminate\Pagination\LengthAwarePaginator)return ['@type'=>'pager','items'=>$this->encode($v->items()),'total'=>$v->total(),'per_page'=>$v->perPage(),'page'=>$v->currentPage(),'options'=>$v->getOptions()];
        if($v instanceof \Illuminate\Support\Collection)return ['@type'=>'collection','eloquent'=>$v instanceof \Illuminate\Database\Eloquent\Collection,'items'=>$this->encode($v->all())];
        if(is_array($v))return array_map(fn($x)=>$this->encode($x),$v);
        if(is_object($v))throw new \DomainException('WEEKLY_DISPLAY_TYPE');return $v;
    }
    private function decode(mixed $v):mixed
    {
        if(!is_array($v))return $v;
        if(isset($v['@type']))return match($v['@type']){
            'date'=>\Carbon\CarbonImmutable::parse($v['value']),
            'model'=>$this->model($v),
            'collection'=>$v['eloquent']?new \Illuminate\Database\Eloquent\Collection($this->decode($v['items'])):collect($this->decode($v['items'])),
            'pager'=>new \Illuminate\Pagination\LengthAwarePaginator($this->decode($v['items']),$v['total'],$v['per_page'],$v['page'],$v['options']),
            default=>throw new \DomainException('WEEKLY_DISPLAY_TYPE')};
        return array_map(fn($x)=>$this->decode($x),$v);
    }
    private function model(array $v):\Illuminate\Database\Eloquent\Model
    {
        if(!in_array($v['class'],self::MODELS,true))throw new \DomainException('WEEKLY_DISPLAY_MODEL');
        $model=new $v['class'];$model->setRawAttributes($v['attributes'],true);$model->exists=true;return $model;
    }
}
