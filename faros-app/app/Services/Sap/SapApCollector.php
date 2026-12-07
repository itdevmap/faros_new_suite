<?php

namespace App\Services\Sap;

use App\Models\{SapDataSource,SapSyncRun};
use DomainException;

/** Open native AP/AR documents plus period activity and exact dependencies; never exhaustive GL/IR. */
class SapApCollector
{
    public const OBJECTS=['ChartOfAccounts','CreditNotes','DownPayments','IncomingPayments','Invoices','JournalEntries','PurchaseCreditNotes','PurchaseDownPayments','PurchaseInvoices','VendorPayments'];

    public function collect(SapClient $client,SapDataSource $source,SapSyncRun $run,SapSnapshotBuffer $output):array
    {
        if($run->coverage_mode!=='ap_open_items'||$run->period_start!=='1900-01-01'||$run->object_types!==self::OBJECTS||!$run->requested_start)throw new DomainException('SAP_AR_COVERAGE_INVALID');
        $buffers=[];$seen=[];$targets=['Invoices'=>[],'DownPayments'=>[],'PurchaseInvoices'=>[],'PurchaseDownPayments'=>[],'JournalEntries'=>[]];$counts=[];$old=[];$scanned=[];$requests=0;
        $append=function(string $object,array $row)use(&$buffers,&$seen,&$targets,&$old,&$scanned,$run):void{
            $map=config('sap.objects.'.$object);$key=(string)$row[$map['key']];$hash=hash('sha256',json_encode($row,JSON_THROW_ON_ERROR));
            if(isset($seen[$object][$key])){if(!hash_equals($seen[$object][$key],$hash))throw new DomainException('SAP_SOURCE_CHANGED_DURING_READ');return;}
            if(count($seen[$object]??[])>=config('sap.max_records'))throw new DomainException('SAP_RECORD_LIMIT');
            $seen[$object][$key]=$hash;$buffers[$object]->append($row);$scanned[$object]=count($seen[$object]);
            if($map['date']&&substr($row[$map['date']],0,10)<$run->requested_start)$old[$object]=($old[$object]??0)+1;
            if(in_array($object,['Invoices','CreditNotes','DownPayments','PurchaseInvoices','PurchaseCreditNotes','PurchaseDownPayments','IncomingPayments','VendorPayments'],true)&&isset($row['TransNum']))$targets['JournalEntries'][(string)$row['TransNum']]=true;
            if($object==='IncomingPayments')foreach($row['PaymentInvoices']??[] as $line){$type=(string)($line['InvoiceType']??'');$family=in_array($type,['13','it_Invoice'],true)?'Invoices':(in_array($type,['203','it_DownPayment'],true)?'DownPayments':null);if($family&&isset($line['DocEntry']))$targets[$family][(string)$line['DocEntry']]=true;}
            if($object==='VendorPayments')foreach($row['PaymentInvoices']??[] as $line){$type=(string)($line['InvoiceType']??'');$family=in_array($type,['18','it_PurchaseInvoice'],true)?'PurchaseInvoices':(in_array($type,['204','it_PurchaseDownPayment'],true)?'PurchaseDownPayments':null);if($family&&isset($line['DocEntry']))$targets[$family][(string)$line['DocEntry']]=true;}
            if($object==='PurchaseCreditNotes')foreach($row['DocumentLines']??[] as $line)if((string)($line['BaseType']??'')==='18'&&isset($line['BaseEntry']))$targets['PurchaseInvoices'][(string)$line['BaseEntry']]=true;
            if($object==='PurchaseInvoices')foreach($row['DownPaymentsToDraw']??[] as $line)if(isset($line['DocEntry']))$targets['PurchaseDownPayments'][(string)$line['DocEntry']]=true;
            if($object==='CreditNotes')foreach($row['DocumentLines']??[] as $line)if((string)($line['BaseType']??'')==='13'&&isset($line['BaseEntry']))$targets['Invoices'][(string)$line['BaseEntry']]=true;
            if($object==='Invoices')foreach($row['DownPaymentsToDraw']??[] as $line)if(isset($line['DocEntry']))$targets['DownPayments'][(string)$line['DocEntry']]=true;
        };
        $consume=function(string $object,\Generator $pages)use($append,$run,&$requests,&$scanned):void{
            foreach($pages as $page){if(++$requests>1500)throw new DomainException('SAP_PAGE_LIMIT');foreach($page as $row)$append($object,$row);SapSyncRun::whereKey($run->id)->where('status','running')->update(['fetched_count'=>array_sum($scanned)]);}
        };
        try{
            foreach(self::OBJECTS as $object){$buffers[$object]=new SapSnapshotBuffer;$buffers[$object]->beginObject($object);}
            foreach(self::OBJECTS as $object)$consume($object,$client->pages($source,$object,$run->requested_start,$run->period_end,fn()=>null));
            foreach(['Invoices','CreditNotes','DownPayments','PurchaseInvoices','PurchaseCreditNotes','PurchaseDownPayments'] as $object){$method=str_starts_with($object,'Purchase')?'apSelection':'arSelection';$consume($object,$client->$method($source,$object,$run->period_end,'open'));}
            foreach(['Invoices','DownPayments','PurchaseInvoices','PurchaseDownPayments','JournalEntries'] as $object){
                $ids=array_values(array_diff(array_keys($targets[$object]),array_keys($seen[$object]??[])));
                foreach(array_chunk($ids,20) as $chunk){$method=str_starts_with($object,'Purchase')?'apSelection':'arSelection';$consume($object,$client->$method($source,$object,$run->period_end,'identity',$chunk));}
            }
            $missing=[];foreach($targets as $object=>$ids)$missing[$object]=count(array_diff(array_keys($ids),array_keys($seen[$object]??[])));
            foreach(self::OBJECTS as $object){$output->beginObject($object);foreach($buffers[$object]->rows() as $item)$output->append($item['row']);$counts[$object]=count($seen[$object]??[]);}
            $run->update(['completed_objects'=>count(self::OBJECTS),'fetched_count'=>$output->count()]);
            return ['mode'=>'ap_open_items','requested_period'=>[$run->requested_start,$run->period_end],'source_lower_bound'=>'1900-01-01','first_journal_date'=>$client->firstJournalDate($source),'journal_collection_checked'=>false,'period_journals_complete'=>true,'open_collections_complete'=>['Invoices','CreditNotes','DownPayments','PurchaseInvoices','PurchaseCreditNotes','PurchaseDownPayments'],'older_document_counts'=>$old,'missing_dependencies'=>$missing,'object_counts'=>$counts,'internal_reconciliation_exhaustive'=>false,'company_ledger_complete'=>false,'basis'=>'Current native open documents and captured period activity; exact identities only. Not historical customer/supplier-ledger aging or exhaustive Internal Reconciliation.'];
        }finally{foreach($buffers as $buffer)$buffer->close();}
    }
}
