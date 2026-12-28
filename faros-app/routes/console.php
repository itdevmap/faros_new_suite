<?php

use App\Models\MailboxConnection;
use App\Models\MailFetchRun;
use App\Models\SapSyncRun;
use App\Models\StatementImport;
use App\Models\StatementParseRun;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\AuthEventRecorder;
use App\Services\Gmail\GmailFetch;
use App\Services\Intake\StatementIntake;
use App\Services\Parsing\StatementParsing;
use App\Services\Sap\SapRegistry;
use App\Services\Sap\SapSync;
use App\Services\SecurityCatalog;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

Artisan::command('faros:user:create', function () {
    $data = [
        'name' => trim((string) $this->ask('Nama lengkap')),
        'email' => mb_strtolower(trim((string) $this->ask('Email'))),
        'password' => $this->secret('Kata sandi (minimal 12 karakter)'),
    ];
    $validator = Validator::make($data, [
        'name' => ['required', 'string', 'max:255'],
        'email' => ['required', 'email', 'max:254', 'unique:users,email'],
        'password' => ['required', 'string', Password::min(12)->mixedCase()->numbers(), 'max:72'],
    ]);
    if ($validator->fails()) {
        $this->error('Akun tidak dibuat. Periksa nama/email unik dan kata sandi 12–72 karakter dengan huruf besar, huruf kecil dan angka.');

        return 1;
    }

    DB::transaction(function () use ($data) {
        $user = User::create($data);
        app(AuthEventRecorder::class)->record('user.provisioned', $user->id);
    });
    $this->info('Akun berhasil dibuat. Gunakan email dan kata sandi Anda untuk masuk.');

    return 0;
})->purpose('Provision an account with a hidden password prompt; no financial permissions granted.');

Artisan::command('faros:security:install', function () {
    if (! app()->environment(['local', 'testing'])) {
        $this->error('Local/testing installation only; production deployment requires its own reviewed runbook.');

        return 1;
    }
    app(SecurityCatalog::class)->install();
    $this->info('Permission and role metadata installed; no company/user/financial data seeded.');

    return 0;
});

Artisan::command('faros:security:bootstrap {--user-id=}', function () {
    if (! app()->environment(['local', 'testing']) || ! ctype_digit((string) $this->option('user-id'))) {
        $this->error('An explicit existing active user-id and local/testing environment are required.');

        return 1;
    }
    try {
        app(SecurityCatalog::class)->bootstrapAdmin((int) $this->option('user-id'));
        $this->info('Configuration Admin activated; no financial approval/company grants added.');

        return 0;
    } catch (RuntimeException $error) {
        $this->error('Bootstrap refused; initial Admin already exists or account is unavailable.');

        return 1;
    }
});

Artisan::command('faros:audit:verify', function () {
    $valid = app(AuditTrailService::class)->verify();
    $this->line($valid ? 'Audit chain and head valid.' : 'Audit verification FAILED.');

    return $valid ? 0 : 1;
});

// Credentials are installed from a hidden interactive prompt, never command-line arguments.
Artisan::command('faros:sap:credentials {source} {--actor-id=}', function () {
    $actor = User::findOrFail((int) $this->option('actor-id'));
    $username = $this->secret('SAP read-only username');
    $password = $this->secret('SAP password');
    app(SapRegistry::class)->credentials($actor, (int) $this->argument('source'), $username ?? '', $password ?? '');
    $this->info('Credentials stored encrypted; connection must be tested again.');
});
Artisan::command('faros:sap:recover-stale', function () {
    SapSyncRun::whereIn('status', ['queued', 'running'])->where('updated_at', '<', now()->subMinutes(15))->pluck('id')->each(function ($id) {
        if(!app(\App\Services\ManagedJobLease::class)->hasPendingSync($id))app(SapSync::class)->failed($id, 'SAP_WORKER_STALE');
    });
    $this->info('Stale runs marked failed; retry with a new period request key.');
});
Schedule::command('faros:sap:recover-stale')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('faros:closing:sync --due')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('faros:gmail:enqueue', function () {
    MailboxConnection::where('is_active', true)->where('schedule_enabled', true)->get()->each(function ($c) {
        try {
            app(GmailFetch::class)->request(User::findOrFail($c->actor_id), $c->id, ['period_start' => now('Asia/Jakarta')->subDays(7)->toDateString(), 'period_end' => now('Asia/Jakarta')->toDateString(), 'request_key' => (string) Str::uuid()]);
        } catch (Throwable) {
            app(AuditTrailService::class)->append('gmail', 'schedule.skipped', 'mailbox_connection', $c->id, $c->actor_id, $c->company_id, after: ['reason_code' => 'GMAIL_SCHEDULE_NOT_READY']);
        }
    });
    $this->info('Enabled authorized mailboxes queued; no email sent or modified.');
});
Artisan::command('faros:intake:recover-stale', function () {
    MailFetchRun::whereIn('status', ['queued', 'running'])->where('updated_at', '<', now()->subMinutes(15))->pluck('id')->each(fn ($id) => app(GmailFetch::class)->failed($id, 'GMAIL_WORKER_STALE'));
    StatementImport::where('scan_status', 'pending')->where('updated_at', '<', now()->subMinutes(15))->pluck('id')->each(fn ($id) => app(StatementIntake::class)->scanFailed($id, 'INTAKE_WORKER_STALE'));
    StatementImport::where('scan_status', 'scanning')->where('scan_started_at', '<', now('UTC')->subSeconds(config('intake.scan_lease_seconds')))->pluck('id')->each(fn ($id) => app(StatementIntake::class)->scanFailed($id, 'INTAKE_WORKER_STALE'));
    $this->info('Stale runs quarantined/failed with audit; no evidence deleted.');
});
Schedule::command('faros:gmail:enqueue')->hourly()->withoutOverlapping();
Schedule::command('faros:intake:recover-stale')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('faros:parsing:recover-stale', function () {
    StatementParseRun::whereIn('status', ['queued', 'running'])->where('updated_at', '<', now()->subMinutes(15))->pluck('id')->each(fn ($id) => app(StatementParsing::class)->failed($id, 'PARSER_WORKER_STALE'));
    $this->info('Stale parser runs marked failed; immutable source/approved versions retained.');
});
Schedule::command('faros:parsing:recover-stale')->everyFiveMinutes()->withoutOverlapping();

require __DIR__.'/intake-runtime.php';

require __DIR__.'/reconciliation-runtime.php';
require __DIR__.'/sap-runtime.php';
require __DIR__.'/managed-runtime.php';
require __DIR__.'/evidence-maintenance.php';

require __DIR__.'/scheduler-runtime.php';
