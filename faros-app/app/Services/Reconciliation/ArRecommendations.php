<?php
namespace App\Services\Reconciliation;
use App\Support\Decimal as D;

/** Explainable ranking, never approval authority or a probability. */
class ArRecommendations {
    public function ambiguous(array $candidates):bool{return count(array_filter($candidates,fn($c)=>$c['mode']==='UNAPPLIED_PROPOSAL'&&($c['proposal_allowed']??false)))>1;}
    public function candidates(array $invoice,array $payments,string $cutoff):array {
        if(($invoice['cancelled']??false)||($invoice['matching_status']??null)==='EXCLUDED'){return [];}
        $pool=array_values(array_filter($payments,fn($p)=>$p['card_code']===$invoice['card_code']&&$p['currency']===$invoice['currency']));
        $amountsBySource = [];
        foreach ($invoice['applications'] as $application) {
            if ($application['kind'] === 'payment') {
                $id = $application['source_key'];
                $amountsBySource[is_string($id)][$id][] = $application['amount'];
            }
        }
        usort($pool, fn ($a, $b) => (isset($amountsBySource[is_string($b['source_key'])][$b['source_key']])
            <=> isset($amountsBySource[is_string($a['source_key'])][$a['source_key']])) ?: strcmp($a['source_key'], $b['source_key']));
        $truncated = count($pool) > 200;
        $pool = array_slice($pool, 0, 200);
        $out = $parts = [];
        $invoiceReferences = [];
        foreach ($invoice['references'] as $value) {
            if (($value = trim(mb_strtoupper($value))) !== '') {
                $invoiceReferences[$value] = true;
            }
        }
        $dueDate = $pool && $invoice['due_date'] ? new \DateTimeImmutable($invoice['due_date']) : null;
        foreach($pool as $p){$sourceKey=$p['source_key'];$source=D::sum($amountsBySource[is_string($sourceKey)][$sourceKey]??[]);$linked=D::cmp($source,'0')>0;$available=$linked?$source:$p['unapplied_amount'];$target=$linked?$invoice['document_total']:$invoice['open_amount'];
            $reference = false;
            foreach ($p['references'] as $value) {
                if (isset($invoiceReferences[trim(mb_strtoupper($value))])) {
                    $reference = true;
                    break;
                }
            }
            $exact=$available!==null&&$target!==null&&D::cmp($available,$target)===0;$partial=$available!==null&&$target!==null&&D::cmp($available,'0')>0&&D::cmp($available,$target)<=0;
            $days=$dueDate?abs((int)$dueDate->diff(new \DateTimeImmutable($p['posting_date']))->format('%r%a')):null;
            $components=['customer'=>25,'relationship'=>$linked?25:0,'reference'=>$reference?20:0,'amount'=>$exact?20:($partial?10:0),'date'=>$linked?10:($days!==null&&$days<=7?(int)floor(10*(8-$days)/8):0)];
            $gates=['document_consistent'=>($invoice['matching_status']??null)!=='DISCREPANCY','customer'=>true,'currency'=>true,'source_active'=>$p['sap_status']==='ACTIVE','capacity_known'=>$available!==null&&D::cmp($available,'0')>0,'invoice_balance_known'=>$linked||$invoice['open_amount']!==null,'source_relationship'=>$linked,'search_complete'=>!$truncated];
            $out[]=['type'=>'Incoming Payment','source_keys'=>[$p['source_key']],'doc_num'=>$p['doc_num'],'date'=>$p['posting_date'],'amount'=>$p['document_total'],'available'=>$available,'suggested'=>$partial||$exact?$available:null,'mode'=>$linked?'SOURCE_ATTRIBUTION':'UNAPPLIED_PROPOSAL','score'=>array_sum($components),'components'=>$components,'gates'=>$gates,'eligible'=>!in_array(false,$gates,true),'reason'=>$linked?'Aplikasi aktual SAP; tidak menciptakan pelunasan baru.':'Usulan investigasi; relasi SAP belum terbukti.','truncated'=>$truncated];
            $last=array_key_last($out);$proposalGates=array_diff_key($gates,['source_relationship'=>true]);$out[$last]['proposal_allowed']=!$linked&&!in_array(false,$proposalGates,true)&&$target!==null&&D::cmp($target,'0')>0;
            if($out[$last]['proposal_allowed']){$out[$last]['suggested']=D::cmp($available,$target)>0?$target:$available;$out[$last]['allocations']=[$p['source_key']=>$out[$last]['suggested']];}
            if($linked||($p['unapplied_amount']!==null&&D::cmp($p['unapplied_amount'],'0')>0)){$parts[]=$out[array_key_last($out)];}
        }
        $linkedParts=array_values(array_filter($parts,fn($p)=>$p['mode']==='SOURCE_ATTRIBUTION'));
        if(count($linkedParts)>1&&count($linkedParts)<=10){$sum=D::sum(array_column($linkedParts,'available'));if($invoice['document_total']!==null&&D::cmp($sum,$invoice['document_total'])===0){$out[]=['type'=>'Group Incoming Payments','source_keys'=>array_merge(...array_column($linkedParts,'source_keys')),'doc_num'=>implode(' + ',array_column($linkedParts,'doc_num')),'date'=>null,'amount'=>$sum,'available'=>$sum,'suggested'=>$sum,'mode'=>'SOURCE_ATTRIBUTION','score'=>80,'components'=>['customer'=>25,'relationship'=>25,'reference'=>0,'amount'=>20,'date'=>10],'gates'=>['customer'=>true,'currency'=>true,'source_relationship'=>true,'capacity_known'=>true,'search_complete'=>!$truncated],'eligible'=>!$truncated&&count(array_filter($linkedParts,fn($p)=>!$p['eligible']))===0,'reason'=>'Grup aplikasi aktual SAP; setiap pembayaran dihitung sekali.','truncated'=>$truncated];}}
        // Bounded investigative group of all available same-customer payments, not a subset-search claim.
        $unappliedParts=array_values(array_filter($parts,fn($p)=>$p['mode']==='UNAPPLIED_PROPOSAL'&&($p['proposal_allowed']??false)));
        if(count($unappliedParts)>1&&count($unappliedParts)<=10&&$invoice['open_amount']!==null){$sum=D::sum(array_column($unappliedParts,'available'));if(D::cmp($sum,$invoice['open_amount'])===0){$date=min(array_column(array_column($unappliedParts,'components'),'date'));$components=['customer'=>25,'relationship'=>0,'reference'=>0,'amount'=>20,'date'=>$date];$allocations=[];foreach($unappliedParts as $part){$allocations[$part['source_keys'][0]]=$part['available'];}$out[]=['type'=>'Group Unapplied Payments','source_keys'=>array_keys($allocations),'doc_num'=>implode(' + ',array_column($unappliedParts,'doc_num')),'date'=>null,'amount'=>$sum,'available'=>$sum,'suggested'=>$sum,'allocations'=>$allocations,'mode'=>'UNAPPLIED_PROPOSAL','score'=>array_sum($components),'components'=>$components,'gates'=>['customer'=>true,'currency'=>true,'source_active'=>true,'source_relationship'=>false,'capacity_known'=>true,'invoice_balance_known'=>true,'search_complete'=>!$truncated],'eligible'=>false,'proposal_allowed'=>!$truncated,'reason'=>'Usulan seluruh dana belum dialokasikan pada customer ini (maksimal 10 payment); bukan pencarian semua kombinasi dan bukan pelunasan SAP. Wajib review.','truncated'=>$truncated];}}
        foreach($invoice['applications'] as $application){if($application['kind']!=='credit'){continue;}$exact=$invoice['document_total']!==null&&D::cmp($application['amount'],$invoice['document_total'])===0;$components=['customer'=>25,'relationship'=>25,'reference'=>0,'amount'=>$exact?20:10,'date'=>10];$out[]=['type'=>'Credit Memo','source_keys'=>[],'doc_num'=>(string)$application['source_key'],'date'=>$application['date'],'amount'=>$application['amount'],'available'=>null,'suggested'=>null,'mode'=>'SOURCE_ATTRIBUTION','score'=>array_sum($components),'components'=>$components,'gates'=>['customer'=>true,'currency'=>true,'source_relationship'=>true,'capacity_known'=>false,'search_complete'=>!$truncated],'eligible'=>false,'reason'=>'Aplikasi credit memo sudah dihitung pada sumber SAP. Bukan dana incoming payment atau alokasi kas baru.','truncated'=>$truncated];}
        usort($out,fn($a,$b)=>($b['eligible']<=>$a['eligible'])?:($b['score']<=>$a['score'])?:strcmp($a['doc_num'],$b['doc_num']));return array_slice($out,0,20);
    }
}
