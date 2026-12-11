<?php
namespace App\Services\Parsing;

class CsvRecordKind {
    /** Recognized spreadsheet export metadata; original cells remain in the inventory. */
    public function equalsMetadata(array $cells):?array
    {
        $cells=array_map(fn($v)=>trim((string)$v),$cells);
        while($cells && end($cells)===''){array_pop($cells);}
        if(count($cells)!==3 || $cells[1]!=='='){return null;}
        $label=match(strtolower($cells[0])){
            'account','account no','account no.','no. rekening','no rekening'=>'Account',
            'currency','mata uang'=>'Currency',
            'starting balance','opening balance','saldo awal'=>'Opening Balance',
            'ending balance','closing balance','saldo akhir'=>'Closing Balance',
            'credit','kredit'=>'Total Credit', 'debit','debet'=>'Total Debit', default=>null
        };
        if(!$label){return null;}
        $value=$cells[2];
        if($label==='Account'){
            $value=preg_replace("/^'(?=[A-Za-z0-9])/",'', $value);
            if(!preg_match('/^[A-Za-z0-9][A-Za-z0-9 -]*$/D',$value)){return null;}
        }elseif($label==='Currency'){
            if(!preg_match('/^(?:[A-Z]{3}|Rp)$/iD',$value)){return null;}
        }elseif(!preg_match('/^-?\d[\d.,]*$/D',$value)){return null;}
        return ['label'=>$label,'value'=>$value];
    }

    public function isContext(array $cells,?int $dateColumn=null):bool
    {
        // A reference beginning with # or a footer word can still be a real transaction.
        if($dateColumn!==null&&$dateColumn!==0&&trim((string)($cells[$dateColumn]??''))!==''){return false;}
        if($this->equalsMetadata($cells)!==null){return true;}
        $first=trim((string)($cells[0]??''));
        return (bool)preg_match('/^(?:#\s*(?:FAROS\b|Account\s*:|Currency\s*:|Period (?:Start|End)\s*:|Opening Balance\s*:|Closing Balance\s*:|No Transactions\s*:|Periode\s*:)|Saldo (?:Awal|Akhir)\s*:|Opening Balance\s*:|Closing Balance\s*:|(?:Total |Mutasi )(?:Debet|Debit|Kredit|Credit|Mutasi)\s*:)/i',$first);
    }
}
