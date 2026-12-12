<?php
namespace App\Services\Reconciliation;

use App\Models\SapSnapshot;
use DomainException;

/** Use only after SnapshotEvidence authenticates coverage. A dependency date is not collection coverage. */
class SapActivityWindow
{
    public function start(array $e):string
    {
        $snapshot = $e['snapshot'] ?? null;
        if (! $snapshot instanceof SapSnapshot || ! $this->validDate($snapshot->period_start) || ! $this->validDate($snapshot->period_end) || $snapshot->period_start > $snapshot->period_end) {
            throw new DomainException('RECON_ACTIVITY_COVERAGE');
        }
        if(!in_array($e['coverage']['mode']??null,['ar_open_items','ap_open_items'],true))return $snapshot->period_start;
        $window=$e['coverage']['requested_period']??null;
        if(!is_array($window)||count($window)!==2||($e['coverage']['period_journals_complete']??false)!==true)throw new DomainException('RECON_ACTIVITY_COVERAGE');
        if (! $this->validDate($window[0] ?? null) || ! $this->validDate($window[1] ?? null)) {
            throw new DomainException('RECON_ACTIVITY_COVERAGE');
        }
        if($window[0]<$snapshot->period_start||$window[0]>$window[1]||$window[1]!==$snapshot->period_end)throw new DomainException('RECON_ACTIVITY_COVERAGE');
        return $window[0];
    }

    private function validDate(mixed $value): bool
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
            return false;
        }
        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, $year);
    }
}
