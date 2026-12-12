<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MailFetchRun extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'completed_at' => 'datetime', 'checkpoint_sync' => 'boolean'];
    }
}
