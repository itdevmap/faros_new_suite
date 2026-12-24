<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClosingAutomaticSource extends Model
{
    protected $table = 'closing_automatic_sources';

    protected $primaryKey = 'sap_data_source_id';

    public $incrementing = false;

    protected $guarded = [];

    protected $hidden = ['state'];

    protected function casts(): array
    {
        return ['state' => 'encrypted:array', 'enabled' => 'boolean', 'next_attempt_at' => 'immutable_datetime'];
    }
}
