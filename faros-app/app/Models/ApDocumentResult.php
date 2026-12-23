<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ApDocumentResult extends Model {
    use \App\Models\Concerns\HasLogicalEvidenceContext;

    public function newEloquentBuilder($query): \Illuminate\Database\Eloquent\Builder { return new \App\Models\Builders\DocumentResultBuilder($query); }
    public $timestamps=false;public $incrementing=false;protected $keyType='string';protected $guarded=[];protected $hidden=['payload','card_hash'];
    protected function casts():array{return ['payload'=>\App\Casts\EvidencePayload::class,'search_tokens'=>'array','document_order'=>'integer','document_total'=>'decimal:4','open_amount'=>'decimal:4','applied_amount'=>'decimal:4','unapplied_amount'=>'decimal:4','score'=>'integer'];}
    public function newCollection(array $models=[]): \Illuminate\Database\Eloquent\Collection
    {
        app(\App\Services\EvidencePayloadStore::class)->prime($models);
        return parent::newCollection($models);
    }
}
