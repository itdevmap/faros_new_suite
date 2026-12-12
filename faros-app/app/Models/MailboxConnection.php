<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MailboxConnection extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['tokens', 'allowed_senders', 'mailbox_address', 'subject_filter', 'history_id'];

    protected function casts(): array
    {
        return ['mailbox_address' => 'encrypted', 'tokens' => 'encrypted:array', 'allowed_senders' => 'encrypted:array', 'subject_filter' => 'encrypted', 'is_active' => 'boolean', 'schedule_enabled' => 'boolean', 'last_fetch_at' => 'datetime', 'last_attempt_at' => 'datetime'];
    }
}
