<?php
namespace App\Services\Reconciliation;

use Illuminate\Support\Facades\DB;

class ArPortfolioView
{
    /** Called only after full run/index authentication, in the same read transaction. */
    public function index(array $runs):array
    {
        $index=[];
        foreach($runs as $run){$payload=$run->payload;foreach($payload['portfolio']??[] as $id=>$p){
            if(!isset($payload['manifest'][$id]))throw new \DomainException('AR_PORTFOLIO_INTEGRITY');
            $index[$id]=$p+['run_id'=>$run->id];
        }}
        return $index;
    }

    /** Signed values projected relationally in MySQL8; filters/sort/pagination remain on the server. */
    public function join($query,array $index,string $documentTable='ar_document_results'):void
    {
        if(!in_array($documentTable,['ar_document_results','ap_document_results'],true))throw new \DomainException('DOCUMENT_PORTFOLIO_TABLE');
        $rows=[];foreach($index as $id=>$p)$rows[]=['id'=>$id,'open'=>$p['open'],'paid'=>$p['paid']??null,'total'=>$p['total'],'due'=>$p['due_date'],'buckets'=>$p['buckets'],'state'=>$p['state'],'overdue'=>$p['overdue'],'soon'=>$p['due_soon'],'today'=>$p['due_today'],'future'=>$p['not_due']];
        $table=DB::query()->fromRaw("JSON_TABLE(?, '$[*]' COLUMNS (portfolio_id CHAR(36) PATH '$.id', portfolio_open DECIMAL(24,4) PATH '$.open' NULL ON EMPTY, portfolio_paid DECIMAL(24,4) PATH '$.paid' NULL ON EMPTY, portfolio_total DECIMAL(24,4) PATH '$.total' NULL ON EMPTY, portfolio_due DATE PATH '$.due' NULL ON EMPTY, portfolio_buckets JSON PATH '$.buckets', portfolio_state VARCHAR(32) PATH '$.state', portfolio_overdue DECIMAL(24,4) PATH '$.overdue', portfolio_soon DECIMAL(24,4) PATH '$.soon', portfolio_today DECIMAL(24,4) PATH '$.today', portfolio_future DECIMAL(24,4) PATH '$.future')) AS signed_portfolio",[json_encode($rows,JSON_THROW_ON_ERROR)])->select('*');
        // LIMIT prevents derived-table merging: decode the signed JSON once, rather
        // than re-evaluating JSON_TABLE for every outer document. Never truncates input.
        $table->limit(count($rows)+1);
        $query->leftJoinSub($table,'portfolio_values',fn($join)=>$join->on($documentTable.'.id','=','portfolio_values.portfolio_id'));
    }
}
