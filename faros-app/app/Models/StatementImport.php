<?php

namespace App\Models;

use App\Support\MalwareScanPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class StatementImport extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['original_filename', 'private_path', 'source_message_hash', 'source_attachment_hash'];

    public function hasAcceptedSecurity(): bool
    {
        return MalwareScanPolicy::accepts($this->scan_status);
    }

    public function latestParseRun(): HasOne
    {
        return $this->hasOne(StatementParseRun::class)->ofMany(['created_at' => 'max', 'id' => 'max']);
    }

    protected function casts(): array
    {
        return ['original_filename' => 'encrypted', 'scanned_at' => 'datetime', 'scan_started_at' => 'datetime', 'scan_finished_at' => 'datetime'];
    }
}
