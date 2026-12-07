<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SapMetadataContract extends Model
{
    public $incrementing = false;
    public $timestamps = false;
    protected $keyType = 'string';
    protected $guarded = [];
    protected $hidden = ['definitions'];

    protected function casts(): array
    {
        return ['definitions' => 'encrypted:array', 'verified_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \DomainException('SAP_METADATA_IMMUTABLE'));
        static::deleting(fn () => throw new \DomainException('SAP_METADATA_IMMUTABLE'));
    }
}
