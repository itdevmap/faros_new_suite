<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BankTransaction extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    public $timestamps = false;

    protected $hidden = ['reference', 'description', 'reference_hash', 'native_id_hash'];

    protected function casts(): array
    {
        return ['reference' => 'encrypted', 'description' => 'encrypted', 'debit_amount' => 'decimal:4', 'credit_amount' => 'decimal:4', 'running_balance' => 'decimal:4'];
    }
}
