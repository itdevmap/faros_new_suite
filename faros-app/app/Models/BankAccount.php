<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;

class BankAccount extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['account_number', 'account_hash'];

    public function bank(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Bank::class);
    }

    /** Display suffix only; never alter the stored identity or serialize the full number. */
    public function getLastSixAttribute(): string
    {
        $number = $this->readAccountNumber();

        return $number === null ? '••••••' : substr($number, -6);
    }

    public function readAccountNumber(): ?string
    {
        try {
            $number = $this->account_number;
        } catch (DecryptException) {
            return null;
        }

        return is_string($number) && $number !== '' ? $number : null;
    }

    protected function casts(): array
    {
        return ['account_number' => 'encrypted', 'is_active' => 'boolean'];
    }
}
