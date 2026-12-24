<?php

namespace App\Services\Intake;

use App\Jobs\ScanStatement;
use App\Models\AuditEvent;
use App\Models\BankAccount;
use App\Models\MailboxConnection;
use App\Models\SapDataSource;
use App\Models\StatementImport;
use App\Models\StatementParseRun;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Parsing\StatementParsing;
use App\Services\Sap\SapBankGl;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Ramsey\Uuid\Uuid;

class StatementIntake
{
    public function account(User $actor, #[\SensitiveParameter] array $input): BankAccount
    {
        app(AccessControl::class)->authorize($actor, 'admin.companies');
        if (isset($input['account_number']) && is_string($input['account_number'])) {
            $input['account_number'] = strtoupper($input['account_number']);
        }
        if (! empty($input['bank_id'])) {
            $bankId = Validator::make($input, ['bank_id' => ['required', 'integer', 'min:1']])->validate()['bank_id'];
            $input['bank_code'] = \App\Models\Bank::where('is_active', true)->findOrFail($bankId)->code;
        }
        $d = Validator::make($input, ['company_id' => ['required', 'integer', Rule::exists('companies', 'id')->where('is_active', true)], 'environment' => ['required', Rule::in([config('faros.data_partition')])], 'bank_id' => ['nullable', 'integer', 'min:1'], 'bank_code' => ['required', 'regex:/^[A-Z0-9_-]{2,32}$/D'], 'account_number' => ['required', 'regex:/^[A-Za-z0-9]{4,34}$/D'], 'currency_code' => ['required', 'regex:/^[A-Z]{3}$/D'], 'gl_account' => ['nullable', 'regex:/^[A-Za-z0-9_.-]{1,64}$/D'], 'sap_data_source_id' => ['nullable', 'integer', 'exists:sap_data_sources,id']])->validate();
        if (! empty($d['sap_data_source_id']) && ! SapDataSource::whereKey($d['sap_data_source_id'])->where('company_id', $d['company_id'])->where('environment', $d['environment'])->exists()) {
            throw new DomainException('INTAKE_SOURCE_NAMESPACE_MISMATCH');
        }

        if (empty($d['sap_data_source_id']) !== empty($d['gl_account'])) {
            throw new DomainException('INTAKE_GL_REQUIRED');
        }
        $verifiedSource = empty($d['sap_data_source_id']) ? null : app(SapBankGl::class)->verify($actor, (int) $d['company_id'], $d['environment'], (int) $d['sap_data_source_id'], $d['currency_code'], $d['gl_account']);

        return DB::transaction(function () use ($actor, $d, $verifiedSource) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.companies');
            \App\Models\Company::whereKey($d['company_id'])->where('is_active', true)->lockForUpdate()->firstOrFail();
            if (isset($d['bank_id'])) {
                $bank = \App\Models\Bank::where('is_active', true)->lockForUpdate()->findOrFail($d['bank_id']);
                if ($d['bank_code'] !== $bank->code) {
                    throw new DomainException('INTAKE_BANK_CHANGED');
                }
            }
            if ($verifiedSource) {
                app(AccessControl::class)->lockForMutation($actor, 'sap.connection.manage');
                app(SapBankGl::class)->assertCurrent($actor, $verifiedSource);
            }
            $hash = self::accountHash($d);
            $accounts = BankAccount::withoutGlobalScope('workspace_source')->where('company_id', $d['company_id'])->where('environment', $d['environment']);
            if ((clone $accounts)->where('account_hash', $hash)->lockForUpdate()->first(['id'])) {
                throw new DomainException('INTAKE_ACCOUNT_EXISTS');
            }
            return $this->registerVerifiedAccount($actor, $d, $verifiedSource);
        }, 3);
    }

