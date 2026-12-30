<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PaymentApiReceipt extends Model
{
    protected $primaryKey = 'proposal_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected $hidden = ['content_hash'];

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(ZPaymentProposal::class, 'proposal_id');
    }
}
