<?php

namespace App\Casts;

use App\Services\EvidencePayloadCodec;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;

/** Compact run manifests without changing their logical hash or historical identities. */
class CompressedEvidence implements CastsAttributes
{
    public function get($model, string $key, $value, array $attributes): mixed
    {
        return $value === null ? null : json_decode(app(EvidencePayloadCodec::class)->decode($value), true, flags: JSON_THROW_ON_ERROR);
    }

    public function set($model, string $key, $value, array $attributes): mixed
    {
        return $value === null ? null : app(EvidencePayloadCodec::class)->encode(json_encode($value, JSON_THROW_ON_ERROR));
    }
}
