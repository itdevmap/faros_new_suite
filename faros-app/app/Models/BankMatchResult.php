<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BankMatchResult extends Model
{
    public $incrementing = false;
    public $timestamps = false;
    protected $keyType = 'string';
    protected $guarded = [];
    protected $hidden = ['payload'];
    protected function casts(): array { return ['payload' => \App\Casts\CompressedEvidence::class]; }
    protected static function booted(): void
    {
        static::updating(fn () => throw new \DomainException('BANK_MATCH_RESULT_IMMUTABLE'));
        static::deleting(fn () => throw new \DomainException('BANK_MATCH_RESULT_IMMUTABLE'));
    }
}
