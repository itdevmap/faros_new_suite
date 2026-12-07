<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SapDataSource extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['credentials', 'base_url'];
    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'is_active' => 'boolean', 'last_test_at' => 'datetime'];
    }
}
