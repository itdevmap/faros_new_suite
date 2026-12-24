<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Closing\ClosingAutomaticValidation;
use Illuminate\Console\Command;
use Throwable;

class ClosingAutomaticValidate extends Command
{
    protected $signature = 'faros:closing:validate {--actor=} {--sap-environment=Production} {--start=} {--end=}';

    protected $description = 'Validate local actual Closing publications against collected official Service Layer evidence.';

    public function handle(): int
    {
        try {
            $actor = User::findOrFail($this->option('actor'));
            $matrix = app(ClosingAutomaticValidation::class)->matrix($actor, $this->option('sap-environment'), (string) $this->option('start'), (string) $this->option('end'));
            $hash = hash('sha256', json_encode($matrix, JSON_THROW_ON_ERROR));
            $auditId = app(AuditTrailService::class)->append('closing', 'closing.automatic_validation_read', 'closing_validation', null, $actor->id,
                after: ['checksum' => $hash, 'environment' => $this->option('sap-environment'), 'counts' => ['companies' => count($matrix)], 'status' => 'ENGINEERING_VALIDATION_FINANCIAL_PENDING']);
            $this->line(json_encode(['at' => gmdate('c'), 'audit_id' => $auditId, 'matrix_sha256' => $hash, 'matrix' => $matrix], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Validation refused; valid dates, authorized actor and complete company scope required.');

            return self::FAILURE;
        }
    }
}
