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
    app(SecurityCatalog::class)->install();
    $this->info('Permission and role metadata installed; no company/user/financial data seeded.');

    return 0;
});

Artisan::command('faros:security:bootstrap {--user-id=}', function () {
    if (! ctype_digit((string) $this->option('user-id'))) {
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
    SapSyncRun::where('environment', config('faros.data_partition'))->whereIn('status', ['queued', 'running'])->where('updated_at', '<', now()->subMinutes(15))->pluck('id')->each(function ($id) {
        if(!app(\App\Services\ManagedJobLease::class)->hasPendingSync($id))app(SapSync::class)->failed($id, 'SAP_WORKER_STALE');
    });
    $this->info('Stale runs marked failed; retry with a new period request key.');
});
Schedule::command('faros:sap:recover-stale')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('faros:closing:sync --due')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('faros:gmail:enqueue', function () {
    if (! config('gmail.sync_enabled')) {
        $this->info('Gmail automatic sync is disabled.');

        return;
    }
    $due = now('UTC')->subMinutes(config('gmail.sync_interval_minutes'));
    MailboxConnection::where('environment', config('faros.data_partition'))->where('is_active', true)->where('schedule_enabled', true)
        ->where(fn ($q) => $q->whereNull('last_attempt_at')->orWhere('last_attempt_at', '<=', $due))
        ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('mail_fetch_runs')->whereColumn('mailbox_connection_id', 'mailbox_connections.id')->whereIn('status', ['queued', 'running']))
        ->lazyById(100)->each(function ($c) {
        try {
            app(GmailFetch::class)->requestSync(User::findOrFail($c->actor_id), $c->id, ['request_key' => (string) Str::uuid()], true);
        } catch (Throwable) {
            app(AuditTrailService::class)->append('gmail', 'schedule.skipped', 'mailbox_connection', $c->id, $c->actor_id, $c->company_id, after: ['reason_code' => 'GMAIL_SCHEDULE_NOT_READY']);
        }
    });
    $this->info('Enabled authorized mailboxes queued; no email sent or modified.');
});
Artisan::command('faros:intake:recover-stale', function () {
    MailFetchRun::where('environment', config('faros.data_partition'))->where(fn ($q) => $q
        ->where(fn ($stale) => $stale->where('status', 'queued')->where('updated_at', '<', now()->subMinutes(30)))
        ->orWhere(fn ($stale) => $stale->where('status', 'running')->where('updated_at', '<', now()->subMinutes(16))))
        ->pluck('id')->each(fn ($id) => app(GmailFetch::class)->failed($id, 'GMAIL_WORKER_STALE'));
    StatementImport::where('environment', config('faros.data_partition'))->where('scan_status', 'pending')->where('updated_at', '<', now()->subMinutes(15))->pluck('id')->each(fn ($id) => app(StatementIntake::class)->scanFailed($id, 'INTAKE_WORKER_STALE'));
    StatementImport::where('environment', config('faros.data_partition'))->where('scan_status', 'scanning')->where('scan_started_at', '<', now('UTC')->subSeconds(config('intake.scan_lease_seconds')))->pluck('id')->each(fn ($id) => app(StatementIntake::class)->scanFailed($id, 'INTAKE_WORKER_STALE'));
    $this->info('Stale runs quarantined/failed with audit; no evidence deleted.');
});
Schedule::command('faros:gmail:enqueue')->everyMinute()->when(fn () => config('gmail.sync_enabled'))->withoutOverlapping(10);
Schedule::command('faros:intake:recover-stale')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('faros:parsing:recover-stale', function () {
    StatementParseRun::whereIn('statement_import_id', StatementImport::select('id')->where('environment', config('faros.data_partition')))->whereIn('status', ['queued', 'running'])->where('updated_at', '<', now()->subMinutes(15))->pluck('id')->each(fn ($id) => app(StatementParsing::class)->failed($id, 'PARSER_WORKER_STALE'));
    $this->info('Stale parser runs marked failed; immutable source/approved versions retained.');
});
Schedule::command('faros:parsing:recover-stale')->everyFiveMinutes()->withoutOverlapping();

require __DIR__.'/intake-runtime.php';

require __DIR__.'/reconciliation-runtime.php';
require __DIR__.'/sap-runtime.php';
require __DIR__.'/managed-runtime.php';
require __DIR__.'/evidence-maintenance.php';

Artisan::command('faros:performance:views', function () {
    $this->line(json_encode([
        'budget_ms' => \App\Support\ViewLoadBudget::MILLISECONDS,
        'views' => app(\App\Services\OperationalTelemetry::class)->recentViewLoads(),
    ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
})->purpose('Show recent FAROS view response times against the one-second budget');

Artisan::command('faros:test-seed {action : create, list, status, cleanup, reset or refresh} {--batch=} {--dry-run} {--variant=closed}', function () {
    $runtime = app(\App\Services\Uat\UatRuntime::class);
    $runtime->guard();
    $service = app(\App\Services\Uat\UatBatchSeeder::class);
    $cleanup = app(\App\Services\Uat\UatBatchCleanup::class);
    $action = $this->argument('action');
    if ($action === 'create') {
        return $this->call('db:seed', ['--class' => \Database\Seeders\FarosEndToEndTestingSeeder::class]);
    }
    if ($action === 'list') {
        $this->table(['Batch', 'State', 'Cutoff'], \App\Models\FarosUatBatch::latest()->get()
            ->map(fn ($batch) => [$batch->code, $batch->state, $batch->cutoff->toDateString()])->all());

        return 0;
    }
    $batch = \App\Models\FarosUatBatch::where('code', $this->option('batch'))->firstOrFail();
    if ($action === 'status' || (in_array($action, ['cleanup', 'reset'], true) && $this->option('dry-run'))) {
        $this->line(json_encode($cleanup->plan($batch), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        if ($action === 'status') {
            $this->table(['Process', 'State', 'Count'], collect([
                ['statement_imports', 'scan_status'], ['sap_sync_runs', 'status'], ['bank_matching_runs', 'status'],
                ['ar_analysis_runs', 'status'], ['ap_analysis_runs', 'status'], ['reconciliation_cases', 'status'],
            ])->flatMap(fn ($item) => \Illuminate\Support\Facades\DB::table($item[0])->where('company_id', $batch->company_id)
                ->selectRaw($item[1].', count(*) as total')->groupBy($item[1])->get()
                ->map(fn ($row) => [$item[0], $row->{$item[1]}, $row->total]))->all());
        }

        return 0;
    }
    if ($action === 'refresh') {
        $service->refresh($batch, $this->option('variant'));
        $this->info('Synthetic SAP refresh processed. Inspect status and the existing workspace.');

        return 0;
    }
    if (! in_array($action, ['cleanup', 'reset'], true)) {
        $this->error('Unknown FAROS test-seed action.');

        return 1;
    }
    $runtime->exclusive(function () use ($cleanup, $batch, $action, $service) {
        $this->line(json_encode($cleanup->cleanup($batch), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        if ($action === 'reset') {
            $fresh = $service->createInitial();
            $this->info("Reset created {$fresh->code}.");
            $this->line('Private login details: '.$service->loginPath($fresh));
        }
    });

    return 0;
})->purpose('Manage synthetic FAROS business data on the existing isolated E2E database');

require __DIR__.'/scheduler-runtime.php';
