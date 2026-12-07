<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BankMatchCurrent extends Model
{
    protected $table = 'bank_match_current';
    protected $primaryKey = 'bank_transaction_id';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];
}
