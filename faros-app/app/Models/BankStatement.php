<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BankStatement extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['normalized_rows'];

    protected function casts(): array
    {
        return ['normalized_rows' => 'encrypted:array', 'source_checks' => 'array', 'opening_balance' => 'decimal:4', 'closing_balance' => 'decimal:4', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime', 'approved_at' => 'datetime'];
    }
}
