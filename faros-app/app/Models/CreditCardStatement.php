<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditCardStatement extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $hidden = ['source_evidence', 'origin_key', 'intake_audit_id'];

    protected function casts(): array
    {
        return ['source_evidence' => 'encrypted:array', 'issues' => 'array'];
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(CreditCardAccount::class, 'credit_card_account_id');
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(Bank::class);
    }
}
