<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditCardAccount extends Model
{
    protected $fillable = [
        'bank_id', 'company_id', 'sap_data_source_id', 'environment', 'name',
        'last_four', 'currency_code', 'gl_account', 'is_active', 'version',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(Bank::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
