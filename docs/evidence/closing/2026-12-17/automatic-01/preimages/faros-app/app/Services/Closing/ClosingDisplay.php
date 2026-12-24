<?php

namespace App\Services\Closing;

use App\Jobs\WarmClosingDisplay;
use App\Models\Company;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\BankDisplayReadScope;
use App\Services\Reconciliation\DisplayRuntime;
use App\Services\Reporting\DashboardVersionGuards;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Disposable encrypted display, never SAP evidence or financial approval. */
class ClosingDisplay
{
    public function version(User $actor, array $input, array $scope, string $kind, array $filter): string
    {
        app(ClosingAccess::class)->authorize($actor, $input['tab'], $scope['ids'], $kind !== 'report');
        $sources = SapDataSource::whereIn('company_id', $scope['ids'])->where('environment', $scope['environment'])
            ->when($scope['source_id'], fn ($q, $id) => $q->whereKey($id))->orderBy('id')->get(['id', 'company_id', 'environment', 'company_db', 'version', 'is_active']);
        $ids = $sources->pluck('id')->all();
        $snapshots = DB::table('sap_snapshots')->whereIn('sap_data_source_id', $ids)->orderBy('id')->get();
        $parts = ['runtime' => [app()->environment(), config('database.connections.mysql.host'), config('database.connections.mysql.port'), config('database.connections.mysql.database')],
            'actor' => $actor->id, 'input' => $input, 'scope' => array_intersect_key($scope, array_flip(['ids', 'source_id', 'environment'])), 'kind' => $kind, 'filter' => $filter,
            'rights' => app(AccessControl::class)->permissionCodes($actor), 'profiles' => config('closing'), 'currencies' => config('sap.local_currencies'),
            'companies' => Company::whereIn('id', $scope['ids'])->orderBy('id')->get(['id', 'company_code', 'company_name', 'is_active'])->toArray(),
            'sources' => $sources->toArray(), 'snapshots' => $snapshots->toArray(),
            'runs' => DB::table('sap_sync_runs')->whereIn('sap_data_source_id', $ids)->orderBy('id')->get()->toArray(),
            'proofs' => DB::table('audit_events')->whereIn('entity_id', $snapshots->pluck('id'))->whereIn('action', ['sync.completed', 'sync.coverage'])->orderBy('sequence')->get()->toArray()];
        if (app(DashboardVersionGuards::class)->read()['sap']) {
            // Same installed immutable-source / storage-transition contract as existing Dashboard.
            $parts['generation'] = DB::table('evidence_read_generations')->whereIn('sap_data_source_id', $ids)->where('module', 'sap')->max('id');
        } else {
            foreach ($snapshots as $s) {
                $parts['payloads'][$s->id] = app(BankDisplayReadScope::class)->fingerprint($s->id);
            }
        }
        foreach (['ClosingAccess', 'ClosingSource', 'ClosingReport', 'ClosingDetail', 'ClosingMath', 'ClosingDisplay', 'ClosingUdf', 'ClosingDefinition', 'ClosingSelection', 'ClosingCashTransfers'] as $name) {
            $parts['code'][$name] = hash_file('sha256', __DIR__.'/'.$name.'.php');
        }
        $parts['reader'] = hash_file('sha256', app_path('Services/Reconciliation/SnapshotEvidence.php'));

        return hash('sha256', json_encode($parts, JSON_THROW_ON_ERROR));
    }

