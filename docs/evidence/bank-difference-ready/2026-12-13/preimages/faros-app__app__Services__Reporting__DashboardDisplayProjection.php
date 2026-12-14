<?php

namespace App\Services\Reporting;

use App\Models\User;
use App\Services\{AccessControl, AuditTrailService};
use App\Services\Reconciliation\DashboardDocumentPortfolio;
use App\Support\OperationalDashboard;
use DomainException;
use Illuminate\Support\Facades\{Cache, Crypt, DB};

/** Encrypted, version-bound display prepared by the existing reconciliation worker. */
class DashboardDisplayProjection
{
    public function read(string $kind, User $actor, array $input, bool $prepare = false): array
    {
        if (!in_array($kind, ['portfolio', 'financial', 'bank_consolidation'], true)) { throw new DomainException('DASHBOARD_DISPLAY_KIND'); }
        $input['company_ids']=array_map('intval',$input['company_ids']);sort($input['company_ids']);
        foreach(['source_id','sla_hours'] as $field){if(isset($input[$field]))$input[$field]=(int)$input[$field];}
        $this->authorize($kind, $actor, $input);
        return DB::transaction(function () use ($kind, $actor, $input, $prepare) {
            $access = app(AccessControl::class);
            $rights = [];
            foreach (['reports.view', 'bank.match.view', 'bank.statement.view', 'ar.view', 'ap.view', 'working_capital.view', 'testing.workflow.single_actor'] as $right) { $rights[$right] = $access->companyIds($actor, $right); }
            $scope = app(\App\Services\Reconciliation\MatchingEvidence::class)->hash([$kind, app()->environment(), config('database.connections.mysql.host'), config('database.connections.mysql.port'), config('database.connections.mysql.database'),
                $actor->id, $input, $rights, now('Asia/Jakarta')->toDateString(), config('v2'), config('sap.local_currencies'), config('weekly_workspace'), config('parsing'), config('intake'),
                app(DashboardDisplayVersion::class)->read($kind === 'bank_consolidation' ? 'financial' : $kind, $input)]);
            $key = 'faros:dashboard:display:'.$scope;
            $cache = Cache::store('file');
            if ($cached = $this->cached($key, $scope)) {
                if ($kind === 'financial' && $cached['status'] === 'READY') { app(ManagementReports::class)->scope($actor, $cached['data']['analysis']['access_company_ids']); }
                return $cached;
            }
            if (!$prepare && ($kind === 'bank_consolidation' || config('v2.dashboard_async_display'))) {
                if (config('queue.default') === 'sync') { return ['status' => 'WORKER_REQUIRED', 'data' => null, 'prepared_at' => null]; }
                \App\Jobs\WarmDashboardDisplay::dispatch($actor->id, $kind, $input, $scope)->onQueue(config('v2.batch_queue', 'reconciliation_batches'))->afterCommit();
                return ['status' => 'PREPARING', 'data' => null, 'prepared_at' => null];
            }
            $lock = $cache->lock($key.':build', 480);
            if (!$lock->get()) { return ['status' => 'PREPARING', 'data' => null, 'prepared_at' => null]; }
            try {
                if ($old = $this->cached($key, $scope)) { return $old; }
                if ($kind === 'bank_consolidation') {
                    $data = app(BankBalanceConsolidation::class)->build($actor, $input);
                } elseif ($kind === 'portfolio') {
                    $data = app(DashboardDocumentPortfolio::class)->read($actor, $input, true);
                } else {
                    $analysis = app(ManagementReports::class)->calculate($actor, $input);
                    $data = ['analysis' => $analysis, 'dashboard' => app(OperationalDashboard::class)->build($actor, $analysis, $input, true)];
                    // AR/AP may still be preparing independently. Do not freeze a
                    // temporary empty panel into the completed financial display.
                    foreach ($data['dashboard']['document_portfolio'] ?? [] as $portfolio) {
                        if (in_array('DISPLAY_PREPARING', $portfolio['issues'] ?? [], true)) { throw new DomainException('DASHBOARD_PORTFOLIO_PREPARING'); }
                    }
                }
                $value = ['scope' => $scope, 'status' => 'READY', 'data' => $data, 'prepared_at' => gmdate('c'), 'verified_at' => time()];
                $json = json_encode($value, JSON_THROW_ON_ERROR);
                if (strlen($json) > 8 * 1024 * 1024) { throw new DomainException('DASHBOARD_DISPLAY_SIZE'); }
                $cache->put($key, Crypt::encryptString($json), $kind === 'bank_consolidation' && !empty($data['pending']) ? 15 : 900);
                app(AuditTrailService::class)->append('reports', 'reports.dashboard_display_prepared', 'dashboard', actorId: $actor->id,
                    after: ['environment' => $input['environment'], 'checksum' => $scope, 'status' => $kind]);
                return $value;
            } catch (\Throwable $e) {
                if (!($e instanceof DomainException && $e->getMessage() === 'QUEUE_LEASE_LOST')) {
                    $cache->put($key, Crypt::encryptString(json_encode(['scope'=>$scope,'status'=>'FAILED','data'=>null,'prepared_at'=>null,'verified_at'=>time()], JSON_THROW_ON_ERROR)), 60);
                }
                throw $e;
            } finally { $lock->release(); }
        });
    }

    private function authorize(string $kind, User $actor, array $input): void
    {
        if ($kind === 'bank_consolidation') { app(BankBalanceConsolidation::class)->authorize($actor, $input); return; }
        if ($kind === 'financial') { app(ManagementReports::class)->scope($actor, $input['company_ids']); return; }
        foreach ($input['company_ids'] as $id) {
            foreach (['ar', 'ap'] as $module) {
                if (config('v2.'.$module.'_workspace')) { app(AccessControl::class)->authorize($actor, $module.'.view', (int) $id); }
            }
        }
    }

    private function cached(string $key, string $scope): ?array
    {
        $raw = Cache::store('file')->get($key);
        if (!is_string($raw) || strlen($raw) > 16 * 1024 * 1024) { return null; }
        try { $value = json_decode(Crypt::decryptString($raw), true, flags: JSON_THROW_ON_ERROR); }
        catch (\Illuminate\Contracts\Encryption\DecryptException|\JsonException) { return null; }
        if (($value['scope'] ?? null) !== $scope || !in_array($value['status'] ?? null, ['READY','FAILED'], true) || !is_int($value['verified_at'] ?? null)
            || $value['verified_at'] > time() || $value['verified_at'] < time() - (($value['status']??null)==='FAILED'?60:900)
            || (($value['status']??null)==='READY'&&!is_array($value['data']??null))) { return null; }
        return $value;
    }
}
