<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Permission extends Model
{
    public $timestamps = false;

    protected $fillable = ['code', 'label', 'is_global'];

    protected function casts(): array
    {
        return ['is_global' => 'boolean'];
    }
}