    public function read(User $actor, array $input, array $scope, string $kind = 'report', array $filter = [], bool $prepare = false, ?string $expected = null): array
    {
        app(ClosingAccess::class)->authorize($actor, $input['tab'], $scope['ids'], $kind !== 'report');
        if (! config('closing.async_display')) {
            return ['status' => 'READY', 'value' => $this->calculate($input, $scope, $kind, $filter)];
        }
        if (! $prepare && $expected === null) {
            $selection = app(ClosingSelection::class)->load($scope, $input['start'], $input['end'], $input['currency'], $input['tab']);
            if ($selection['issues'] && ($input['tab'] !== 'coa-trend' || ! $selection['members'])) {
                if ($kind !== 'report') {
                    throw new DomainException('DETAIL_SOURCE_INCOMPLETE');
                }
                // No all-scope statement can be displayed with a missing member. Avoid
                // waiting behind financial scans merely to discover known metadata gaps.
                $report = app(ClosingReport::class)->build(['members' => [], 'issues' => $selection['issues']], $input);

                return ['status' => 'READY', 'value' => $report, 'prerequisites_incomplete' => true];
            }
        }
        $version = $this->version($actor, $input, $scope, $kind, $filter);
        if ($expected !== null && ! hash_equals($expected, $version)) {
            return ['status' => 'SUPERSEDED', 'value' => null];
        }
        $cache = Cache::store('file');
        $key = 'faros:closing:display:'.$version;
        $raw = $cache->get($key);
        if (is_string($raw)) {
            try {
                $value = json_decode(Crypt::decryptString($raw), true, flags: JSON_THROW_ON_ERROR);
                if (($value['version'] ?? null) === $version && ($value['verified_at'] ?? 0) <= time() && ($value['verified_at'] ?? 0) >= time() - 900) {
                    return $value;
                }
            } catch (DecryptException|\JsonException) {
            }
        }
        if (! $prepare) {
            if (config('queue.default') === 'sync') {
                return ['status' => 'WORKER_REQUIRED', 'value' => null];
            }
            WarmClosingDisplay::dispatch($actor->id, $input, array_intersect_key($scope, array_flip(['ids', 'environment', 'source_id'])), $kind, $filter, $version)
                ->onQueue(config('v2.display_queue', 'reconciliation_display'))->afterCommit();
            app(DisplayRuntime::class)->ensure();

            return ['status' => 'PREPARING', 'value' => null];
        }
        $lock = $cache->lock($key.':build', 570);
        if (! $lock->get()) {
            return ['status' => 'PREPARING', 'value' => null];
        }
        try {
            $result = $this->calculate($input, $scope, $kind, $filter);
            if (! hash_equals($version, $this->version($actor, $input, $scope, $kind, $filter))) {
                return ['status' => 'SUPERSEDED', 'value' => null];
            }
            $value = ['version' => $version, 'status' => 'READY', 'value' => $result, 'verified_at' => time()];
            $json = json_encode($value, JSON_THROW_ON_ERROR);
            if (strlen($json) > 8 * 1024 * 1024) {
                throw new DomainException('CLOSING_DISPLAY_SIZE');
            }
            $cache->put($key, Crypt::encryptString($json), 900);
            app(AuditTrailService::class)->append('closing', 'closing.display_prepared', 'closing_report', actorId: $actor->id, after: ['checksum' => $version, 'status' => $kind]);

            return $value;
        } catch (\Throwable $e) {
            if ($e instanceof DomainException && $e->getMessage() === 'QUEUE_LEASE_LOST') {
                throw $e;
            }
            $code = $e instanceof DomainException && preg_match('/^[A-Z0-9_]{1,80}$/D', $e->getMessage()) ? $e->getMessage() : 'CLOSING_PREPARATION_FAILED';
            $failed = ['version' => $version, 'status' => 'FAILED', 'value' => null, 'verified_at' => time(), 'code' => $code];
            $cache->put($key, Crypt::encryptString(json_encode($failed)), 60);
            app(AuditTrailService::class)->append('closing', 'closing.display_failed', 'closing_report', actorId: $actor->id, after: ['checksum' => $version, 'reason_code' => $code]);

            return $failed;
        } finally {
            $lock->release();
        }
    }

    private function calculate(array $input, array $scope, string $kind, array $filter): array
    {
        $scope['companies'] = Company::whereIn('id', $scope['ids'])->orderBy('company_code')->get(['id', 'company_code', 'company_name']);
        $data = app(ClosingSource::class)->load($scope, $input['start'], $input['end'], $input['currency'], $input['tab']);
        if ($kind === 'journal') {
            $rows = [];
            foreach ($data['members'] as $m) {
                if ($m['source']->id !== (int) $filter['journal_source']) {
                    continue;
                }
                foreach (app(ClosingSource::class)->lines($m, $input['end']) as $line) {
                    if ($line['journal'] !== $filter['journal']) {
                        continue;
                    }unset($line['cash_assignments']);
                    $rows[] = $line + ['account_name' => $m['accounts'][$line['code']]['name'] ?? ''];
                }
            }
            if (! $rows) {
                throw new DomainException('CLOSING_JOURNAL_UNAVAILABLE');
            }

            return ['rows' => $rows, 'read_only' => true];
        }
        $report = app(ClosingReport::class)->build($data, $input);

        return $kind === 'detail' ? app(ClosingDetail::class)->page($data, $report, $input, $filter) : $report;
    }
}
