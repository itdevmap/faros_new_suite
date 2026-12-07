<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StatementApproval extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    public $timestamps = false;

    protected $hidden = [];

    protected function casts(): array
    {
        return [];
    }
}
