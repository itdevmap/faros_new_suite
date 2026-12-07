<?php
namespace App\Services\Parsing;

class CsvRecordKind {
    public function isContext(array $cells,?int $dateColumn=null):bool
    {
        // A reference beginning with # or a footer word can still be a real transaction.
        if($dateColumn!==null&&$dateColumn!==0&&trim((string)($cells[$dateColumn]??''))!==''){return false;}
        $first=trim((string)($cells[0]??''));
        return (bool)preg_match('/^(?:#\s*(?:FAROS\b|Account\s*:|Currency\s*:|Period (?:Start|End)\s*:|Opening Balance\s*:|Closing Balance\s*:|No Transactions\s*:|Periode\s*:)|Saldo (?:Awal|Akhir)\s*:|Opening Balance\s*:|Closing Balance\s*:|(?:Total |Mutasi )(?:Debet|Debit|Kredit|Credit|Mutasi)\s*:)/i',$first);
    }
}
