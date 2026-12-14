<?php
namespace App\Services\Reconciliation;

/** Aggregate diagnostics signed into the run, without supplier data or invented verification. */
class ApReadiness
{
    public function summarize(array $invoices,array $payments,array $sourceCoverage):array
    {
        $r=['invoice_waiting'=>0,'invoice_conflicts'=>0,'payment_unknown'=>0,'reasons'=>[], 'old_open_scan'=>($sourceCoverage['mode']??null)==='ap_open_items'&&in_array('PurchaseInvoices',$sourceCoverage['open_collections_complete']??[],true), 'missing_dependencies'=>$sourceCoverage['missing_dependencies']??null,'historical_ir_complete'=>false,'official_report_comparison'=>'WAITING_FOR_SAP_REPORT','business_uat'=>'NOT_CERTIFIED'];
        foreach($invoices as $i){if($i['matching_status']==='WAITING_SOURCE')$r['invoice_waiting']++;if(in_array($i['matching_status'],['DISCREPANCY','NEEDS_REVIEW'],true))$r['invoice_conflicts']++;foreach(array_unique($i['reasons']) as $reason)$r['reasons'][$reason]=($r['reasons'][$reason]??0)+1;}
        foreach($payments as $p)if($p['matching_status']!=='EXCLUDED'&&$p['unapplied_amount']===null)$r['payment_unknown']++;
        arsort($r['reasons']);return $r;
    }
}
