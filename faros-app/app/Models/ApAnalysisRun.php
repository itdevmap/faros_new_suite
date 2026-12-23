<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ApAnalysisRun extends Model {
    public $incrementing=false;protected $keyType='string';protected $guarded=[];protected $hidden=['payload','request_key'];
    protected function casts():array{return ['payload'=>\App\Casts\CompressedEvidence::class,'source_version'=>'integer'];}
}
