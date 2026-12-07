<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SapSnapshot extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['coverage' => 'array'];
    }
}
