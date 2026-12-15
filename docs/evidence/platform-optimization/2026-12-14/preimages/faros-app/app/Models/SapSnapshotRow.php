<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SapSnapshotRow extends Model
{
    public $timestamps = false;
    protected $guarded = [];
    protected $hidden = ['payload'];
    protected function casts(): array
    {
        return ['payload' => 'encrypted:array'];
    }
}
