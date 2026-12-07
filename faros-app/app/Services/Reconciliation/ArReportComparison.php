<?php
namespace App\Services\Reconciliation;

use App\Support\Decimal as D;
use DomainException;

/** Exact invoice-row comparison, never a declaration of company GL balance or business UAT. */
class ArReportComparison
{
    public function compare(array $namespace,array $portfolio,array $report):array
    {
        foreach(['company_id','sap_data_source_id','environment','company_db','currency'] as $key)if(!array_key_exists($key,$report)||$report[$key]!==$namespace[$key])throw new DomainException('AR_REPORT_SOURCE_MISMATCH');
        if(($report['basis']??null)!=='SAP_OPEN_INVOICE_ROWS'||($report['as_of']??null)!==$namespace['as_of'])throw new DomainException('AR_REPORT_ASOF_OR_BASIS');
        if(!isset($report['rows'])||!is_array($report['rows'])||!array_is_list($report['rows'])||count($report['rows'])>10000)throw new DomainException('AR_REPORT_SHAPE');
        $rows=[];
        foreach($report['rows'] as $row){$key=(string)($row['DocEntry']??'');if(!preg_match('/^[1-9][0-9]{0,9}$/D',$key)||isset($rows[$key])||(string)($row['ObjectType']??'')!=='13')throw new DomainException('AR_REPORT_IDENTITY');
            $amount=D::of($row['open']??null,'plain',false);if(D::cmp($amount,'0')<=0)throw new DomainException('AR_REPORT_OPEN_AMOUNT');$rows[$key]=$amount;
        }
        $expected=[];$unknown=0;$expectedTotal='0.0000';$reportTotal=D::sum(array_values($rows));$differences=[];
        foreach($portfolio as $key=>$p){if(($p['as_of']??null)!==$namespace['as_of'])throw new DomainException('AR_REPORT_ASOF_OR_BASIS');if(($p['state']??null)==='CANCELED')continue;if(($p['open']??null)===null){$unknown++;continue;}if(D::cmp($p['open'],'0')>0){$expected[(string)$key]=$p['open'];$expectedTotal=D::add($expectedTotal,$p['open']);}}
        foreach($expected as $key=>$amount)if(!isset($rows[$key])||D::cmp($amount,$rows[$key])!==0)$differences[]=['invoice_key'=>(string)$key,'kind'=>isset($rows[$key])?'AMOUNT_DIFFERENCE':'MISSING_REPORT_ROW'];
        foreach($rows as $key=>$amount)if(!isset($expected[$key]))$differences[]=['invoice_key'=>(string)$key,'kind'=>isset($portfolio[$key])?'SOURCE_NOT_OPEN_OR_UNKNOWN':'MISSING_SOURCE_INVOICE'];
        return ['status'=>$unknown?'SOURCE_INCOMPLETE':($differences?'DIFFERENCE':'SCOPED_MATCH'),'basis'=>'SAP_OPEN_INVOICE_ROWS','as_of'=>$namespace['as_of'],'currency'=>$namespace['currency'],'source_open_count'=>count($expected),'report_open_count'=>count($rows),'source_unknown'=>$unknown,'source_total'=>$unknown?null:$expectedTotal,'report_total'=>$reportTotal,'difference'=>$unknown?null:D::sub($expectedTotal,$reportTotal),'differences'=>$differences,'company_ledger_certified'=>false,'business_uat_certified'=>false];
    }
}
