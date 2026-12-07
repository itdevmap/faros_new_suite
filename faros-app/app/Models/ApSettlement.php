<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApSettlement extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['card_code', 'card_hash'];

    protected function casts(): array
    {
        return ['card_code' => 'encrypted', 'document_total' => 'decimal:4', 'known_applied' => 'decimal:4', 'residual_upper_bound' => 'decimal:4', 'open_amount' => 'decimal:4', 'reason_codes' => 'array'];
    }
}
