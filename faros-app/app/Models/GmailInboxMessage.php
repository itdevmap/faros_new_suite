<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GmailInboxMessage extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['sender', 'subject', 'message_id', 'thread_id'];

    protected function casts(): array
    {
        return ['sender' => 'encrypted', 'subject' => 'encrypted', 'received_at' => 'datetime'];
    }

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(MailboxConnection::class, 'mailbox_connection_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(GmailInboxAttachment::class);
    }
}
