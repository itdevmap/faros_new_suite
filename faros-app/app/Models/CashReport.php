<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CashReport extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['payload', 'request_key'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'company_ids' => 'array'];
    }
}
