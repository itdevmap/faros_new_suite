<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class FarosPaymentIntent extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $hidden = ['payload', 'payload_hash'];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'confirmed_at' => 'immutable_datetime'];
    }
}
