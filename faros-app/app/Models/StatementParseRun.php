<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StatementParseRun extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['result'];

    protected function casts(): array
    {
        return ['id' => 'string', 'mapping' => 'array', 'result' => 'encrypted:array', 'started_at' => 'datetime', 'completed_at' => 'datetime'];
    }
}
