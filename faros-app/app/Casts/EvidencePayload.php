<?php
namespace App\Casts;
use App\Services\EvidencePayloadStore;
use App\Services\EvidencePayloadCodec;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
class EvidencePayload implements CastsAttributes
{
    public function get($model,string $key,$value,array $attributes):mixed
    {
        if($value===null)return null;
        return str_starts_with($value,EvidencePayloadStore::PREFIX)?app(EvidencePayloadStore::class)->get($model,$value):json_decode(app(EvidencePayloadCodec::class)->decode($value),true,flags:JSON_THROW_ON_ERROR);
    }
    public function set($model,string $key,$value,array $attributes):mixed
    {
        if($value===null)return null;
        if (config('performance.shared_payloads') && ($store = app(EvidencePayloadStore::class))->schemaReady()) {
            return $store->put($model, $value);
        }

        return app(EvidencePayloadCodec::class)->encode(json_encode($value,JSON_THROW_ON_ERROR));
    }
}
