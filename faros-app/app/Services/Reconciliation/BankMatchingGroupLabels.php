<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;
use App\Models\BankAllocation;
use App\Models\BankAllocationReservation;
use App\Models\BankTransaction;
use Illuminate\Database\Eloquent\Builder;

class BankMatchingGroupLabels
{
    public function read(BankAccount $account, array $transactionIds): array
    {
        $engine = app(BankReconciliation::class);
        $active = $this->reservations($account)->whereIn('bank_transaction_id', $transactionIds)->get();
        $final = $engine->bankAllocationEvidenceBatch($transactionIds)['rows'];
        $keys = $active->pluck('gl_key')->merge($final->map(fn ($row) => $row->journal_key.':'.$row->line_id))->unique()->values();
        if ($keys->isEmpty()) {
            return [];
        }

        // Include allocations outside the current page when they share a visible GL leg.
        $journalKeys = $keys->map(fn ($key) => explode(':', $key, 2)[0])->unique()->values();
        $active = $this->reservations($account)->where(function ($query) use ($journalKeys) {
            foreach ($journalKeys as $journal) {
                $query->orWhere('gl_key', 'like', $journal.':%');
            }
        })->get();
        $events = app(MatchingEvidence::class)->latestRecords('matching.reservation_changed', $active->modelKeys());
        $legs = [];
        foreach ($active as $row) {
            app(BankReservations::class)->verify($row, $events->get($row->id));
            $legs[$row->bank_transaction_id][$row->gl_key] = true;
        }

        $peerIds = BankAllocation::where('sap_data_source_id', $account->sap_data_source_id)
            ->where('currency_code', $account->currency_code)
            ->whereIn('bank_transaction_id', BankTransaction::select('id')->where('bank_account_id', $account->id))
            ->whereIn('journal_key', $journalKeys)->distinct()->pluck('bank_transaction_id');
        $final = $peerIds->isEmpty() ? collect() : $engine->bankAllocationEvidenceBatch($peerIds)['rows'];
        foreach ($final as $row) {
            $key = $row->journal_key.':'.$row->line_id;
            if ($journalKeys->contains((string) $row->journal_key)) {
                $legs[$row->bank_transaction_id][$key] = true;
            }
        }

        $labels = [];
        $journalsByBank = array_map(fn ($targets) => array_fill_keys(array_map(fn ($key) => explode(':', $key, 2)[0], array_keys($targets)), true), $legs);
        foreach ($transactionIds as $id) {
            $own = $legs[$id] ?? [];
            $ownJournals = $journalsByBank[$id] ?? [];
            $banks = count(array_filter($journalsByBank, fn ($targets) => array_intersect_key($targets, $ownJournals) !== []));
            $journals = count($own);
            if ($banks > 1 || $journals > 1) {
                $members = [];
                foreach ($own as $key => $_) {
                    $journal = explode(':', $key, 2)[0];
                    $members[$key] = array_keys(array_filter($journalsByBank, fn ($targets) => isset($targets[$journal])));
                }
                $labels[$id] = ['label' => 'Group Match', 'detail' => $banks.' mutasi → '.$journals.' GL', 'members' => $members];
            }
        }

        return $labels;
    }

    private function reservations(BankAccount $account): Builder
    {
        return BankAllocationReservation::where('bank_account_id', $account->id)
            ->where('company_id', $account->company_id)->where('sap_data_source_id', $account->sap_data_source_id)
            ->where('environment', $account->environment)->where('currency_code', $account->currency_code)
            ->where('state', 'ACTIVE');
    }
}
