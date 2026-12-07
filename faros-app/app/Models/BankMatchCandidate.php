<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BankMatchCandidate extends Model
{
    public $incrementing = false;
    public $timestamps = false;
    protected $keyType = 'string';
    protected $guarded = [];
    protected $hidden = ['payload'];
    protected function casts(): array { return ['payload' => 'encrypted:array', 'eligible' => 'boolean']; }
    protected static function booted(): void
    {
        static::updating(fn () => throw new \DomainException('BANK_MATCH_CANDIDATE_IMMUTABLE'));
        static::deleting(fn () => throw new \DomainException('BANK_MATCH_CANDIDATE_IMMUTABLE'));
    }
}
