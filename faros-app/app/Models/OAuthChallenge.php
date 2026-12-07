<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OAuthChallenge extends Model
{
    protected $table = 'oauth_challenges';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['verifier', 'state_hash', 'session_hash'];

    protected function casts(): array
    {
        return ['verifier' => 'encrypted', 'expires_at' => 'datetime', 'used_at' => 'datetime'];
    }
}
