<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StatementCorrection extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    public $timestamps = false;

    protected $hidden = ['before_data', 'after_data'];

    protected function casts(): array
    {
        return ['before_data' => 'encrypted:array', 'after_data' => 'encrypted:array'];
    }
}
