<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HoldingPaymentLink extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4'];
    }
}
