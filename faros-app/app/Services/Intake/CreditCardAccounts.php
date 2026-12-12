<?php

namespace App\Services\Intake;

use App\Models\CreditCardAccount;
use App\Models\User;
use App\Services\AuditTrailService;
use Illuminate\Support\Facades\DB;

final class CreditCardAccounts
{
    /** Persists a validated card while the caller holds the relevant master and source locks. */
    public function save(User $actor, CreditCardAccount $card, array $attributes, ?string $snapshotId = null, ?int $sourceVersion = null): CreditCardAccount
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Card registration requires a transaction.');
        }
        $card->fill($attributes + ['version' => ($card->version ?? 0) + 1]);
        if ($snapshotId !== null && ! $card->exists) {
            $card->discovered_from_sap = true;
        }
        $changed = array_keys($card->getDirty());
        $card->save();
        app(AuditTrailService::class)->append(
            'master_data', 'credit_card.saved', 'credit_card_account', $card->id, $actor->id, $card->company_id,
            after: ['changed_fields' => $changed] + ($snapshotId ? [
                'entity_ids' => [$snapshotId], 'source_id' => $card->sap_data_source_id, 'version' => $sourceVersion,
            ] : []),
        );

        return $card;
    }
}
