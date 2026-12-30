<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ZPaymentProposal extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $hidden = ['payload', 'content_hash'];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array'];
    }
}