    public static function accountHash(#[\SensitiveParameter] array $data): string
    {
        return hash_hmac('sha256', $data['company_id'].'|'.$data['environment'].'|'.$data['bank_code'].'|'.strtoupper($data['account_number']), config('intake.account_hash_key'));
    }

    /** Writes an already authorized, validated identity inside the caller's locked transaction. */
    public function registerVerifiedAccount(User $actor, #[\SensitiveParameter] array $data, ?SapDataSource $source, ?string $snapshotId = null): BankAccount
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Bank registration requires a transaction.');
        }
        if ($source) {
            app(SapBankGl::class)->assertUnclaimed($source, $data['gl_account']);
        }
        $account = BankAccount::create($data + [
            'account_hash' => self::accountHash($data), 'last_four' => substr($data['account_number'], -4),
            'is_active' => true,
        ] + ($snapshotId ? ['discovered_from_sap' => true] : []));
        $audit = app(AuditTrailService::class);
        if ($source) {
            $audit->append('intake', 'bank_gl.validated', 'bank_account', $account->id, $actor->id, $account->company_id, after: [
                'source_id' => $source->id, 'version' => $source->version, 'changed_fields' => ['gl_account'],
            ] + ($snapshotId ? ['entity_ids' => [$snapshotId]] : []));
        }
        $audit->append('intake', 'bank_account.registered', 'bank_account', $account->id, $actor->id, $account->company_id, after: [
            'environment' => $account->environment, 'version' => 1,
        ]);

        return $account;
    }

