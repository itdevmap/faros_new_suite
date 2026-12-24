<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class ClosingAutomaticFacts extends Model
{
    protected $table = 'closing_automatic_facts';

    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['facts'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['facts' => 'encrypted:array', 'collected_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Closing source facts are immutable.'));
        static::deleting(fn () => throw new LogicException('Closing source facts are immutable.'));
    }
}
