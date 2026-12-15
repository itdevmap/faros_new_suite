<?php

namespace App\Services\Parsing;

use App\Support\Decimal;
use DomainException;

/** Exact named signed-amount export; raw records are retained for the immutable inventory. */
class CimbExcelLayout
{
    private const HEADER = ['Date','Time','Transaction Description','Exchange Rate','Transaction Amount','Balance'];

    public function adapt(array $source): ?array
    {
        $headers = array_keys(array_filter($source['grid'], fn($r) => array_map('trim',$r['cells']) === self::HEADER));
        if (!$headers) return null;
        if (count($headers)!==1) throw new DomainException('PARSER_AMBIGUOUS_COLUMNS');
        $header=$headers[0]; $raw=$source['grid']; $metadata=[]; $footer=[]; $rows=[]; $times=[];
        foreach(array_slice($raw,0,$header) as $record){
            $c=array_map('trim',$record['cells']);
            if(in_array($c[0]??'', ['Account Number','Currency','Transaction History'],true)){
                if(count($c)!==2 || isset($metadata[$c[0]]) || $c[1]==='') throw new DomainException('PARSER_AMBIGUOUS_COLUMNS');
                $metadata[$c[0]]=$c[1];
            }
        }
        if(!preg_match('/^[A-Z0-9-]+$/D',strtoupper($metadata['Account Number']??''))
            || !preg_match('/^[A-Z]{3}$/D',$metadata['Currency']??'')) throw new DomainException('PARSER_MAPPING_REQUIRED');
        foreach(array_slice($raw,$header+1,null,true) as $index=>$record){
            $c=array_map('trim',$record['cells']);
            if(!array_filter($c,fn($v)=>$v!==''))continue;
            if(count($c)!==6)throw new DomainException('PARSER_CSV_ROW_SHAPE');
            if(in_array($c[4],['Beginning Balance','Total Credit','Total Debit','Ending Balance'],true)){
                if(array_filter(array_slice($c,0,4),fn($v)=>$v!=='') || isset($footer[$c[4]])) throw new DomainException('PARSER_AMBIGUOUS_COLUMNS');
                $footer[$c[4]]=$this->money($c[5],in_array($c[4],['Beginning Balance','Ending Balance'],true));
                $raw[$index]['verified_context']='EXCEL_REPORT_CONTEXT';
                continue;
            }
            // Totals must follow every transaction. Do not discard unrecognized footer/transaction rows.
            if($footer || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$/D',$c[1])
                || !in_array($c[3],['','-','1','1.00'],true) || !preg_match('/^[+-]/D',$c[4])) throw new DomainException('PARSER_MAPPING_REQUIRED');
            $date=app(StatementParser::class)->date($c[0],'Y-m-d');
            $amount=$this->money(substr($c[4],1),false);
            if(Decimal::cmp($amount,'0')<=0)throw new DomainException('PARSER_DIRECTION_AMBIGUOUS');
            $debit=$c[4][0]==='-'?$amount:'0.0000'; $credit=$c[4][0]==='+'?$amount:'0.0000';
            $rows[]=['source_row'=>$record['source_row'],'page'=>$record['page'],'cells'=>[$date,$c[2],$debit,$credit,$this->money($c[5],true)]];
            $times[]=$date.' '.$c[1];
        }
        if(!$rows || count($footer)!==4)throw new DomainException('PARSER_MAPPING_REQUIRED');
        $asc=$times;$desc=$times;sort($asc);rsort($desc);
        if($times!==$asc && $times!==$desc)throw new DomainException('PARSER_ORDER_AMBIGUOUS');
        if(count(array_unique($times))!==count($times))throw new DomainException('PARSER_ORDER_AMBIGUOUS');
        if($times!==$asc)$rows=array_reverse($rows);
        $balance=$footer['Beginning Balance'];$debit=$credit='0.0000';
        foreach($rows as $row){
            $c=$row['cells'];$balance=Decimal::add(Decimal::sub($balance,$c[2]),$c[3]);
            if(Decimal::cmp($balance,$c[4])!==0)throw new DomainException('PARSER_BALANCE_MISMATCH');
            $debit=Decimal::add($debit,$c[2]);$credit=Decimal::add($credit,$c[3]);
        }
        if(Decimal::cmp($debit,$footer['Total Debit'])!==0 || Decimal::cmp($credit,$footer['Total Credit'])!==0
            || Decimal::cmp($balance,$footer['Ending Balance'])!==0)throw new DomainException('PARSER_BALANCE_MISMATCH');
        $lines=['Account: '.strtoupper($metadata['Account Number']),'Currency: '.$metadata['Currency'],
            'Opening Balance: '.$footer['Beginning Balance'],'Closing Balance: '.$footer['Ending Balance']];
        if(preg_match('/SYNTHETIC|BUKAN DOKUMEN BANK ASLI|TEST ONLY/i',$source['text']))$lines[]='FAROS SYNTHETIC TEST ONLY';
        // A month name alone does not prove an export end date. Keep missing period until attributed confirmation.
        $grid=[];
        foreach($lines as $n=>$line)$grid[]=['source_row'=>$raw[0]['source_row'],'page'=>1,'cells'=>[$line]];
        $grid[]=['source_row'=>$raw[$header]['source_row'],'page'=>1,'cells'=>['date','description','debit','credit','balance']];
        $source['grid']=array_merge($grid,$rows);
        $month=null;
        $printedMonth=$metadata['Transaction History']??'';
        if(preg_match('/^(January|February|March|April|May|June|July|August|September|October|November|December) [0-9]{4}$/D',$printedMonth)){
            $month=\DateTimeImmutable::createFromFormat('!F Y',$printedMonth)->format('Y-m');
            if(array_filter($rows,fn($r)=>substr($r['cells'][0],0,7)!==$month))throw new DomainException('PARSER_PERIOD_SOURCE_CONFLICT');
        }
        return ['source'=>$source,'source_records'=>$raw,'source_headers'=>self::HEADER,'coverage_month'=>$month];
    }

    private function money(string $value,bool $negative): string
    {
        if(!preg_match('/^-?(?:[0-9]+|[0-9]{1,3}(?:,[0-9]{3})+)(?:\.[0-9]{1,4})?$/D',$value))throw new DomainException('PARSER_NUMBER_AMBIGUOUS');
        return Decimal::of($value,'international',$negative);
    }
}
