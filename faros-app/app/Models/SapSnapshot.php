<?php

namespace App\Models;

use App\Services\Sap\SapPublicationPurpose;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SapSnapshot extends Model
{
    public const CLOSING_PURPOSE_SCOPE = 'closing_publication_isolation';

    protected static function booted(): void
    {
        static::addGlobalScope(self::CLOSING_PURPOSE_SCOPE, fn (Builder $q) => $q->whereNotIn($q->getModel()->qualifyColumn('sap_sync_run_id'), SapPublicationPurpose::closingRunIds()));
    }

    /** Purpose opt-in only. Callers still authorize and verify the complete source. */
    public function scopeWithClosingPublications(Builder $q): Builder
    {
        return $q->withoutGlobalScope(self::CLOSING_PURPOSE_SCOPE);
    }

    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['coverage' => 'array'];
    }
}
