<?php

namespace App\Services\Reporting;

use App\Models\User;
use App\Services\AuditTrailService;

use DomainException;
use Illuminate\Support\Facades\{Cache, Crypt, DB};

/** Encrypted, version-bound display prepared by the existing reconciliation worker. */
class ReportDisplayProjection
{
    public function read(string $kind, User $actor, array $input, bool $prepare = false): array
    {
        $input = app(ReportCenter::class)->parameters($actor, $kind, $input);
        ksort($input);
        return DB::transaction(function () use ($kind, $actor, $input, $prepare) {
            $registry = app(ReportRegistry::class);
            $scope = app(\App\Services\Reconciliation\MatchingEvidence::class)->hash([$kind, app()->environment(), config('database.connections.mysql.host'), config('database.connections.mysql.port'), config('database.connections.mysql.database'),
                $actor->id, $input, $registry->companyIds($actor, $kind), now('Asia/Jakarta')->toDateString(), config('v2'), config('sap.local_currencies'), config('weekly_workspace'), config('parsing'), config('intake'),
                app(DashboardDisplayVersion::class)->read('financial', $input)]);
            $key = 'faros:report:display:'.$scope;
            $cache = Cache::store('file');
            if ($cached = $this->cached($key, $scope)) {
                if ($cached['status'] === 'READY') { $registry->authorize($actor, $kind, $cached['data']['access_company_ids']); }
                return $cached;
            }
            if (!$prepare && config('v2.report_async_display')) {
                if (config('queue.default') === 'sync') { return ['status' => 'WORKER_REQUIRED', 'data' => null, 'prepared_at' => null]; }
                \App\Jobs\WarmReportDisplay::dispatch($actor->id, $kind, $input, $scope)->onQueue(config('v2.batch_queue', 'reconciliation_batches'))->afterCommit();
                return ['status' => 'PREPARING', 'data' => null, 'prepared_at' => null];
            }
            $lock = $cache->lock($key.':build', 480);
            if (!$lock->get()) { return ['status' => 'PREPARING', 'data' => null, 'prepared_at' => null]; }
            try {
                if ($old = $this->cached($key, $scope)) {
                    if ($old['status'] === 'READY') { $registry->authorize($actor, $kind, $old['data']['access_company_ids']); }
                    return $old;
                }
                $data = app(ReportCenter::class)->calculate($actor, $kind, $input);
                $registry->authorize($actor, $kind, $data['access_company_ids']);
                $value = ['scope' => $scope, 'status' => 'READY', 'data' => $data, 'prepared_at' => gmdate('c'), 'verified_at' => time()];
                $json = json_encode($value, JSON_THROW_ON_ERROR);
                if (strlen($json) > 8 * 1024 * 1024) { throw new DomainException('REPORT_DISPLAY_SIZE'); }
                $cache->put($key, Crypt::encryptString($json), 900);
                app(AuditTrailService::class)->append('reports', 'report_center.display_prepared', 'report_workspace', actorId: $actor->id,
                    after: ['environment' => $input['environment'], 'checksum' => $scope, 'status' => $kind]);
                return $value;
            } catch (\Throwable $e) {
                if (!($e instanceof DomainException && $e->getMessage() === 'QUEUE_LEASE_LOST')) {
                    $reason = $e instanceof DomainException && in_array($e->getMessage(), ['REPORT_DISPLAY_SIZE', 'RECON_SNAPSHOT_MEMORY_BUDGET', 'BANK_DISPLAY_PREPARATION_TIMEOUT'], true)
                        ? $e->getMessage() : 'REPORT_DISPLAY_PREPARATION_FAILED';
                    $cache->put($key, Crypt::encryptString(json_encode(['scope'=>$scope,'status'=>'FAILED','data'=>null,'prepared_at'=>null,'verified_at'=>time(),'reason_code'=>$reason], JSON_THROW_ON_ERROR)), 60);
                }
                throw $e;
            } finally { $lock->release(); }
        }) + ['parameters' => $input];
    }

    private function cached(string $key, string $scope): ?array
    {
        $raw = Cache::store('file')->get($key);
        if (!is_string($raw) || strlen($raw) > 16 * 1024 * 1024) { return null; }
        try { $value = json_decode(Crypt::decryptString($raw), true, flags: JSON_THROW_ON_ERROR); }
        catch (\Illuminate\Contracts\Encryption\DecryptException|\JsonException) { return null; }
        if (($value['scope'] ?? null) !== $scope || !in_array($value['status'] ?? null, ['READY','FAILED'], true) || !is_int($value['verified_at'] ?? null)
            || $value['verified_at'] > time() || $value['verified_at'] < time() - (($value['status']??null)==='FAILED'?60:900)
            || (($value['status']??null)==='READY'&&(!is_array($value['data']??null)||!is_array($value['data']['access_company_ids']??null)||($value['data']['version']??null)!=='MGMTCR1'))) { return null; }
        return $value;
    }
}
