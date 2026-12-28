<?php

namespace App\Services\Reconciliation;

use App\Services\Sap\SapLocalCurrency;
use App\Models\{ArAnalysisRun,ArDocumentResult,SapSnapshot,SapDataSource,User};
use App\Services\{AccessControl,AuditTrailService};
use App\Support\Decimal as D;
use DomainException;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Support\Str;

/** Authenticated SQL read model. Source settlement remains DocumentSettlement. */
class ArAnalysis
{
    public const INDEX=['id','ar_analysis_run_id','family','source_key','card_hash','search_tokens','document_order','posting_date','due_date','currency_code','matching_status','sap_status','evidence_status','aging_bucket','document_total','open_amount','applied_amount','unapplied_amount','score','payload_hash'];
    public function searchHash(string $value):string{return hash_hmac('sha256',mb_strtoupper(trim($value)),config('intake.account_hash_key'));}
    private function searchTokens(array $p):array {
        $values=[$p['doc_num'],$p['card_code'],$p['card_name'],...($p['references']??[])];$tokens=[];
        foreach($values as $value){$words=[$value,...(preg_split('/[\s\-\/]+/u',$value,-1,PREG_SPLIT_NO_EMPTY)?:[])];foreach($words as $word){$tokens[$this->searchHash($word)]=true;}}
        foreach($p['applications']??[] as $application){if($application['kind']==='payment'){$tokens[$this->searchHash('payment_date:'.$application['date'])]=true;}}
        return array_keys($tokens);
    }
    public function hash(array $p):string{return app(MatchingEvidence::class)->hash($p);}
    private const CODE_FILES = [
        'ArAnalysis.php', 'ArPortfolio.php', 'ArReadiness.php', 'ArRecommendations.php',
        'ArReconciliation.php', 'ArApplicationDates.php', 'ArSourceGraph.php',
        'DocumentSettlement.php', 'PaymentInstruments.php', 'FinancialEvidenceProjection.php',
        'DocumentEvidenceScope.php', 'DocumentAnalysisPeriod.php', 'InvoiceSourceReferences.php',
        'DocumentSourceFacts.php', 'DownPaymentEvidence.php', 'DownPaymentSettlement.php',
        'DocumentExposure.php', 'AnalysisResultRecords.php', 'SourceApplicationIndex.php',
    ];

