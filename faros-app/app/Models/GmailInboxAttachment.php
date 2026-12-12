<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GmailInboxAttachment extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['attachment_id', 'checksum'];

    public function bankImport(): BelongsTo
    {
        return $this->belongsTo(StatementImport::class, 'statement_import_id');
    }

    public function cardDocument(): BelongsTo
    {
        return $this->belongsTo(CreditCardStatement::class, 'credit_card_statement_id');
    }
}
