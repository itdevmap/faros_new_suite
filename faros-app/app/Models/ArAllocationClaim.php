<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ArAllocationClaim extends Model {
    public $incrementing=false;protected $keyType='string';protected $guarded=[];
    protected function casts():array{return ['amount'=>'decimal:4','version'=>'integer'];}
}
