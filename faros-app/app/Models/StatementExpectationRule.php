<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StatementExpectationRule extends Model
{
    public $incrementing = false;
    public $timestamps = false;
    protected $keyType = 'string';
    protected $guarded = [];
    protected function casts(): array { return ['definition' => 'array']; }
    protected static function booted(): void
    {
        static::updating(fn () => throw new \DomainException('STATEMENT_EXPECTATION_IMMUTABLE'));
        static::deleting(fn () => throw new \DomainException('STATEMENT_EXPECTATION_IMMUTABLE'));
    }
}