    public function code(): string
    {
        return \App\Support\AnalysisCodeVersion::resolve('ar', \App\Support\SourceCodeFingerprint::files(
            array_map(fn ($file) => __DIR__.'/'.$file, self::CODE_FILES),
        ));
    }
    public function inputHash(string $snapshotId, string $cutoff, string $currency, int $sourceVersion, ?DocumentAnalysisPeriod $period = null, ?string $code = null): string
    {
        $scope = [app(PublicationIdentity::class)->key(SapSnapshot::findOrFail($snapshotId)), $cutoff, $currency, $sourceVersion, $code ?? $this->code()];
        if ($period !== null) {
            $scope[] = $period->query();
        }

        return $this->hash($scope);
    }
    private function context(ArAnalysisRun $run):array {
        $ctx=app(SnapshotEvidence::class)->publishedContext($run->sap_snapshot_id,app(ArReconciliation::class)->requiredObjects(),$run->cutoff);
        foreach(['company_id','sap_data_source_id','environment','company_db'] as $field){if($ctx['snapshot']->$field!==$run->$field){throw new DomainException('AR_SOURCE_CHANGED');}}
        $period = DocumentAnalysisPeriod::fromRun($run);
        $period?->assertCoveredBy($ctx['snapshot'], $run->cutoff);
        if($ctx['source']->version!==$run->source_version||$run->input_hash!==$this->inputHash($run->sap_snapshot_id,$run->cutoff,$run->currency_code,$run->source_version,$period)){throw new DomainException('AR_ANALYSIS_INTEGRITY');}return $ctx;
    }
    public function request(User $actor,array $input,bool $dispatch=true):ArAnalysisRun
    {
        $d=Validator::make($input,['sap_snapshot_id'=>'required|uuid','cutoff'=>'required|date_format:Y-m-d|before_or_equal:today','currency'=>'required|regex:/^[A-Z]{3}$/D','request_key'=>'required|uuid'] + DocumentAnalysisPeriod::rules())->validate();
        $s=SapSnapshot::findOrFail($d['sap_snapshot_id']);app(AccessControl::class)->authorize($actor,'ar.reconcile',$s->company_id);
        $period = DocumentAnalysisPeriod::fromInput($d);
        $period?->assertCoveredBy($s, $d['cutoff']);
        return DB::transaction(function()use($actor,$d,$s,$dispatch,$period){
            app(AccessControl::class)->lockForMutation($actor,'ar.reconcile',$s->company_id);$source=SapDataSource::whereKey($s->sap_data_source_id)->lockForUpdate()->firstOrFail();
            app(SapLocalCurrency::class)->required($source);
            app(SnapshotEvidence::class)->publishedContext($s->id,app(ArReconciliation::class)->requiredObjects(),$d['cutoff']);
            $key=hash('sha256',$d['request_key']);$h=$this->inputHash($s->id,$d['cutoff'],$d['currency'],$source->version,$period);
            if($old=ArAnalysisRun::where('actor_id',$actor->id)->where('request_key',$key)->first()){if($old->input_hash!==$h){throw new DomainException('AR_IDEMPOTENCY_CONFLICT');}return $old;}
            if ($period !== null && ($active = ArAnalysisRun::where('sap_data_source_id', $source->id)
                ->where('cutoff', $d['cutoff'])->where('currency_code', $d['currency'])
                ->whereIn('status', ['queued', 'running'])->where('input_hash', $h)->lockForUpdate()->first())) {
                return $active;
            }
            $metadata = $period ? ['analysis_period' => $period->query()] : [];
            $run=ArAnalysisRun::create(['id'=>(string)Str::uuid(),'company_id'=>$s->company_id,'sap_data_source_id'=>$source->id,'sap_snapshot_id'=>$s->id,'environment'=>$s->environment,'company_db'=>$s->company_db,'source_version'=>$source->version,'actor_id'=>$actor->id,'cutoff'=>$d['cutoff'],'currency_code'=>$d['currency'],'status'=>'queued','request_key'=>$key,'input_hash'=>$h,'payload'=>['code'=>$this->code()]+$metadata]);
            app(AuditTrailService::class)->append('ar','ar.analysis_queued','ar_analysis_run',$run->id,$actor->id,$s->company_id,after:['checksum'=>$h,'status'=>'queued']+($period ? ['reason_code' => DocumentAnalysisPeriod::MARKER] : []));
            if($dispatch){\App\Jobs\AnalyzeReceivables::dispatch($run->id)->onQueue(config('v2.batch_queue','reconciliation_batches'))->afterCommit();}return $run;
        },3);
    }
    public function execute(string $id):void
    {
        $run = ArAnalysisRun::findOrFail($id);
        if ($run->environment !== config('faros.data_partition') || $run->status === 'completed') {
            return;
        }
        if ($run->status === 'failed') {
            throw new DomainException('AR_RUN_FAILED_RETRY_NEW_REQUEST');
        }
        try{
            $actor=User::findOrFail($run->actor_id);app(AccessControl::class)->authorize($actor,'ar.reconcile',$run->company_id);
            $queued=app(MatchingEvidence::class)->event('ar.analysis_queued',$run->id,$run->input_hash);
            $period = DocumentAnalysisPeriod::fromRun($run);
            if($queued->actor_id!==$run->actor_id||$queued->company_id!==$run->company_id||($queued->after_data['reason_code']??null)!==($period?DocumentAnalysisPeriod::MARKER:null)){throw new DomainException('AR_ANALYSIS_INTEGRITY');}
            if(($run->payload['code']??null)!==$this->code()){throw new DomainException('AR_ANALYSIS_CODE_CHANGED');}
            $this->context($run);
            DB::transaction(function()use($run){$r=ArAnalysisRun::whereKey($run->id)->lockForUpdate()->firstOrFail();if($r->status==='queued'){$r->update(['status'=>'running']);app(AuditTrailService::class)->append('ar','ar.analysis_started','ar_analysis_run',$r->id,$r->actor_id,$r->company_id,after:['checksum'=>$r->input_hash,'status'=>'running']);}});
            $e=app(SnapshotEvidence::class)->readDocuments($run->sap_snapshot_id,'ar',$run->cutoff);
            $data=$this->calculate($e,$run->cutoff,$run->currency_code,$period);unset($e);
            DB::transaction(function()use($run,$actor,$data,$period){
                app(AccessControl::class)->lockForMutation($actor,'ar.reconcile',$run->company_id);SapDataSource::whereKey($run->sap_data_source_id)->lockForUpdate()->firstOrFail();
                $current=ArAnalysisRun::whereKey($run->id)->lockForUpdate()->firstOrFail();if($current->status==='completed'){return;}
                if($current->only(['company_id','sap_data_source_id','sap_snapshot_id','environment','company_db','source_version','actor_id','cutoff','currency_code','input_hash'])!==$run->only(['company_id','sap_data_source_id','sap_snapshot_id','environment','company_db','source_version','actor_id','cutoff','currency_code','input_hash'])){throw new DomainException('AR_ANALYSIS_INTEGRITY');}
                $this->context($current);$manifest=[];$customers=[];$portfolio=[];
                foreach($data['documents'] as $p){
                    $storedPayload=app(AnalysisResultRecords::class)->facts($p);
                    $index=['id'=>(string)Str::uuid(),'ar_analysis_run_id'=>$run->id,'family'=>$p['family'],'source_key'=>$p['source_key'],'card_hash'=>hash_hmac('sha256',$p['card_code'],config('intake.account_hash_key')),'posting_date'=>$p['posting_date'],'due_date'=>$p['due_date'],'currency_code'=>$run->currency_code,'matching_status'=>$p['matching_status'],'sap_status'=>$p['sap_status'],'evidence_status'=>$p['evidence_status'],'aging_bucket'=>$p['aging_bucket'],'document_total'=>$p['document_total'],'open_amount'=>$p['open_amount'],'applied_amount'=>$p['applied_amount'],'unapplied_amount'=>$p['unapplied_amount'],'score'=>$p['score'],'payload_hash'=>$this->hash($p)];
                    $index['card_hash']=hash_hmac('sha256',$run->sap_data_source_id.':'.$p['card_code'],config('intake.account_hash_key'));
                    $index['search_tokens']=$this->searchTokens($p);$index['document_order']=ctype_digit($p['doc_num'])&&strlen($p['doc_num'])<=15?(int)$p['doc_num']:null;
                    $index['payload_hash']=$this->hash($storedPayload);$index['index_hash']=$this->hash($index);$record=app(AnalysisResultRecords::class)->store('ar',$run,$index,$storedPayload);$index['id']=$record->id;$manifest[$record->id]=$record->index_hash;
                    if($p['family']==='Invoices'){$portfolio[$index['id']]=$p['portfolio'];$customers[$index['card_hash']]=['name'=>$p['card_name'],'sample'=>$index['id']];}
                }
                app(AnalysisResultRecords::class)->publish('ar',$run,array_keys($manifest));
                $p=['code'=>$this->code(),'namespace'=>$current->only(['company_id','sap_data_source_id','sap_snapshot_id','environment','company_db','source_version','cutoff','currency_code','actor_id','input_hash']),'manifest'=>$manifest,'customers'=>$customers,'summary'=>$data['summary'],'coverage'=>$data['coverage'],'portfolio'=>$portfolio];
                if ($period !== null) {
                    $p['analysis_period'] = $period->query();
                }
                $h=$this->hash($p);$current->update(['status'=>'completed','payload'=>$p,'content_hash'=>$h]);app(AuditTrailService::class)->append('ar','ar.analysis_completed','ar_analysis_run',$run->id,$actor->id,$run->company_id,after:['checksum'=>$h,'status'=>'completed','counts'=>['documents'=>count($manifest)]]);
            },3);
        }catch(\Throwable $ex){$this->failed($id,$ex instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$ex->getMessage())?$ex->getMessage():'AR_ANALYSIS_FAILED');throw $ex;}
    }
    public function failed(string $id,string $reason='AR_ANALYSIS_FAILED'):void
    {
        DB::transaction(function()use($id,$reason){$r=ArAnalysisRun::whereKey($id)->lockForUpdate()->first();if(!$r||$r->status==='completed'){return;}$r->update(['status'=>'failed','reason_code'=>$reason]);$proof=\App\Models\AuditEvent::where('action','ar.analysis_queued')->where('entity_id',$id)->first();$valid=$proof&&app(AuditTrailService::class)->authenticate($proof->id);app(AuditTrailService::class)->append('ar','ar.analysis_failed','ar_analysis_run',$id,$valid?$proof->actor_id:null,$valid?$proof->company_id:null,after:['reason_code'=>$reason,'status'=>'failed']);});
    }
    public function verify(User $actor,ArAnalysisRun $run,bool $fresh=true):array
    {
        app(AccessControl::class)->authorize($actor,'ar.view',$run->company_id);
        return $this->integrity($run,$fresh);
    }
    public function integrity(ArAnalysisRun $run,bool $fresh=true):array
    {
        $p=$run->payload;if($run->status!=='completed'||!hash_equals($run->content_hash??'',$this->hash($p??[]))||($p['namespace']??[])!==$run->only(['company_id','sap_data_source_id','sap_snapshot_id','environment','company_db','source_version','cutoff','currency_code','actor_id','input_hash'])){throw new DomainException('AR_ANALYSIS_INTEGRITY');}
        app(MatchingEvidence::class)->event('ar.analysis_completed',$run->id,$run->content_hash);
        if($fresh){$this->context($run);if(($p['code']??null)!==$this->code()){throw new DomainException('AR_ANALYSIS_CODE_CHANGED');}}
        $n=0;
        foreach(ArDocumentResult::where('ar_analysis_run_id',$run->id)->select([...self::INDEX,'index_hash'])->lazyById(250) as $row){$n++;$h=$this->hash(app(AnalysisResultRecords::class)->index($row,self::INDEX,'ar'));if(($p['manifest'][$row->id]??null)!==$row->index_hash||!hash_equals($row->index_hash,$h)){throw new DomainException('AR_RESULT_INTEGRITY');}}
        if($n!==count($p['manifest'])){throw new DomainException('AR_RESULT_INTEGRITY');}return $p;
    }
    public function document(ArDocumentResult $r):array
    {
        $p=$r->payload;if(!hash_equals($r->payload_hash,$this->hash($p))||!hash_equals($r->index_hash,$this->hash(app(AnalysisResultRecords::class)->index($r,self::INDEX,'ar')))){throw new DomainException('AR_RESULT_INTEGRITY');}return app(AnalysisResultRecords::class)->present('ar',$r,$p);
    }
    public function calculate(array $e,string $cutoff,string $currency,?DocumentAnalysisPeriod $period=null):array
    {
        $localCurrency = app(SapLocalCurrency::class)->required($e['source']);
        $raw=[];$controls=[];$unclassified=['invoices'=>0,'payments'=>0];foreach(['Invoices'=>'invoices','IncomingPayments'=>'payments'] as $family=>$category){foreach($e['objects'][$family] as $document){if(!app(DocumentSourceFacts::class)->excluded($document)&&substr($document['DocDate']??'',0,10)<=$cutoff&&!preg_match('/^[A-Z]{3}$/D',(string)($document['DocCurrency']??''))){$unclassified[$category]++;}}}
        foreach($e['objects']['Invoices'] as $i){if(($i['DocCurrency']??null)===$currency&&substr($i['DocDate']??'',0,10)<=$cutoff){$raw[(string)$i['DocEntry']]=$i;if(!app(DocumentSourceFacts::class)->excluded($i)&&!empty($i['ControlAccount'])){$controls[$i['ControlAccount']]=true;}}}
        $matchingEvidence=$e;foreach(['Invoices','IncomingPayments'] as $type){$matchingEvidence['objects'][$type]=array_values(array_filter($e['objects'][$type],fn($d)=>!app(DocumentSourceFacts::class)->excluded($d)));}
        $rows=[];$ledger=[];$problems=[];
        foreach(array_keys($controls) as $control){try{$controlEvidence=$matchingEvidence;$controlEvidence['objects']=(new DocumentEvidenceScope('ar'))->controlObjects($matchingEvidence['objects'],(string)$control,$currency,$cutoff);$a=app(ArReconciliation::class)->previewVerified($controlEvidence,$cutoff,$currency,(string)$control,isolatePaymentConflicts:true);$ledger[(string)$control]=$a['gl'];foreach($a['rows'] as $row){$rows[$row['invoice_key']]=$row+['control_account'=>(string)$control];}}catch(DomainException $ex){$problems[(string)$control]=preg_match('/^[A-Z0-9_]+$/D',$ex->getMessage())?$ex->getMessage():'AR_SOURCE_UNVERIFIED';}}
        $invoices=[];
        $exposure = app(DocumentExposure::class);
        foreach($raw as $key=>$i){
            $row=$rows[$key]??['invoice_key'=>(string)$key,'card_code'=>$i['CardCode']??'','posting_date'=>substr($i['DocDate'],0,10),'due_date'=>null,'document_total'=>null,'known_applied'=>'0.0000','open_amount'=>null,'residual_upper_bound'=>null,'status'=>'unknown','reasons'=>[$problems[$i['ControlAccount']??'']??'INVOICE_MASTER_INCOMPLETE'],'applications'=>[],'control_account'=>$i['ControlAccount']??''];
            $header=app(DocumentSourceFacts::class)->invoice($i,$currency,$localCurrency);$cancelled=app(DocumentSourceFacts::class)->excluded($i);if($header['cancellation_status']==='UNKNOWN'){$row['reasons'][]='CANCELLATION_ASOF_UNPROVEN';$row['open_amount']=null;}if($cancelled){$row['reasons']=['SAP_DOCUMENT_CANCELED'];$row['applications']=[];$row['known_applied']='0.0000';}
            $conflict=(bool)array_intersect($row['reasons'],['DOCUMENT_CONTROL_TOTAL_CONFLICT','PAYMENT_DOC_TYPE_CONFLICT','PAYMENT_BP_MISMATCH','PAYMENT_LINK_DATE_CONFLICT','CREDIT_BP_MISMATCH','SETTLEMENT_DUPLICATE_APPLICATION','SETTLEMENT_OVERAPPLIED','SETTLEMENT_PAYMENT_CAPACITY']);$matching=$cancelled?'EXCLUDED':($conflict?'DISCREPANCY':($row['open_amount']===null?'NEEDS_REVIEW':(D::cmp($row['open_amount'],'0')===0?'MATCHED':(D::cmp($row['known_applied'],'0')>0?'PARTIAL_MATCH':'UNMATCHED'))));
            $invoices[(string)$key]=['family'=>'Invoices','source_key'=>(string)$key,'doc_num'=>(string)($i['DocNum']??$key),'card_code'=>$row['card_code'],'card_name'=>$i['CardName']??$row['card_code'],'posting_date'=>$row['posting_date'],'due_date'=>$row['due_date'],'currency'=>$currency,'control_account'=>$row['control_account'],'document_total'=>$row['document_total'],'open_amount'=>$row['open_amount'],'residual_upper_bound'=>$row['residual_upper_bound'],'applied_amount'=>$row['known_applied'],'unapplied_amount'=>null,'sap_status'=>$cancelled?'CANCELED':match($i['DocumentStatus']??null){'bost_Open'=>'OPEN','bost_Close'=>'CLOSED',default=>'UNKNOWN'},'sap_status_basis'=>'Current SAP extraction; not historical Internal Reconciliation','matching_status'=>$matching,'evidence_status'=>$cancelled?'excluded':$row['status'],'aging_bucket'=>$this->bucket($row['due_date'],$cutoff),'score'=>null,'reasons'=>$row['reasons'],'applications'=>$row['applications'],'cancelled'=>$cancelled,'sap_cancellation_document'=>($i['CancelStatus']??null)==='csCancellation','source_header'=>$header,'reading_conflicts'=>$cancelled?[]:array_values($row['reading_conflicts']??[]),'references'=>array_values(array_filter([(string)($i['DocNum']??''),$i['NumAtCard']??null]))];
        }
        $linksByPayment=[];foreach($invoices as $invoice){foreach($invoice['applications'] as $application){if($application['kind']==='payment')$linksByPayment[$application['source_key']][$application['key']]=$application+['invoice_key'=>$invoice['source_key']];}}
        $receiptJournals = [];
        foreach ($e['objects']['JournalEntries'] as $entry) {
            if (($entry['OriginalJournal'] ?? null) === 'ttReceipt') {
                $receiptJournals[(string) ($entry['Original'] ?? '')][] = $entry;
            }
        }
        $settlement = app(ArReconciliation::class);
        $payments=[];$excludedAccountPayments=0;$excludedSupplierPayments=0;
        foreach($e['objects']['IncomingPayments'] as $p){
            if(($p['DocCurrency']??null)!==$currency||substr($p['DocDate']??'',0,10)>$cutoff){continue;}if(($p['DocType']??null)==='rAccount'&&isset($p['PaymentInvoices'])&&$p['PaymentInvoices']===[]){$excludedAccountPayments++;continue;}if(($p['DocType']??null)==='rSupplier'&&isset($p['PaymentInvoices'])&&!array_filter($p['PaymentInvoices'],fn($line)=>in_array((string)($line['InvoiceType']??''),['13','it_Invoice'],true))){$excludedSupplierPayments++;continue;}$key=(string)$p['DocEntry'];$links=[];
            if(app(DocumentSourceFacts::class)->excluded($p)){
                $payments[$key]=['family'=>'IncomingPayments','source_key'=>$key,'doc_num'=>(string)($p['DocNum']??$key),'card_code'=>$p['CardCode']??'','card_name'=>$p['CardName']??($p['CardCode']??''),'posting_date'=>substr($p['DocDate'],0,10),'due_date'=>null,'currency'=>$currency,'control_account'=>null,'document_total'=>app(PaymentInstruments::class)->total($p,$currency,$localCurrency),'open_amount'=>null,'applied_amount'=>'0.0000','unapplied_amount'=>null,'sap_status'=>'CANCELED','matching_status'=>'EXCLUDED','evidence_status'=>'excluded','aging_bucket'=>'unknown','score'=>null,'reasons'=>['SAP_DOCUMENT_CANCELED'],'applications'=>[],'references'=>[]];
                continue;
            }
            $links=$linksByPayment[$key]??[];
            $cash=app(PaymentInstruments::class)->total($p,$currency,$localCurrency);$journals=$receiptJournals[$key]??[];$total=$settlement->paymentAllocationCapacity($p,$cash,$currency,$localCurrency,$journals);$applied=D::sum(array_column($links,'amount'));$known=($p['Cancelled']??null)==='tNO'&&$total!==null&&array_key_exists('PaymentInvoices',$p)&&is_array($p['PaymentInvoices'])&&isset($p['PaymentAccounts'])&&$p['PaymentAccounts']===[];
            // Legacy explicit instrument contracts need not have the modern account collection.
            if(!array_key_exists('PaymentAccounts',$p)&&isset($p['CheckSum'],$p['CreditSum'])){$known=($p['Cancelled']??null)==='tNO'&&$total!==null&&isset($p['PaymentInvoices']);}
            $seen=[];$expectedByTarget=[];
            foreach($p['PaymentInvoices']??[] as $line){
                $target=(string)($line['DocEntry']??'');$identity=$target.':'.($line['InstallmentId']??0);
                if(isset($seen[$identity])){$known=false;}$seen[$identity]=true;
                try{
                    $linkDate=app(ArApplicationDates::class)->date($line,$p,$raw[$target]??null);
                    if($linkDate>$cutoff||!in_array((string)($line['InvoiceType']??''),['13','it_Invoice'],true)){$known=false;continue;}
                    $amount=D::of($line[$currency===$localCurrency?'SumApplied':'AppliedFC']??null,'sap',false);
                    $expectedByTarget[$target]=D::add($expectedByTarget[$target]??'0',$amount);
                }catch(DomainException){$known=false;}
            }
            foreach($expectedByTarget as $target=>$expected){$actual=D::sum(array_column(array_filter($links,fn($x)=>$x['invoice_key']===(string)$target),'amount'));if(!isset($invoices[$target])||D::cmp($actual,$expected)!==0){$known=false;}}
            if(count($journals)!==1){$known=false;}else{$j=$journals[0];$credit='0.0000';try{foreach($j['JournalEntryLines']??[] as $line){if(($line['ShortName']??null)===($p['CardCode']??null)){$credit=D::sub($credit,app(ArReconciliation::class)->lineSigned($line,$currency,$localCurrency));}}if($total===null||D::cmp($credit,$total)!==0||substr($j['ReferenceDate']??'',0,10)!==substr($p['DocDate'],0,10)||($j['UseAutoStorno']??null)!=='tNO'||!array_key_exists('StornoDate',$j)||!empty($j['StornoDate'])){$known=false;}}catch(DomainException){$known=false;}}
            if($total!==null&&D::cmp($applied,$total)>0){throw new DomainException('AR_PAYMENT_OVERAPPLIED');}$available=$known?D::sub($total,$applied):null;
            $payments[$key]=['family'=>'IncomingPayments','source_key'=>$key,'doc_num'=>(string)($p['DocNum']??$key),'card_code'=>$p['CardCode']??'','card_name'=>$p['CardName']??($p['CardCode']??''),'posting_date'=>substr($p['DocDate'],0,10),'due_date'=>null,'currency'=>$currency,'control_account'=>null,'document_total'=>$cash,'bank_charge_amount'=>$total!==null&&$cash!==null&&D::cmp($total,$cash)>0?D::sub($total,$cash):null,'open_amount'=>null,'applied_amount'=>$applied,'unapplied_amount'=>$available,'sap_status'=>($p['Cancelled']??null)==='tYES'?'CANCELED':(($p['Cancelled']??null)==='tNO'?'ACTIVE':'UNKNOWN'),'matching_status'=>$known?(D::cmp($available,'0')===0?'MATCHED':(D::cmp($applied,'0')>0?'PARTIAL_MATCH':'UNMATCHED')):(($p['Cancelled']??null)==='tNO'?'WAITING_SOURCE':'NEEDS_REVIEW'),'evidence_status'=>$known?'source_verified':'unknown','aging_bucket'=>'unknown','score'=>null,'reasons'=>$known?[]:['PAYMENT_TOTAL_COVERAGE_UNPROVEN'],'applications'=>array_values($links),'references'=>array_values(array_filter([$p['Reference1']??null,$p['Reference2']??null,$p['TransferReference']??null,$p['CounterReference']??null]))];
        }
        // Validate payment capacity against all applications before narrowing the invoices to match.
        if ($period !== null) {
            $invoices = array_filter($invoices, fn ($invoice) => $period->includes($invoice['posting_date']));
        }
        $asOf=\Carbon\CarbonImmutable::parse($e['snapshot']->captured_at,'UTC')->setTimezone('Asia/Jakarta')->toDateString();
        $downPayments = app(DownPaymentEvidence::class)->byInvoice($e['objects'], 'Invoices', $currency, $localCurrency, $cutoff);
        foreach ($invoices as $key => &$document) {
            $verifiedAdvances = array_column(array_filter($document['applications'], fn ($event) => $event['kind'] === 'down_payment'), null, 'source_key');
            $document['portfolio'] = app(ArPortfolio::class)->invoice($raw[$key], $currency, $localCurrency, $asOf, (bool) $verifiedAdvances);
            if (isset($downPayments[$key])) {
                $document['down_payment_evidence'] = array_map(
                    fn ($evidence) => $evidence + ['settlement_verified' => isset($verifiedAdvances[$evidence['source_key']])],
                    $downPayments[$key]
                );
            }
        }
        unset($document);
        $graph=app(ArSourceGraph::class)->build($matchingEvidence['objects'],array_filter($invoices,fn($i)=>!$i['cancelled']),$cutoff);
        foreach($invoices as $key=>&$document){$document['source_links']=$graph['links'][$key]??[];$document['source_scan']=$graph['scan'][$key]??[];$document['review_owner']=$document['matching_status']==='NEEDS_REVIEW'&&!$document['cancelled']?'SYSTEM':'USER';if($document['review_owner']==='SYSTEM'&&$document['open_amount']===null){$document['matching_status']='WAITING_SOURCE';}}unset($document);
        // AR/AP follows recorded SAP applications and source relationships, without speculative candidates.
        $automatic=0;$automaticAmount='0.0000';
        foreach ($invoices as &$invoice) {
            $invoice['recommendations'] = [];
            $invoice['score'] = null;
            $invoice['matching_method'] = $invoice['matching_status'] === 'MATCHED' ? 'automatic_source_verification' : 'source_analysis';
            if ($invoice['matching_status'] === 'MATCHED') {
                $automatic++;
                $automaticAmount = D::add($automaticAmount, $invoice['applied_amount']);
            }
        }
        unset($invoice);
        if ($period !== null) {
            $payments = $period->matchingPayments($invoices, $payments);
        }
        return ['documents'=>array_values([...array_values($invoices),...array_values($payments)]),'summary'=>['invoices'=>count($invoices),'payments'=>count($payments),'controls'=>array_keys($controls),'control_problems'=>$problems,'excluded_invoices'=>count(array_filter($invoices,fn($i)=>$i['cancelled'])),'excluded_payments'=>count(array_filter($payments,fn($p)=>$p['matching_status']==='EXCLUDED')),'automatic_matches'=>$automatic,'automatic_amount'=>$automaticAmount],'coverage'=>['readiness'=>app(ArReadiness::class)->summarize($invoices,$payments,$e['coverage']),'unclassified_currency'=>$unclassified,'excluded_account_payments'=>$excludedAccountPayments,'excluded_supplier_payments'=>$excludedSupplierPayments,'snapshot_start'=>$e['snapshot']->period_start,'cutoff'=>$cutoff,'source_evidence'=>$e['coverage'],'gl'=>$ledger,'internal_reconciliation_exhaustive'=>false,'downpayments_supported'=>true,'downpayment_source_collected'=>array_key_exists('DownPayments',$e['objects']),'source_object_counts'=>array_map('count',$e['objects']),'source_graph'=>'Native identity links automatically analyzed; monetary settlement requires independently verified applications','scope'=>'Selected source, currency and snapshot window; no company-wide completeness claim']];
    }
    public function bucket(?string $due,string $cutoff):string
    {
        if(!$due){return 'unknown';}$days=(int)(new \DateTimeImmutable($due))->diff(new \DateTimeImmutable($cutoff))->format('%r%a');return $days<0?'not_due':($days<=30?'0_30':($days<=60?'31_60':($days<=90?'61_90':'90_plus')));
    }
}
