<?php

namespace App\Services\Uat;

use App\Models\FarosUatBatch;
use App\Services\TestDatabaseGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use LogicException;

final class UatRuntime
{
    public const DATABASE = 'faros_stabilization_e2e_testing';

    public function guard(): void
    {
        $connection = config('database.connections.'.config('database.default'));
        TestDatabaseGuard::assertSafe(app()->environment(), $connection, app()->configurationIsCached());
        if (! config('faros.e2e_uat') || ($connection['database'] ?? null) !== self::DATABASE
            || DB::connection()->getDatabaseName() !== self::DATABASE) {
            throw new LogicException('Use the existing isolated FAROS E2E runner with FAROS_E2E_UAT=1.');
        }
    }

    public function boot(): void
    {
        $this->guard();
        config([
            'faros.data_partition' => 'Testing',
            'queue.default' => 'sync',
            'v2.automatic_matching' => false,
            'v2.bank_async_display' => false,
            'intake.auto_parse_after_scan' => false,
            'parsing.auto_submit_on_valid' => false,
            'gmail.sync_enabled' => false,
            'mail.default' => 'array',
            'session.cookie' => 'faros_e2e_uat_session',
            'session.driver' => 'file',
            'cache.default' => 'file',
            'sap.endpoints' => ['faros-e2e.invalid:50000' => ['192.0.2.10']],
        ]);
        Http::preventStrayRequests();

        if (Schema::hasTable('faros_uat_batches') && ($batch = FarosUatBatch::where('state', 'active')->first())) {
            $this->selectStorage($batch);
        }
    }

    public function root(FarosUatBatch $batch): string
    {
        if (! Str::isUuid($batch->id)) {
            throw new LogicException('Invalid batch storage identity.');
        }

        return storage_path('app/private/faros-e2e-batches/'.$batch->id);
    }

    public function selectStorage(FarosUatBatch $batch): void
    {
        $base = $this->root($batch);
        File::ensureDirectoryExists($base.'/sessions');
        config([
            'faros.e2e_batch_code' => $batch->code,
            'filesystems.disks.statements.root' => $base.'/bank-documents',
            'filesystems.disks.local.root' => $base.'/local',
            'cache.stores.file.path' => $base.'/cache',
            'cache.stores.file.lock_path' => $base.'/cache',
            'session.files' => $base.'/sessions',
        ]);
        if ($batch->source_id !== null) {
            config(['sap.local_currencies.'.$batch->source_id => 'IDR']);
        }
    }

    public function exclusive(callable $action): mixed
    {
        $this->guard();
        $lock = 'faros_e2e_batch_lifecycle';
        if ((int) DB::selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$lock])->acquired !== 1) {
            throw new LogicException('A FAROS batch lifecycle operation is already running.');
        }

        try {
            return $action();
        } finally {
            DB::selectOne('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }
}
