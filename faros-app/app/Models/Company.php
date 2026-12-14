<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    protected $attributes = ['is_active' => true];

    protected $fillable = ['company_code', 'company_name', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_holding' => 'boolean', 'holding_version' => 'integer'];
    }
}
