<?php
namespace App\Services\Reconciliation;

use DomainException;

/** Use only after SnapshotEvidence authenticates coverage. A dependency date is not collection coverage. */
class SapActivityWindow
{
    public function start(array $e):string
    {
        if(!in_array($e['coverage']['mode']??null,['ar_open_items','ap_open_items'],true))return $e['snapshot']->period_start;
        $window=$e['coverage']['requested_period']??null;
        if(!is_array($window)||count($window)!==2||($e['coverage']['period_journals_complete']??false)!==true)throw new DomainException('RECON_ACTIVITY_COVERAGE');
        foreach($window as $value){$date=is_string($value)?\DateTimeImmutable::createFromFormat('!Y-m-d',$value):false;if(!$date||$date->format('Y-m-d')!==$value)throw new DomainException('RECON_ACTIVITY_COVERAGE');}
        if($window[0]<$e['snapshot']->period_start||$window[0]>$window[1]||$window[1]!==$e['snapshot']->period_end)throw new DomainException('RECON_ACTIVITY_COVERAGE');
        return $window[0];
    }
}
