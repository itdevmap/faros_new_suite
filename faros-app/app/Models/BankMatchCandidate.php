<?php

namespace App\Models;

use App\Casts\EvidencePayload;
use App\Services\EvidencePayloadStore;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class BankMatchCandidate extends Model
{
    use \App\Models\Concerns\HasLogicalEvidenceContext;

    public function newEloquentBuilder($query): \Illuminate\Database\Eloquent\Builder { return new \App\Models\Builders\DocumentResultBuilder($query); }
    public $incrementing = false;
    public $timestamps = false;
    protected $keyType = 'string';
    protected $guarded = [];
    protected $hidden = ['payload'];
    protected function casts(): array { return ['payload' => EvidencePayload::class, 'eligible' => 'boolean']; }

    public function newCollection(array $models = []): Collection
    {
        app(EvidencePayloadStore::class)->prime($models);

        return parent::newCollection($models);
    }
    protected static function booted(): void
    {
        static::updating(fn () => throw new \DomainException('BANK_MATCH_CANDIDATE_IMMUTABLE'));
        static::deleting(fn () => throw new \DomainException('BANK_MATCH_CANDIDATE_IMMUTABLE'));
    }
}
