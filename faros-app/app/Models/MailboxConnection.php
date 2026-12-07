<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MailboxConnection extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['tokens', 'allowed_senders', 'mailbox_address'];

    protected function casts(): array
    {
        return ['mailbox_address' => 'encrypted', 'tokens' => 'encrypted:array', 'allowed_senders' => 'encrypted:array', 'is_active' => 'boolean', 'schedule_enabled' => 'boolean', 'last_fetch_at' => 'datetime'];
    }
}
