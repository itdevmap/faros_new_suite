<?php
namespace App\Services\Reconciliation;

/** Native, snapshot-local identities. Relationship discovery does not invent financial settlement. */
class ArSourceGraph
{
    public function build(array $objects, array $invoices, string $cutoff): array
    {
        $edges = array_fill_keys(array_keys($invoices), []);
        $add = function(string $target, string $family, array $source, string $basis, ?string $date = null) use (&$edges, $invoices, $cutoff): void {
            if (!isset($invoices[$target])) return;
            $i = $invoices[$target]; $key = (string)($source['DocEntry'] ?? $source['JdtNum'] ?? $source['ReconNum'] ?? '');
            $date ??= substr($source['DocDate'] ?? $source['ReferenceDate'] ?? $source['ReconDate'] ?? '', 0, 10);
            $checks = ['customer'=>($source['CardCode'] ?? null)===$i['card_code'], 'currency'=>($source['DocCurrency'] ?? null)===$i['currency'], 'cutoff'=>$date!==''&&$date<=$cutoff, 'active'=>($source['Cancelled'] ?? null)==='tNO'];
            $kind = ['IncomingPayments'=>'payment','CreditNotes'=>'credit','DownPayments'=>'down_payment','InternalReconciliations'=>'manual_ir'][$family] ?? null;
            if($family==='IncomingPayments' && str_contains($basis,'AR Down Payment'))$kind=null;
            $apps = array_values(array_filter($i['applications'], fn($a)=>$kind && $a['kind']===$kind && ($family==='InternalReconciliations' ? str_starts_with($a['key'], 'ir:'.$key.':') : $a['source_key']===$key)));
            $edges[$target][$family.':'.$key.':'.$basis] = ['family'=>$family, 'source_key'=>$key, 'doc_num'=>(string)($source['DocNum'] ?? $key), 'date'=>$date, 'basis'=>$basis, 'checks'=>$checks, 'settlement_verified'=>(bool)$apps, 'applied_amount'=>$apps?\App\Support\Decimal::sum(array_column($apps,'amount')):null];
        };
        foreach($objects['IncomingPayments'] ?? [] as $p) foreach($p['PaymentInvoices'] ?? [] as $line) {
            if(!in_array((string)($line['InvoiceType']??''),['13','it_Invoice'],true))continue;
            $date=null;try{$date=app(ArApplicationDates::class)->date($line,$p);}catch(\DomainException){}
            $add((string)($line['DocEntry']??''),'IncomingPayments',$p,'PaymentInvoices.DocEntry / ObjectType 13',$date);
        }
        foreach($objects['CreditNotes'] ?? [] as $c) foreach($c['DocumentLines'] ?? [] as $line) {
            if((string)($line['BaseType']??'')==='13')$add((string)($line['BaseEntry']??''),'CreditNotes',$c,'DocumentLines.BaseEntry / BaseType 13');
        }
        $down=[];$downInvoices=[];foreach($objects['DownPayments']??[] as $d)$down[(string)$d['DocEntry']]=$d;
        $raw=[];foreach($objects['Invoices']??[] as $i){$raw[(string)$i['DocEntry']]=$i;foreach($i['DownPaymentsToDraw']??[] as $draw){$key=(string)($draw['DocEntry']??'');$downInvoices[$key][]=(string)$i['DocEntry'];if(isset($down[$key]))$add((string)$i['DocEntry'],'DownPayments',$down[$key],'DownPaymentsToDraw.DocEntry / ObjectType 203');elseif(isset($edges[(string)$i['DocEntry']]))$edges[(string)$i['DocEntry']]['DownPayments:'.$key]=['family'=>'DownPayments','source_key'=>$key,'doc_num'=>$key,'date'=>null,'basis'=>'DownPaymentsToDraw; dokumen sumber belum tercakup','checks'=>[],'settlement_verified'=>false,'applied_amount'=>null];}}
        foreach($objects['IncomingPayments']??[] as $p)foreach($p['PaymentInvoices']??[] as $line){if(in_array((string)($line['InvoiceType']??''),['203','it_DownPayment'],true))foreach($downInvoices[(string)($line['DocEntry']??'')]??[] as $id)$add($id,'IncomingPayments',$p,'PaymentInvoices -> AR Down Payment -> invoice; bukan aplikasi kas langsung');}
        $journalTargets=[];$customerTargets=[];foreach($raw as $id=>$i){if(isset($i['TransNum']))$journalTargets[(string)$i['TransNum']][]=(string)$id;$customerTargets[$i['CardCode']??''][]=(string)$id;}
        $manualByCustomer=[];$scan=[];
        foreach($objects['JournalEntries']??[] as $j){
            foreach($journalTargets[(string)$j['JdtNum']]??[] as $id)$add($id,'JournalEntries',$j,'Invoice.TransNum = JournalEntries.JdtNum');
            if(($j['OriginalJournal']??null)==='ttJournalEntry'){
                $cards=array_unique(array_column($j['JournalEntryLines']??[],'ShortName'));
                foreach($cards as $card)if(isset($customerTargets[$card]))$manualByCustomer[$card][(string)$j['JdtNum']]=$j;
            }
        }
        foreach($customerTargets as $card=>$targets){$manual=$manualByCustomer[$card]??[];foreach($targets as $id){if(!isset($edges[$id]))continue;$scan[$id]=['manual_je_found'=>count($manual),'manual_je_displayed'=>min(10,count($manual)),'manual_je_preview_truncated'=>count($manual)>10];foreach(array_slice($manual,0,10,true) as $j)$add($id,'JournalEntries',$j,'JE customer sama; aplikasi invoice memerlukan bukti Internal Reconciliation');}}
        foreach($objects['InternalReconciliations']??[] as $ir)foreach($ir['InternalReconciliationRows']??[] as $line){if((string)($line['SrcObjTyp']??'')==='13')$add((string)($line['SrcObjAbs']??''),'InternalReconciliations',$ir,'InternalReconciliationRows.SrcObjAbs / SrcObjTyp 13');}
        return ['links'=>array_map('array_values',$edges),'scan'=>$scan];
    }
}
