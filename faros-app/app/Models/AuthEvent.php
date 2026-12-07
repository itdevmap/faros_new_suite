<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class AuthEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'request_id', 'action', 'identity_hash', 'occurred_at'];

    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Authentication events are append-only.'));
        static::deleting(fn () => throw new LogicException('Authentication events are append-only.'));
    }
}
