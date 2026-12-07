<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SapSyncRun extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];
    protected function casts(): array
    {
        return ['object_types' => 'array', 'reconciliation_ids' => 'array', 'started_at' => 'datetime', 'completed_at' => 'datetime'];
    }
}
