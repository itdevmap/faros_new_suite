<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class FarosUatBatch extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['actors' => 'array', 'period_start' => 'date', 'cutoff' => 'date'];
    }
}
