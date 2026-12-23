<?php
namespace App\Services\Reconciliation;

use App\Services\Sap\SapLocalCurrency;use App\Models\{ApAnalysisRun,ApDocumentResult,ApExceptionTask,ReconciliationCase,SapDataSource,User};
use App\Services\{AccessControl,AuditTrailService};
use App\Support\Decimal as D;
use App\Support\OperationMessage;
use DomainException;
use Illuminate\Support\Facades\DB;

class ApWorkspace {
    public const TABS=['Dashboard AP','Daftar Invoice','Outgoing Payments','Matching Workspace','Outstanding AP','AP Aging','Exception & Review','Approval','Laporan AP','Pembayaran Holding'];
    public const ALIASES=['Tagihan'=>'Daftar Invoice','Outgoing'=>'Outgoing Payments','Pembayaran'=>'Outgoing Payments','Invoice'=>'Daftar Invoice','Outgoing Payment'=>'Outgoing Payments','Credit Memo'=>'Matching Workspace','Alokasi'=>'Matching Workspace','Aging & AP-to-GL'=>'AP Aging'];
    public function data(User $actor,array $f,string $tab,?string $search=null):array {
        return DB::transaction(function()use($actor,$f,$tab,$search){
            $access=app(AccessControl::class);$ids=$access->companyIds($actor,'ap.view');if(!$ids){$access->authorize($actor,'ap.view');}
            $environment=$f['environment']??(config('faros.data_partition'));
            $sources=SapDataSource::whereIn('company_id',$ids)->where('is_active',true)->where('environment',$environment)->when($f['source_id']??null,fn($q,$id)=>$q->whereKey($id))->when($f['company_id']??null,fn($q,$id)=>$q->where('company_id',$id))->orderBy('id')->limit(100)->get();
            if(!empty($f['source_id'])&&$sources->isEmpty()){abort(404);}
            $requiredObjects = app(ApSourceSettlement::class)->requiredObjects();
            $explicit = $f['snapshot_id'] ?? null;
            $evidence = app(SnapshotEvidence::class);
            $snapshots = $evidence->documentSnapshots($sources, $requiredObjects, $f['cutoff'] ?? null, $explicit);
            if ($explicit) {
                $sources = $sources->where('id', $snapshots->sole()->sap_data_source_id)->values();
            }
            $cutoff=$f['cutoff']??$snapshots->first()?->period_end??now('Asia/Jakarta')->toDateString();$currency=$f['currency']??app(SapLocalCurrency::class)->resolve($sources->first())??'IDR';$runIds=[];$runs=[];$pending=[];$processing=[];$errors=[];$targets=[];
            $analysisNeedsPeriod = false;
            $analysis = app(ApAnalysis::class);
            $results = app(DocumentAnalysisResults::class);
            $requestedPeriod = $results->viewPeriod($f, $cutoff);
            $mergedWindows = [];
            foreach($sources as $s){
                $snapshot=$snapshots->first(fn($x)=>$x->sap_data_source_id===$s->id&&$x->period_start<=$cutoff&&$x->period_end>=$cutoff);
                if(!$snapshot){$errors[]=['source_id'=>$s->id,'reason'=>'Belum ada snapshot yang mencakup cut-off dan objek wajib.'];continue;}
                if ($explicit) {
                    try {
                        $evidence->publishedContext($snapshot->id, $requiredObjects, $cutoff);
                    } catch (DomainException $error) {
                        $errors[] = ['source_id' => $s->id, 'reason' => \App\Support\OperationMessage::forCode($error->getMessage())];
                        continue;
                    }
                }
                if (app(SapLocalCurrency::class)->resolve($s) === null) {
                    $pending[] = $s->id;
                    $errors[] = ['source_id' => $s->id, 'reason' => \App\Support\OperationMessage::forCode('SAP_LOCAL_CURRENCY_REQUIRED')];
                    continue;
                }
                $canAnalyze = $access->allows($actor, 'ap.reconcile', $s->company_id);
                $targets[$s->id] = ['source' => $s, 'snapshot' => $snapshot, 'can_analyze' => $canAnalyze, 'needs_analysis' => false];
                $query = $results->query('ap', $snapshot, $cutoff, $currency);
                if ($requestedPeriod === null) {
                    DocumentAnalysisPeriod::fullRuns($query, 'ap');
                }
                $inputHash = $analysis->inputHash($snapshot->id, $cutoff, $currency, $s->version, $requestedPeriod);
                $exact = (clone $query)->where('input_hash', $inputHash);
                $run = (clone $exact)->first();
                $plan = [];
                if ($requestedPeriod !== null && $run?->status !== 'completed') {
                    $completed = $run ? (clone $exact)->where('status', 'completed')->first() : null;
                    if (!$completed) {
                        $plan = $results->covering($query, $analysis, $requestedPeriod, $s->version);
                        $completed = $plan ? array_values($plan)[0]['run'] : null;
                    }
                    $run = $completed ?? $run;
                }
                if (!$run) {
                    $pending[] = $s->id;
                    $analysisNeedsPeriod = $analysisNeedsPeriod || $canAnalyze;
                    $targets[$s->id]['needs_analysis'] = true;
                    if ($requestedPeriod === null && $query->exists()) {
                        $errors[] = ['source_id' => $s->id, 'reason' => OperationMessage::forCode('AP_ANALYSIS_CODE_CHANGED')];
                    }
                    continue;
                }
                if ($run->status !== 'completed') {
                    $pending[] = $s->id;
                    if ($run->status === 'failed') {
                        $analysisNeedsPeriod = $analysisNeedsPeriod || $canAnalyze;
                        $targets[$s->id]['needs_analysis'] = true;
                        $reason = OperationMessage::forCode($run->reason_code);
                    } else {
                        $processing[] = $run->id;
                        $reason = $run->status === 'running' ? 'Analisis sedang memvalidasi sumber.' : 'Analisis sedang mengantre.';
                    }
                    $errors[] = ['source_id' => $s->id, 'reason' => $reason];
                    continue;
                }
                try {
                    $sourceRuns = $plan ? array_values(array_column($plan, 'run')) : [$run];
                    foreach ($sourceRuns as $sourceRun) {
                        $analysis->verify($actor, $sourceRun);
                    }
                    array_push($runs, ...$sourceRuns);
                    array_push($runIds, ...array_column($sourceRuns, 'id'));
                    if (count($plan) > 1) {
                        $mergedWindows[] = array_map(fn ($segment) => $segment['windows'], $plan);
                    }
                } catch (DomainException $error) {
                    $pending[] = $s->id;
                    $analysisNeedsPeriod = $analysisNeedsPeriod || $canAnalyze;
                    $targets[$s->id]['needs_analysis'] = true;
                    $errors[] = ['source_id' => $s->id, 'reason' => OperationMessage::forCode($error->getMessage())];
                }
            }
            $sourceRuns = collect($runs)->unique('sap_data_source_id');
            $verifiedSourceCount = $sourceRuns->count();
            $unclassifiedInvoices=0;$unclassifiedPayments=0;foreach($sourceRuns as $r){$unknown=$r->payload['coverage']['unclassified_currency']??[];$unclassifiedInvoices+=(int)($unknown['invoices']??0);$unclassifiedPayments+=(int)($unknown['payments']??0);}if($unclassifiedInvoices||$unclassifiedPayments){$errors[]=['source_id'=>'terpilih','reason'=>$unclassifiedInvoices.' invoice / '.$unclassifiedPayments.' payment belum memiliki mata uang yang dapat dibuktikan. Total final belum tersedia.'];}
            $basis=$f['balance_basis']??'cutoff';$currentBasis=$basis==='snapshot';$portfolioIndex=app(ArPortfolioView::class)->index($runs);
            $base=ApDocumentResult::whereIn('ap_analysis_run_id',$runIds);if($currentBasis){app(ArPortfolioView::class)->join($base,$portfolioIndex,'ap_document_results');}
            if ($requestedPeriod !== null) {
                $base->where(fn ($query) => $query->where('family', '!=', 'PurchaseInvoices')
                    ->orWhereBetween('posting_date', [$requestedPeriod->from, $requestedPeriod->to]));
            }
            $results->restrictMergedRows($base, 'ap', 'PurchaseInvoices', $mergedWindows);
            $filtered=clone $base;
            if(!empty($f['payment_from'])||!empty($f['payment_to'])){
                $from=new \DateTimeImmutable($f['payment_from']??$f['payment_to']);$to=new \DateTimeImmutable($f['payment_to']??$cutoff);if($from>$to||$from->diff($to)->days>366){throw new DomainException('AP_PAYMENT_DATE_RANGE');}$dates=[];for($date=$from;$date<=$to;$date=$date->modify('+1 day')){$dates[]=app(ApAnalysis::class)->searchHash('payment_date:'.$date->format('Y-m-d'));}
                $filtered->where(function($q)use($dates){foreach($dates as $hash){$q->orWhereJsonContains('search_tokens',$hash);}});
            }
            foreach(['card_hash','sap_status',...($currentBasis?[]:['aging_bucket'])] as $key){if(!empty($f[$key])){$filtered->where($key,$f[$key]);}}
            if($currentBasis&&!empty($f['aging_bucket'])){$filtered->where(fn($q)=>$q->where('family','VendorPayments')->orWhereRaw('JSON_CONTAINS(portfolio_buckets, JSON_QUOTE(?))',[$f['aging_bucket']]));}
            foreach(['date_from'=>['posting_date','>='],'date_to'=>['posting_date','<='],'amount_min'=>['document_total','>='],'amount_max'=>['document_total','<=']] as $key=>[$column,$op]){if(isset($f[$key])&&$f[$key]!==''){$value=str_starts_with($key,'amount_')?D::of($f[$key],'plain',false):$f[$key];if($currentBasis&&$column==='document_total'){$filtered->whereRaw("IF(family = 'PurchaseInvoices', ".InvoiceDisplayAmount::SNAPSHOT_EXPRESSION.", document_total) $op ?",[$value]);}else{$filtered->where($column,$op,$value);}}}
            $caseMap=[];$sourceByRun=collect($runs)->pluck('sap_data_source_id','id')->all();
            $workflowCases=ReconciliationCase::select('reconciliation_cases.*')->selectSub(\App\Models\AuditEvent::select('sequence')->whereColumn('entity_id','reconciliation_cases.id')->where('action','recon.created')->orderByDesc('sequence')->limit(1),'creation_sequence')->where('module','ap')->whereIn('sap_data_source_id',$sources->pluck('id'))->whereIn('sap_snapshot_id',collect($runs)->pluck('sap_snapshot_id'))->where('cutoff',$cutoff)->where('currency_code',$currency)->orderBy('creation_sequence')->limit(1001)->get();
            if($workflowCases->count()>1000){throw new DomainException('AP_WORKFLOW_SCOPE_LIMIT');}
            foreach($workflowCases as $c){app(ReconciliationWorkflow::class)->integrity($c);$p=$c->payload;$members=($p['kind']??null)==='ap_allocation'?array_column($p['proposal']['lines'],'invoice_key'):array_column($p['rows']??[],'invoice_key');foreach($members as $key){$caseMap[$c->sap_data_source_id.':PurchaseInvoices:'.$key]=['status'=>$c->status,'case_id'=>$c->id];}}
            $workflowByDocument=[];$workflowIds=[];
            $workflowFor=fn($r)=>$caseMap[$sourceByRun[$r->ap_analysis_run_id].':'.$r->family.':'.$r->source_key]??['status'=>'NO_REVIEW','case_id'=>null];
            if(!empty($f['workflow_status'])){
                foreach((clone $base)->select(['id','ap_analysis_run_id','family','source_key'])->toBase()->lazyById(1000) as $r){if($f['workflow_status']===$workflowFor($r)['status']){$workflowIds[]=$r->id;}}
                $filtered->whereIn('id',$workflowIds);
            }
            app(InvoiceWorkspaceSearch::class)->apply($filtered, app(ApAnalysis::class), $search);
            // Every index was authenticated above in this transaction. Summary scans need
            // only scalar columns; avoid hydrating models and their unused JSON indexes.
            $invoices = (clone $filtered)->where('family', 'PurchaseInvoices');
            $payments = (clone $filtered)->where('family', 'VendorPayments');
            if (!empty($f['evidence_type']) && $tab !== 'Outgoing Payments') {
                app(InvoiceEvidenceFilter::class)->apply($invoices, $runIds, $f['evidence_type']);
            }
            $allInvoices=(clone $invoices)->select(['id','ap_analysis_run_id','card_hash','matching_status','sap_status','open_amount','applied_amount','due_date','aging_bucket',...($currentBasis?['portfolio_open','portfolio_due']:[])])->toBase()->lazyById(1000);$allPayments=(clone $payments)->select(['id','document_total','unapplied_amount','applied_amount','matching_status'])->toBase()->lazyById(1000);$invoiceCount=0;$paymentCount=0;$automaticAmount='0.0000';
            $portfolioStats=['basis'=>$basis,'as_of'=>array_values(array_unique(array_column($portfolioIndex,'as_of'))),'states'=>[],'paid'=>'0.0000','unknown_due'=>0,'quality'=>[],'weekly_due'=>array_fill(0,4,'0.0000'),'due_today'=>'0.0000','not_due'=>'0.0000','not_due_count'=>0,'bucket_suppliers'=>array_fill_keys(ArPortfolio::BUCKETS,[]),'collection'=>[]];
            $counts=array_fill_keys(['MATCHED','PARTIAL_MATCH','NEEDS_REVIEW','UNMATCHED','DISCREPANCY','WAITING_SOURCE','EXCLUDED'],0);$strictUnknown=0;$unknownOpen=0;$knownOpen='0.0000';$overdue='0.0000';$overdueCount=0;$dueSoonCount=0;$dueSoon='0.0000';$dueSoonEnd=(new \DateTimeImmutable($cutoff))->modify('+7 days')->format('Y-m-d');$aging=array_fill_keys(['not_due','0_30','31_60','61_90','90_plus','unknown'],'0.0000');$agingCounts=array_fill_keys(array_keys($aging),0);$suppliers=[];$reviewExposure='0.0000';$unmatchedExposure='0.0000';
            $sapStatusCounts = array_fill_keys(['OPEN', 'CLOSED', 'CANCELED', 'UNKNOWN'], 0);
            $invoiceStatusCounts = $counts + array_fill_keys(array_keys(InvoiceMatchingStatus::LABELS), 0);
            foreach($allInvoices as $row){
                $sapStatusCounts[$row->sap_status]++;
                $invoiceStatus = InvoiceMatchingStatus::forInvoice($row->sap_status, $row->matching_status);
                $invoiceStatusCounts[$invoiceStatus]++;
                $invoiceCount++;if($row->matching_status==='EXCLUDED'){$counts['EXCLUDED']++;$strictUnknown++;if($currentBasis){$portfolioStats['states']['CANCELED']=($portfolioStats['states']['CANCELED']??0)+1;}else{$unknownOpen++;}continue;}if($row->open_amount===null)$strictUnknown++;$counts[$row->matching_status]++;if($row->matching_status==='MATCHED'){$automaticAmount=D::add($automaticAmount,$row->applied_amount);}if($currentBasis){$native=$portfolioIndex[$row->id]??null;if(!$native){throw new DomainException('AP_PORTFOLIO_INTEGRITY');}$portfolioStats['states'][$native['state']]=($portfolioStats['states'][$native['state']]??0)+1;foreach($native['reasons'] as $reason){$portfolioStats['quality'][$reason]=($portfolioStats['quality'][$reason]??0)+1;}if($native['state']!=='CANCELED'&&$native['paid']!==null){$portfolioStats['paid']=D::add($portfolioStats['paid'],$native['paid']);}$row->open_amount=$row->portfolio_open;$row->due_date=$row->portfolio_due;}if($row->open_amount===null){$unknownOpen++;continue;}$knownOpen=D::add($knownOpen,$row->open_amount);if(D::cmp($row->open_amount,'0')<=0){continue;}if($currentBasis){foreach($native['aging'] as $bucket=>$amount){$aging[$bucket]=D::add($aging[$bucket],$amount);if(D::cmp($amount,'0')>0){$agingCounts[$bucket]++;$portfolioStats['bucket_suppliers'][$bucket][$row->card_hash]=true;}}$overdue=D::add($overdue,$native['overdue']);if(D::cmp($native['overdue'],'0')>0){$overdueCount++;$portfolioStats['collection'][]=['id'=>$row->id,'days'=>$native['days_overdue'],'amount'=>$native['overdue'],'card_hash'=>$row->card_hash,'run_id'=>$row->ap_analysis_run_id];}$dueSoon=D::add($dueSoon,$native['due_soon']);if(D::cmp($native['due_soon'],'0')>0)$dueSoonCount++;$portfolioStats['due_today']=D::add($portfolioStats['due_today'],$native['due_today']);$portfolioStats['not_due']=D::add($portfolioStats['not_due'],$native['not_due']);if(D::cmp($native['not_due'],'0')>0)$portfolioStats['not_due_count']++;if(D::cmp($native['aging']['unknown'],'0')>0)$portfolioStats['unknown_due']++;foreach($native['weekly_due'] as $week=>$amount){$portfolioStats['weekly_due'][$week]=D::add($portfolioStats['weekly_due'][$week],$amount);}}else{if(!$row->due_date)$portfolioStats['unknown_due']++;$aging[$row->aging_bucket]=D::add($aging[$row->aging_bucket],$row->open_amount);$agingCounts[$row->aging_bucket]++;if($row->due_date&&$row->due_date<$cutoff){$overdue=D::add($overdue,$row->open_amount);$overdueCount++;}elseif($row->due_date&&$row->due_date>$cutoff&&$row->due_date<=$dueSoonEnd){$dueSoonCount++;$dueSoon=D::add($dueSoon,$row->open_amount);}}if($row->matching_status==='NEEDS_REVIEW'){$reviewExposure=D::add($reviewExposure,$row->open_amount);}if(in_array($row->matching_status,['UNMATCHED','DISCREPANCY'],true)){$unmatchedExposure=D::add($unmatchedExposure,$row->open_amount);}$key=$row->ap_analysis_run_id.':'.$row->card_hash;$suppliers[$key]??=['card_hash'=>$row->card_hash,'run_id'=>$row->ap_analysis_run_id,'amount'=>'0.0000','result_id'=>$row->id];$suppliers[$key]['amount']=D::add($suppliers[$key]['amount'],$row->open_amount);}
            $supplierOptions=[];$supplierNames=[];foreach($runs as $r){foreach($r->payload['suppliers']??[] as $hash=>$entry){$supplierNames[$r->id.':'.$hash]=$entry['name'];if(count($supplierOptions)<100){$supplierOptions[]=['hash'=>$hash,'name'=>$entry['name'].' - '.$r->company_db];}}}
            $paymentCounts = array_fill_keys(array_keys($counts), 0);
            $paymentCategories = ['UNAPPLIED' => 0, 'PARTIALLY_APPLIED' => 0, 'APPLIED' => 0, 'PENDING_VERIFICATION' => 0];
            $unapplied = '0.0000';
            $unknownPayment = 0;
            $pendingDocumentCount = 0;
            $pendingDocumentTotal = '0.0000';
            foreach ($allPayments as $payment) {
                $paymentCount++;
                $paymentCounts[$payment->matching_status]++;
                if ($payment->matching_status === 'EXCLUDED') {
                    continue;
                }

                if ($payment->unapplied_amount === null) {
                    $unknownPayment++;
                    $paymentCategories['PENDING_VERIFICATION']++;
                    if ($payment->document_total !== null) {
                        $pendingDocumentCount++;
                        $pendingDocumentTotal = D::add($pendingDocumentTotal, $payment->document_total);
                    }

                    continue;
                }

                $unapplied = D::add($unapplied, $payment->unapplied_amount);
                $state = D::cmp($payment->unapplied_amount, '0') === 0
                    ? 'APPLIED'
                    : (D::cmp($payment->applied_amount, '0') > 0 ? 'PARTIALLY_APPLIED' : 'UNAPPLIED');
                $paymentCategories[$state]++;
            }
            $summary=['documents'=>$invoiceCount,'active_documents'=>$invoiceCount-$counts['EXCLUDED'],'payments'=>$paymentCount,'counts'=>$counts,'sap_status_counts'=>$sapStatusCounts,'invoice_status_counts'=>$invoiceStatusCounts,'known_open'=>$knownOpen,'open'=>($currentBasis&&count($portfolioStats['as_of'])>1)||$unclassifiedInvoices||$unknownOpen||$pending||$verifiedSourceCount!==$sources->count()||!$runIds?null:$knownOpen,'unknown_open'=>$unknownOpen,'strict_unknown_open'=>$strictUnknown,'known_unapplied'=>$unapplied,'unapplied'=>$unclassifiedPayments||$unknownPayment||$pending||$verifiedSourceCount!==$sources->count()||!$runIds?null:$unapplied,'unknown_payments'=>$unknownPayment,'payment_categories'=>$paymentCategories,'payment_counts'=>$paymentCounts,'overdue'=>($currentBasis&&count($portfolioStats['as_of'])>1)||$unclassifiedInvoices||$unknownOpen||$portfolioStats['unknown_due']||!$runIds||$verifiedSourceCount!==$sources->count()?null:$overdue,'known_overdue'=>$overdue,'overdue_count'=>$overdueCount,'due_soon_count'=>$dueSoonCount,'known_due_soon'=>$dueSoon,'aging'=>$aging,'aging_counts'=>$agingCounts,'review_exposure'=>$reviewExposure,'unmatched_exposure'=>$unmatchedExposure,'automatic_matches'=>$counts['MATCHED'],'automatic_amount'=>$automaticAmount,'coverage_complete'=>!$unclassifiedInvoices&&!$unclassifiedPayments&&!$pending&&$verifiedSourceCount===$sources->count()&&$sources->count()>0];
            $summary['pending_payment_document_count'] = $pendingDocumentCount;
            $summary['pending_payment_document_total'] = $pendingDocumentCount ? $pendingDocumentTotal : null;
            $isPaymentTab = $tab === 'Outgoing Payments';
            $list = clone ($isPaymentTab ? $payments : $invoices);
            $filterDue = $currentBasis && ! $isPaymentTab && ! empty($f['due_state']);
            if ($filterDue) {
                $column = ['OVERDUE'=>'portfolio_overdue','DUE_SOON'=>'portfolio_soon','DUE_TODAY'=>'portfolio_today','NOT_YET_DUE'=>'portfolio_future'][$f['due_state']] ?? null;
                $column ? $list->where($column, '>', '0') : $list->where('portfolio_state', $f['due_state']);
            }
            if (! empty($f['document_key'])) {
                $list->where('source_key', $f['document_key']);
            }
            $isOutstanding = $tab === 'Outstanding AP';
            if ($isOutstanding) {
                $openColumn = $currentBasis ? 'portfolio_open' : 'open_amount';
                $list->where(fn ($query) => $query->where($openColumn, '>', '0')->orWhereNull($openColumn));
            }
            if(!empty($f['payment_state'])){match($f['payment_state']){'UNAPPLIED'=>$list->where('unapplied_amount','>','0')->where('applied_amount','0'),'PARTIALLY_APPLIED'=>$list->where('unapplied_amount','>','0')->where('applied_amount','>','0'),'APPLIED'=>$list->where('unapplied_amount','0'),'PENDING_VERIFICATION'=>$list->whereNull('unapplied_amount')->where('matching_status','!=','EXCLUDED')};}
            $showBalanceCategories = in_array($tab, ['Dashboard AP', 'Daftar Invoice', 'Matching Workspace'], true);
            $balanceCategory = $showBalanceCategories ? ($f['balance_finding'] ?? null) : null;
            $summary['list_status_counts'] = $isPaymentTab ? $paymentCounts : $invoiceStatusCounts;
            if ($filterDue || $isOutstanding || !empty($f['document_key']) || !empty($f['payment_state']) || $balanceCategory !== null) {
                $statusRows = clone $list;
                if ($balanceCategory !== null) {
                    InvoiceBalanceFinding::filter($statusRows, $currentBasis, $balanceCategory);
                }
                $summary['list_status_counts'] = InvoiceMatchingStatus::counts($statusRows, $isPaymentTab);
            }

            $matchingFilter = $f['matching_status'] ?? null;
            $closedFilter = $matchingFilter === ClosedInvoiceStatus::KEY;
            $incompleteInvoiceFilter = !$isPaymentTab && in_array($matchingFilter, ClosedInvoiceStatus::INCOMPLETE_STATUSES, true);
            if ($matchingFilter !== null && $matchingFilter !== '') {
                InvoiceMatchingStatus::filter($list, $matchingFilter, $isPaymentTab);
            }
            $summary['invoice_balance_counts'] = $showBalanceCategories ? InvoiceBalanceFinding::counts($list, $currentBasis) : [];
            if ($balanceCategory !== null) {
                InvoiceBalanceFinding::filter($list, $currentBasis, $balanceCategory);
            }
            $sort=['invoice'=>'document_order','date'=>'posting_date','due'=>'due_date','amount'=>'document_total','open'=>'open_amount','score'=>'score'][$f['sort']??'date']??'posting_date';$sort=$currentBasis&&$tab!=='Outgoing Payments'?(['due'=>'portfolio_due','open'=>'portfolio_open','amount'=>'portfolio_total'][$f['sort']??'date']??$sort):$sort;
            $filteredSelection = (isset($f['document_key']) || $balanceCategory !== null || $closedFilter || (! $isPaymentTab && (isset(InvoiceMatchingStatus::LABELS[$matchingFilter])
                || $matchingFilter === 'WAITING_SOURCE'))) ? clone $list : null;
            $orderBy = $sort === 'portfolio_total' ? DB::raw(InvoiceDisplayAmount::SNAPSHOT_EXPRESSION) : $sort;
            $rows=$list->orderBy($orderBy,$f['direction']??'desc')->orderBy('ap_analysis_run_id')->orderBy('source_key')->paginate((int)($f['per_page']??($tab==='Dashboard AP'?8:15)))->withQueryString();
            $selected = $rows->first();
            if (!empty($f['selected'])) {
                $requested = match (true) {
                    $filteredSelection !== null => $filteredSelection->find($f['selected']),
                    $requestedPeriod !== null => (clone $base)->find($f['selected']),
                    default => (clone $base)->findOrFail($f['selected']),
                };
                if ($requested && !($incompleteInvoiceFilter
                    && ApExceptions::isClosedUnmatched($requested->family, $requested->sap_status, $requested->matching_status))) {
                    $selected = $requested;
                }
            }
            $analysis = app(ApAnalysis::class);
            $rowData = [];
            foreach ($rows as $row) {
                $rowData[$row->id] = app(DocumentCandidateVisibility::class)->document($analysis, $row);
                $workflowByDocument[$row->id] = $workflowFor($row);
            }
            $selectedData = $selected ? ($rowData[$selected->id] ?? app(DocumentCandidateVisibility::class)->document($analysis, $selected)) : null;
            if ($selected) {
                $workflowByDocument[$selected->id] ??= $workflowFor($selected);
            }
            usort($portfolioStats['collection'],fn($a,$b)=>($b['days']<=>$a['days'])?:D::cmp($b['amount'],$a['amount']));$portfolioStats['collection']=array_slice($portfolioStats['collection'],0,10);$portfolioStats['bucket_suppliers']=array_map('count',$portfolioStats['bucket_suppliers']);
            usort($suppliers,fn($a,$b)=>D::cmp($b['amount'],$a['amount']));$topSuppliers=[];foreach(array_slice($suppliers,0,5) as $c){$topSuppliers[]=$c+['name'=>$supplierNames[$c['run_id'].':'.$c['card_hash']]??'Supplier'];}
            $tasks=ApExceptionTask::whereIn('sap_data_source_id',$sources->pluck('id'))->whereIn('company_id',$ids)->where('environment',$environment)->when($tab!=='Exception & Review',fn($q)=>$q->where('state','!=','RESOLVED'))->orderByDesc('updated_at')->paginate(10,['*'],'tasks_page')->withQueryString();foreach($tasks as $task){app(ApExceptions::class)->verify($task);}
            $cases=ReconciliationCase::where('module','ap')->whereIn('company_id',$ids)->whereIn('sap_data_source_id',$sources->pluck('id'))->where('environment',$environment)->orderByDesc('created_at')->paginate(10,['*'],'cases_page')->withQueryString();foreach($cases as $case){app(ReconciliationWorkflow::class)->integrity($case);}
            $activities=\App\Models\AuditEvent::where('module','ap')->whereIn('company_id',$sources->pluck('company_id'))->where(function($q)use($sources){$q->where(fn($q)=>$q->where('entity_type','ap_analysis_run')->whereIn('entity_id',ApAnalysisRun::select('id')->whereIn('sap_data_source_id',$sources->pluck('id'))))->orWhere(fn($q)=>$q->where('entity_type','ap_exception_task')->whereIn('entity_id',ApExceptionTask::select('id')->whereIn('sap_data_source_id',$sources->pluck('id'))))->orWhere(fn($q)=>$q->where('entity_type','ap_allocation_claim')->whereIn('entity_id',\App\Models\ApAllocationClaim::select('id')->whereIn('sap_data_source_id',$sources->pluck('id'))));})->orderByDesc('sequence')->limit(5)->get();foreach($activities as $event){if(!app(AuditTrailService::class)->authenticate($event->id)){throw new DomainException('AP_ACTIVITY_INTEGRITY');}}
            $capabilities=[];foreach(['reconcile','submit','review','approve'] as $action){$capabilities[$action]=$selected&&$access->allows($actor,'ap.'.$action,collect($runs)->firstWhere('id',$selected->ap_analysis_run_id)?->company_id);}
            app(AuditTrailService::class)->append('ap','ap.workspace_viewed','ap_workspace',actorId:$actor->id,after:['counts'=>['visible'=>$rows->count(),'sources'=>$verifiedSourceCount],'environment'=>$environment]);
            return compact('sources','snapshots','cutoff','currency','runs','pending','processing','targets','analysisNeedsPeriod','mergedWindows','verifiedSourceCount','summary','rows','selected','selectedData','rowData','topSuppliers','supplierOptions','tasks','cases','activities','capabilities','workflowByDocument','environment','f','tab','basis','currentBasis','portfolioStats')+['issues'=>$errors];
        },3);
    }
}
