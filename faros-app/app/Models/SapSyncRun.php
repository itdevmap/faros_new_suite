<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SapSyncRun extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];

    public function snapshot(): HasOne
    {
        return $this->hasOne(SapSnapshot::class);
    }

    protected function casts(): array
    {
        return ['object_types' => 'array', 'reconciliation_ids' => 'array', 'started_at' => 'datetime', 'completed_at' => 'datetime'];
    }
}
