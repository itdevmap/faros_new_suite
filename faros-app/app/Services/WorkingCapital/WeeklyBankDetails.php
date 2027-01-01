<?php
namespace App\Services\WorkingCapital;

use App\Models\{BankAccount,User};
use App\Services\AccessControl;
use App\Services\Reconciliation\{BankGlOpeningEvidence,BankWorkspaceProjection,SnapshotEvidence};
use App\Support\Decimal as D;
use DomainException;

/** Same published GL proof as Bank-to-GL; never starts a SAP sync/opening collection. */
class WeeklyBankDetails
{
    public function read(User $actor,BankAccount $account,string $cutoff,?string $bank):array
    {
        $value=['gl_balance'=>null,'difference'=>null,'gl_status'=>'Bukti GL belum tersedia','sap_snapshot_id'=>null];
        foreach(['bank.match.view','bank.statement.view'] as $right)if(!app(AccessControl::class)->allows($actor,$right,$account->company_id))return $value+['restricted'=>true];
        try{
            $snapshot=app(CashEvidence::class)->latestSource($account->sap_data_source_id,$cutoff,$cutoff);if(!$snapshot)return $value;
            $context=app(SnapshotEvidence::class)->publishedContext($snapshot->id,['JournalEntries','ChartOfAccounts'],$cutoff);
            $display=app(BankWorkspaceProjection::class)->read($actor,$account->id,$snapshot->id,$cutoff,dailyOnly:true,deferBuild:true);
            $gl=app(BankGlOpeningEvidence::class)->closing($context,$account,$display['lines'],$cutoff);
            return ['gl_balance'=>$gl,'difference'=>$gl!==null&&$bank!==null?D::sub($bank,$gl):null,'gl_status'=>$gl===null?'Saldo awal / cakupan GL belum terbukti':(!empty($display['refreshing'])?'Bukti terakhir terverifikasi; pemeriksaan ulang berjalan':'Saldo awal dan jurnal GL terverifikasi'),'sap_snapshot_id'=>$snapshot->id];
        }catch(DomainException){return $value;}
    }
}