    public function accountActive(User $actor, int $accountId, bool $active, bool $expected): BankAccount
    {
        app(AccessControl::class)->authorize($actor, 'admin.companies');

        return DB::transaction(function () use ($actor, $accountId, $active, $expected) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.companies');
            $bank = BankAccount::findOrFail($accountId);
            $company = \App\Models\Company::whereKey($bank->company_id)->lockForUpdate()->firstOrFail();
            $source = $bank->sap_data_source_id ? SapDataSource::whereKey($bank->sap_data_source_id)->lockForUpdate()->firstOrFail() : null;
            $bank = BankAccount::whereKey($accountId)->lockForUpdate()->firstOrFail();
            if ($bank->is_active !== $expected) {
                throw new DomainException('INTAKE_ACCOUNT_STATE_CHANGED');
            }
            if ($active && (! $company->is_active || ($source && (! $source->is_active || $source->company_id !== $bank->company_id || $source->environment !== $bank->environment)))) {
                throw new DomainException('INTAKE_SOURCE_NOT_ACTIVE');
            }
            if ($active && $source && $bank->gl_account) {
                app(SapBankGl::class)->assertUnclaimed($source, $bank->gl_account, $bank);
            }
            if ($bank->is_active !== $active) {
                $before = ['is_active' => $bank->is_active];
                $bank->update(['is_active' => $active]);
                app(AuditTrailService::class)->append('intake', 'bank_account.status_changed', 'bank_account', $bank->id, $actor->id, $bank->company_id, before: $before, after: ['is_active' => $active, 'environment' => $bank->environment, 'source_id' => $bank->sap_data_source_id]);
            }

            return $bank;
        }, 3);
    }

    public function upload(User $actor, int $accountId, #[\SensitiveParameter] string $path, #[\SensitiveParameter] string $filename, ?MailboxConnection $mailbox = null, ?string $message = null, ?string $attachment = null, ?int $anchorVersion = null, ?array $period = null): StatementImport
    {
        $account = BankAccount::findOrFail($accountId);
        app(AccessControl::class)->authorize($actor, 'bank.statement.upload', $account->company_id);
        if($period!==null)$period=app(\App\Services\Parsing\StatementUploadPeriod::class)->validate($period);
        $format = app(FileValidator::class)->inspect($path, $filename);
        $checksum = hash_file('sha256', $path);
        $ownedPath = null;
        try {
            return DB::transaction(function () use ($actor, $account, $path, $filename, $mailbox, $message, $attachment, $anchorVersion, $period, $format, $checksum, &$ownedPath) {
                app(AccessControl::class)->lockForMutation($actor, 'bank.statement.upload', $account->company_id);
                $a = BankAccount::whereKey($account->id)->where('is_active', true)->lockForUpdate()->firstOrFail();
                if ($a->bank_id && ! \App\Models\Bank::whereKey($a->bank_id)->where('is_active', true)->exists()) {
                    throw new DomainException('INTAKE_BANK_INACTIVE');
                }
                if ($mailbox) {
                    $m = MailboxConnection::whereKey($mailbox->id)->lockForUpdate()->firstOrFail();
                    if (! $m->is_active || $m->version !== $mailbox->version || $m->company_id !== $a->company_id || $m->environment !== $a->environment || $m->bank_account_id !== $a->id || $m->credit_card_account_id !== null || ($anchorVersion !== null && $a->version !== $anchorVersion)) {
                        throw new DomainException('INTAKE_MAILBOX_CHANGED');
                    }
                }
                if ($existing = StatementImport::where('bank_account_id', $a->id)->where('checksum', $checksum)->first()) {
                    $this->privatePath($existing);
                    if($period!==null){
                        $periodService=app(\App\Services\Parsing\StatementUploadPeriod::class);$prior=$periodService->read($existing);
                        $selection=$periodService->record($actor,$existing,$period);
                        if(($prior['event_id']??null)!==$selection['event_id'] && $existing->hasAcceptedSecurity()){
                            app(StatementParsing::class)->request($actor,$existing->id,['request_key'=>(string)Uuid::uuid5(Uuid::NAMESPACE_URL,'faros:upload-period:'.$selection['event_id'])]);
                        }
                    }
                    app(AuditTrailService::class)->append('intake', 'import.duplicate', 'statement_import', $existing->id, $actor->id, $a->company_id, after: ['checksum' => $checksum]);
                    $this->origin($existing, $actor, $mailbox, $message, $attachment);

                    return $existing;
                }
                $id = (string) Str::uuid();
                $ownedPath = 'statements/'.$a->company_id.'/'.$id.'.'.$format;
                if (! Storage::disk('statements')->put($ownedPath, file_get_contents($path))) {
                    throw new DomainException('INTAKE_STORAGE_FAILED');
                }
                $import = StatementImport::create(['id' => $id, 'company_id' => $a->company_id, 'bank_account_id' => $a->id, 'actor_id' => $actor->id, 'mailbox_connection_id' => $mailbox?->id, 'environment' => $a->environment, 'source' => $mailbox ? 'gmail' : 'manual', 'source_message_hash' => $message ? hash('sha256', $message) : null, 'source_attachment_hash' => $attachment ? hash('sha256', $attachment) : null, 'original_filename' => mb_substr(basename(str_replace('\\', '/', $filename)), 0, 255), 'format' => $format, 'size_bytes' => filesize($path), 'checksum' => $checksum, 'private_path' => $ownedPath, 'status' => 'quarantined', 'scan_status' => 'pending']);
                app(AuditTrailService::class)->append('intake', 'import.received', 'statement_import', $id, $actor->id, $a->company_id, after: ['checksum' => $checksum, 'environment' => $a->environment, 'status' => 'quarantined']);
                if($period!==null)app(\App\Services\Parsing\StatementUploadPeriod::class)->record($actor,$import,$period);
                $this->origin($import, $actor, $mailbox, $message, $attachment);
                $job = ScanStatement::dispatch($id)->onQueue('intake');
                $mailbox ? $job->onConnection('database')->beforeCommit() : $job->afterCommit();
                unset($job);

                return $import;
            }, 1);
        } catch (\Throwable $e) {
            // Dispatch may fail after COMMIT: never delete an accepted immutable upload.
            if ($ownedPath && ! StatementImport::where('private_path', $ownedPath)->exists()) {
                Storage::disk('statements')->delete($ownedPath);
            }throw $e;
        }
    }

    private function origin(StatementImport $i, User $actor, ?MailboxConnection $m, ?string $message, ?string $attachment): void
    {
        $key = hash('sha256', $i->bank_account_id.'|'.($m ? $m->id.'|'.$message.'|'.$attachment : 'manual|'.$i->checksum));
        if (DB::table('statement_origins')->where('provenance_key', $key)->exists()) {
            return;
        }
        DB::table('statement_origins')->insert(['id' => (string) Str::uuid(), 'statement_import_id' => $i->id, 'mailbox_connection_id' => $m?->id, 'actor_id' => $actor->id, 'source' => $m ? 'gmail' : 'manual', 'message_hash' => $message ? hash('sha256', $message) : null, 'attachment_hash' => $attachment ? hash('sha256', $attachment) : null, 'provenance_key' => $key, 'received_at' => now('UTC')]);
        app(AuditTrailService::class)->append('intake', 'import.origin_recorded', 'statement_import', $i->id, $actor->id, $i->company_id, after: ['checksum' => $i->checksum, 'status' => $m ? 'gmail' : 'manual']);
    }

    public function privatePath(StatementImport $i): string
    {
        if ($i->private_path !== 'statements/'.$i->company_id.'/'.$i->id.'.'.$i->format || ! in_array($i->format, ['csv', 'pdf', 'xlsx', 'xls'], true)) {
            throw new DomainException('INTAKE_PATH_INVALID');
        }
        $path = Storage::disk('statements')->path($i->private_path);
        if (! is_file($path)) {
            throw new DomainException('INTAKE_SOURCE_MISSING');
        }
        if (! hash_equals($i->checksum, hash_file('sha256', $path))) {
            throw new DomainException('INTAKE_CHECKSUM_CHANGED');
        }

        return $path;
    }

    public function assertCleanEvidence(StatementImport $source): void
    {
        $skipped = $source->scan_status === 'skipped';
        $event = AuditEvent::where('module', 'intake')->where('action', $skipped ? 'import.scan_skipped' : 'import.scanned')->where('entity_type', 'statement_import')->where('entity_id', $source->id)->orderByDesc('sequence')->first();
        if (! $source->hasAcceptedSecurity() || $source->status !== 'ready' || $source->scan_checksum !== $source->checksum
            || ($skipped ? (! $source->scan_finished_at || $source->scanned_at !== null || ($event?->after_data['reason_code'] ?? null) !== 'MALWARE_SCAN_DISABLED') : ! $source->scanned_at)
            || ! $event || $event->actor_id !== $source->actor_id || $event->company_id !== $source->company_id || ($event->after_data['status'] ?? null) !== 'ready' || ($event->after_data['checksum'] ?? null) !== $source->checksum || ($event->after_data['version'] ?? null) !== $source->version || ! app(AuditTrailService::class)->authenticate($event->id)) {
            throw new DomainException('INTAKE_SCAN_EVIDENCE_MISSING');
        }
    }

    public function scan(string $id): void
    {
        $attempt = (string) Str::uuid();
        $i = DB::transaction(function () use ($id, $attempt) {
            $r = StatementImport::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($r->environment !== config('faros.data_partition') || in_array($r->scan_status, ['clean', 'infected', 'skipped'], true)) {
                return null;
            }
            if ($r->scan_status === 'scanning' && $r->scan_started_at?->gt(now('UTC')->subSeconds(config('intake.scan_lease_seconds')))) {
                return null;
            }
            $r->update(['scan_status' => 'scanning', 'scan_attempt_id' => $attempt, 'scan_started_at' => now('UTC'), 'scan_finished_at' => null, 'error_code' => null]);
            app(AuditTrailService::class)->append('intake', 'import.scan_started', 'statement_import', $id, $r->actor_id, $r->company_id, after: ['status' => 'scanning', 'checksum' => $r->checksum]);

            return $r;
        }, 3);
        if (! $i) {
            return;
        }
        try {
            $actor = User::findOrFail($i->actor_id);
            app(AccessControl::class)->authorize($actor, 'bank.statement.upload', $i->company_id);
            $path = $this->privatePath($i);
            app(FileValidator::class)->inspect($path, 'document.'.$i->format);
            $result = app(MalwareScanner::class)->scan($path);
            if (! in_array($result, ['clean', 'infected', 'skipped'], true) || ($result === 'skipped' && \App\Support\MalwareScanPolicy::enabled())) {
                throw new DomainException('INTAKE_SCAN_FAILED');
            }
            $this->privatePath($i);
            DB::transaction(function () use ($i, $actor, $result, $attempt) {
                app(AccessControl::class)->lockForMutation($actor, 'bank.statement.upload', $i->company_id);
                $r = StatementImport::whereKey($i->id)->lockForUpdate()->firstOrFail();
                if ($r->scan_status !== 'scanning' || $r->scan_attempt_id !== $attempt) {
                    return;
                }
                $skipped = $result === 'skipped';
                $r->update(['scan_status' => $result, 'status' => $result === 'infected' ? 'rejected' : 'ready', 'scan_checksum' => $i->checksum, 'scanned_at' => $skipped ? null : now('UTC'), 'scan_finished_at' => now('UTC'), 'error_code' => $result === 'infected' ? 'INTAKE_MALWARE_DETECTED' : null, 'version' => $r->version + 1]);
                app(AuditTrailService::class)->append('intake', $skipped ? 'import.scan_skipped' : 'import.scanned', 'statement_import', $i->id, $actor->id, $i->company_id, after: ['status' => $r->status, 'checksum' => $i->checksum, 'version' => $r->version] + ($skipped ? ['reason_code' => 'MALWARE_SCAN_DISABLED'] : []));
            }, 3);
        } catch (\Throwable $e) {
            $this->scanFailed($id, $e instanceof DomainException && preg_match('/^INTAKE_[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'INTAKE_SCAN_FAILED', $attempt);
        }
    }

    public function scanFailed(string $id, string $reason = 'INTAKE_WORKER_FAILED', ?string $attempt = null): void
    {
        DB::transaction(function () use ($id, $reason, $attempt) {
            $r = StatementImport::whereKey($id)->lockForUpdate()->first();
            if (! $r || $r->environment !== config('faros.data_partition') || in_array($r->scan_status, ['clean', 'infected', 'skipped'], true) || ($attempt !== null && $r->scan_attempt_id !== $attempt)) {
                return;
            }
            // A failed duplicate queue delivery must not clobber another live scan attempt.
            if ($attempt === null && $r->scan_status === 'scanning' && $r->scan_started_at?->gt(now('UTC')->subSeconds(config('intake.scan_lease_seconds')))) {
                return;
            }
            $r->update(['scan_status' => 'blocked', 'status' => 'quarantined', 'scan_finished_at' => now('UTC'), 'error_code' => $reason]);
            app(AuditTrailService::class)->append('intake', 'import.scan_blocked', 'statement_import', $id, $r->actor_id, $r->company_id, after: ['status' => 'quarantined', 'reason_code' => $reason]);
        }, 3);
    }

    public function retry(User $actor, string $id): void
    {
        $i = StatementImport::findOrFail($id);
        app(AccessControl::class)->authorize($actor, 'bank.statement.upload', $i->company_id);
        DB::transaction(function () use ($actor, $id, $i) {
            app(AccessControl::class)->lockForMutation($actor, 'bank.statement.upload', $i->company_id);
            $r = StatementImport::whereKey($id)->lockForUpdate()->firstOrFail();
            $stale = $r->scan_status === 'scanning' && $r->scan_started_at?->lt(now('UTC')->subSeconds(config('intake.scan_lease_seconds')));
            if ($r->scan_status !== 'blocked' && ! $stale && ! ($r->scan_status === 'skipped' && \App\Support\MalwareScanPolicy::enabled())) {
                throw new DomainException('INTAKE_SCAN_NOT_RETRYABLE');
            }
            app(ScannerHealth::class)->assertReady();
            $r->update(['scan_status' => 'pending', 'scan_attempt_id' => null, 'scan_started_at' => null, 'scan_finished_at' => null, 'error_code' => null]);
            app(AuditTrailService::class)->append('intake', 'import.scan_retried', 'statement_import', $id, $actor->id, $i->company_id, after: ['status' => 'pending']);
            ScanStatement::dispatch($id)->onQueue('intake')->afterCommit();
        }, 3);
    }

    public function autoParse(string $id): void
    {
        if (! config('intake.auto_parse_after_scan')) {
            return;
        }
        try {
            DB::transaction(function () use ($id) {
                $i = StatementImport::whereKey($id)->lockForUpdate()->firstOrFail();
                if (! $i->hasAcceptedSecurity() || $i->status !== 'ready' || StatementParseRun::where('statement_import_id', $id)->exists()) {
                    return;
                }
                $this->assertCleanEvidence($i);
                app(StatementParsing::class)->request(User::findOrFail($i->actor_id), $id, ['request_key' => (string) Uuid::uuid5(Uuid::NAMESPACE_URL, 'faros:auto-parse:'.$id)]);
            }, 3);
        } catch (\Throwable) {
            $i = StatementImport::findOrFail($id);
            app(AuditTrailService::class)->append('intake', 'import.auto_parse_deferred', 'statement_import', $id, $i->actor_id, $i->company_id, after: ['reason_code' => 'PARSER_AUTO_REQUEST_FAILED']);
        }
    }
}
