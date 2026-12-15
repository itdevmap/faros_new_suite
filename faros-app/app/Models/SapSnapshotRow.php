<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SapSnapshotRow extends Model
{
    public $timestamps = false;
    protected $guarded = [];
    protected $hidden = ['payload'];
    protected function casts(): array
    {
        return ['payload' => \App\Casts\EvidencePayload::class];
    }
    public function newCollection(array $models=[]): \Illuminate\Database\Eloquent\Collection
    {
        app(\App\Services\EvidencePayloadStore::class)->prime($models);
        return parent::newCollection($models);
    }
}
