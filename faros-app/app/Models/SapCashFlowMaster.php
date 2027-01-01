<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SapCashFlowMaster extends Model
{
    protected $primaryKey = 'sap_data_source_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['payload'];

    protected function casts(): array
    {
        return ['source_version' => 'integer', 'payload' => 'encrypted:array'];
    }
}
