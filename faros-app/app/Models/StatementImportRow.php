<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StatementImportRow extends Model
{
    public $incrementing = false;
    public $timestamps = false;
    protected $keyType = 'string';
    protected $guarded = [];
    protected $hidden = ['payload'];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'source_row' => 'integer', 'line_start' => 'integer', 'line_end' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \DomainException('INVENTORY_IMMUTABLE'));
        static::deleting(fn () => throw new \DomainException('INVENTORY_IMMUTABLE'));
    }
}
