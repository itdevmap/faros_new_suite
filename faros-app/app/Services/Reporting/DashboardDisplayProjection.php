<?php

namespace App\Services\Reporting;

use App\Models\User;
use App\Services\{AccessControl, AuditTrailService, ManagedWorkerSupervisor};
use App\Services\Reconciliation\DashboardDocumentPortfolio;
use App\Support\OperationalDashboard;
use DomainException;
use Illuminate\Support\Facades\{Cache, Crypt, DB};

/** Encrypted, version-bound display prepared by the existing reconciliation worker. */
class DashboardDisplayProjection
{
    public function read(string $kind, User $actor, array $input, bool $prepare = false, ?string $expectedScope = null): array
    {
        if (!in_array($kind, ['portfolio', 'financial', 'bank_consolidation','components'], true)) { throw new DomainException('DASHBOARD_DISPLAY_KIND'); }
        $input['company_ids']=array_map('intval',$input['company_ids']);sort($input['company_ids']);
        foreach(['source_id','sla_hours'] as $field){if(isset($input[$field]))$input[$field]=(int)$input[$field];}
        $this->authorize($kind, $actor, $input);
        if($prepare&&in_array($kind,['financial','components'],true)&&($kind==='components'||config('v2.ar_workspace')||config('v2.ap_workspace'))){
            // Commit the native component-view audit before the expensive cash
            // report transaction. Otherwise its global audit lock blocks pages.
            $component=DB::transaction(function()use($kind,$actor,$input,$expectedScope){
                $scope=$this->scope($kind,$actor,$input);
                if($expectedScope!==null&&!hash_equals($scope,$expectedScope)){
                    app(AuditTrailService::class)->append('reports','reports.dashboard_display_superseded','dashboard',after:['status'=>'financial','reason_code'=>'DASHBOARD_DISPLAY_SUPERSEDED','entity_ids'=>['requested_by'=>$actor->id]]);
                    return ['status'=>'SUPERSEDED','data'=>null,'prepared_at'=>null];
                }
                $portfolios=app(DashboardDocumentPortfolio::class)->read($actor,$input,true);
                $view=app(OperationalDashboard::class);$pending=false;
                foreach($portfolios as $p)$pending=$pending||in_array('ANALYSIS_PENDING',$p['issues']??[],true);
                $partial=['scope'=>$this->scope($kind,$actor,$input),'status'=>'READY',
                    'data'=>['analysis'=>null,'dashboard'=>$view->withDocumentPortfolio($view->present(null,$input),$portfolios)],
                    'prepared_at'=>gmdate('c'),'verified_at'=>time(),'pending_documents'=>$pending,'partial'=>true];
                $this->storeComponents($actor,$input,$partial);
                if($kind==='components')return array_replace($partial,['status'=>$pending?'PREPARING':'READY']);
                if(!$pending)return null;
                $key='faros:dashboard:display:'.$partial['scope'];$json=json_encode($partial,JSON_THROW_ON_ERROR);
                if(strlen($json)>8*1024*1024)throw new DomainException('DASHBOARD_DISPLAY_SIZE');
                Cache::store('file')->put($key,Crypt::encryptString($json),900);
                Cache::store('file')->put($key.':last-verified',Crypt::encryptString($json),86400);
                return array_replace($partial,['status'=>'PREPARING']);
            },3);
            if($component!==null)return $component;
        }
        return DB::transaction(function () use ($kind, $actor, $input, $prepare, $expectedScope) {
            $scope=$this->scope($kind,$actor,$input);
            if ($expectedScope !== null && !hash_equals($scope, $expectedScope)) {
                app(AuditTrailService::class)->append('reports','reports.dashboard_display_superseded','dashboard',after:['status'=>$kind,'reason_code'=>'DASHBOARD_DISPLAY_SUPERSEDED','entity_ids'=>['requested_by'=>$actor->id]]);
                return ['status'=>'SUPERSEDED','data'=>null,'prepared_at'=>null];
            }
            $key = 'faros:dashboard:display:'.$scope;
            $cache = Cache::store('file');
            if ($cached = $this->cached($key, $scope)) {
                if (!$prepare && in_array($kind, ['financial','bank_consolidation'], true) && $cached['status'] === 'FAILED'
                    && ($last = $this->lastVerifiedDisplay($actor, $key, $scope,$input['company_ids'],$kind))) {
                    return $last + ['refresh_error' => true];
                }
                if (!$prepare && $kind === 'financial' && $cached['status'] === 'FAILED'
                    && ($partial = $this->componentDisplay($actor, $input, fullPending:false))) {
                    return $partial + ['refresh_error' => true];
                }
                if ($kind === 'financial' && $cached['status'] === 'READY') { app(ManagementReports::class)->scope($actor, $cached['data']['analysis']['access_company_ids']??$input['company_ids']); }
                if ($kind === 'financial' && !empty($cached['pending_documents'])) {
                    $cached['status']='PREPARING';app(\App\Services\Reconciliation\DashboardRuntime::class)->ensure();
                    app(\App\Services\Reconciliation\DisplayRuntime::class)->ensure();
                }
                return $cached;
            }
            if (!$prepare && ($kind === 'bank_consolidation' || config('v2.dashboard_async_display'))) {
                if (config('queue.default') === 'sync') { return ['status' => 'WORKER_REQUIRED', 'data' => null, 'prepared_at' => null]; }
                \App\Jobs\WarmDashboardDisplay::dispatch($actor->id, $kind, $input, $scope)->onQueue($kind==='components'?config('v2.display_queue','reconciliation_display'):config('v2.dashboard_queue', 'reconciliation_dashboard'))->afterCommit();
                app($kind==='components'?\App\Services\Reconciliation\DisplayRuntime::class:\App\Services\Reconciliation\DashboardRuntime::class)->ensure();
                if ($kind === 'bank_consolidation') {
                    return $this->pendingConsolidation($actor, $input, $key, $scope);
                }
                if ($kind === 'financial' && ($last = $this->lastVerifiedDisplay($actor, $key, $scope,$input['company_ids'],$kind))) {
                    return $last;
                }
                if ($kind === 'financial' && ($partial = $this->componentDisplay($actor, $input))) { return $partial; }
                if($kind==='financial'&&(config('v2.ar_workspace')||config('v2.ap_workspace'))){
                    \App\Jobs\WarmDashboardDisplay::dispatch($actor->id,'components',$input,$this->scope('components',$actor,$input))
                        ->onQueue(config('v2.display_queue','reconciliation_display'))->afterCommit();
                    app(\App\Services\Reconciliation\DisplayRuntime::class)->ensure();
                }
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
                $pendingDocuments=false;
                if($kind==='financial')foreach($data['dashboard']['document_portfolio']??[] as $portfolio){
                    $pendingDocuments=$pendingDocuments||in_array('ANALYSIS_PENDING',$portfolio['issues']??[],true);
                }
                $value = ['scope' => $scope, 'status' => 'READY', 'data' => $data, 'prepared_at' => gmdate('c'), 'verified_at' => time(), 'pending_documents'=>$pendingDocuments];
                $json = json_encode($value, JSON_THROW_ON_ERROR);
                if (strlen($json) > 8 * 1024 * 1024) { throw new DomainException('DASHBOARD_DISPLAY_SIZE'); }
                $cache->put($key, Crypt::encryptString($json), $kind === 'bank_consolidation' && !empty($data['pending']) ? 15 : 900);
                if (($kind === 'financial' && !$pendingDocuments) || $kind === 'bank_consolidation') {
                    $cache->put($key.':last-verified', Crypt::encryptString($json), 86400);
                }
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

    private function pendingConsolidation(User $actor, array $input, string $key, string $scope): array
    {
        $waitingMemory = app(ManagedWorkerSupervisor::class)->state('dashboard')['state'] === 'waiting_memory';
        $status = $waitingMemory ? 'WAITING_MEMORY' : 'PREPARING';
        if ($last = $this->lastVerifiedDisplay($actor, $key, $scope, $input['company_ids'], 'bank_consolidation')) {
            return $waitingMemory ? array_replace($last, ['status' => $status]) : $last;
        }

        $previewKey = $key.':bank-only';
        $cache = Cache::store('file');
        if ($preview = $this->cached($previewKey, $scope)) {
            return array_replace($preview, ['status' => $status]);
        }
        if ($waitingMemory && ($lock = $cache->lock('faros:consolidation:bank-only:build', 30))->get()) {
            try {
                $data = app(BankBalanceConsolidation::class)->build($actor, $input, bankOnly: true);
                $preview = ['scope' => $scope, 'status' => 'READY', 'data' => $data, 'prepared_at' => gmdate('c'), 'verified_at' => time()];
                $cache->put($previewKey, Crypt::encryptString(json_encode($preview, JSON_THROW_ON_ERROR)), 300);
                return array_replace($preview, ['status' => $status]);
            } catch (DomainException $e) {
                // A larger or non-verifiable scope stays queued for the full worker.
                $cache->put($previewKey, Crypt::encryptString(json_encode([
                    'scope'=>$scope,'status'=>'FAILED','data'=>null,'prepared_at'=>null,'verified_at'=>time(),
                ], JSON_THROW_ON_ERROR)), 60);
            } finally {
                $lock->release();
            }
        }

        return ['status' => $status, 'data' => null, 'prepared_at' => null];
    }

    private function scope(string $kind,User $actor,array $input):string
    {
            $access = app(AccessControl::class);
            $rights = [];
            foreach (['reports.view', 'bank.match.view', 'bank.statement.view', 'ar.view', 'ap.view', 'working_capital.view', 'testing.workflow.single_actor'] as $right) { $rights[$right] = $access->companyIds($actor, $right); }
            return app(\App\Services\Reconciliation\MatchingEvidence::class)->hash([$kind, app()->environment(), config('database.connections.mysql.host'), config('database.connections.mysql.port'), config('database.connections.mysql.database'),
                $actor->id, $input, $rights, in_array($kind,['portfolio','components'],true)?$input['cutoff']:now('Asia/Jakarta')->toDateString(), config('v2'), config('sap.local_currencies'), config('weekly_workspace'), config('parsing'), config('intake'),
                app(DashboardDisplayVersion::class)->read($kind==='components'?'portfolio':$kind, $input)]);
    }

    private function storeComponents(User $actor,array $input,array $value):void
    {
        $value['scope']=$this->scope('portfolio',$actor,$input);
        $json=json_encode($value,JSON_THROW_ON_ERROR);
        if(strlen($json)>8*1024*1024)throw new DomainException('DASHBOARD_DISPLAY_SIZE');
        Cache::store('file')->put('faros:dashboard:components:'.$value['scope'],Crypt::encryptString($json),86400);
    }

    private function componentDisplay(User $actor,array $input,bool $fullPending=true):?array
    {
        $scope=$this->scope('portfolio',$actor,$input);
        $value=$this->cached('faros:dashboard:components:'.$scope,$scope,lastVerified:true);
        if(!$value||empty($value['partial'])||($value['data']['analysis']??null)!==null)return null;
        if($value['verified_at']<time()-900){
            if(Cache::store('file')->add('faros:dashboard:component-refresh:'.$scope,true,60)){
                \App\Jobs\WarmDashboardDisplay::dispatch($actor->id,'components',$input,$this->scope('components',$actor,$input))
                    ->onQueue(config('v2.display_queue','reconciliation_display'))->afterCommit();
                app(\App\Services\Reconciliation\DisplayRuntime::class)->ensure();
            }
            return array_replace($value,['status'=>'REFRESHING']);
        }
        // Financial scope was authorized by read(); native scope additionally
        // binds permissions, publication, source, code and signed index results.
        return array_replace($value,['status'=>$fullPending||!empty($value['pending_documents'])?'PREPARING':'READY']);
    }

    private function authorize(string $kind, User $actor, array $input): void
    {
        if ($kind === 'bank_consolidation') { app(BankBalanceConsolidation::class)->authorize($actor, $input); return; }
        if (in_array($kind,['financial','components'],true)) { app(ManagementReports::class)->scope($actor, $input['company_ids']); return; }
        foreach ($input['company_ids'] as $id) {
            foreach (['ar', 'ap'] as $module) {
                if (config('v2.'.$module.'_workspace')) { app(AccessControl::class)->authorize($actor, $module.'.view', (int) $id); }
            }
        }
    }

    private function lastVerifiedDisplay(User $actor, string $key, string $scope,array $companies,string $kind='financial'): ?array
    {
        if (!$last = $this->cached($key.':last-verified', $scope, lastVerified: true)) { return null; }
        // read() already reauthorizes the current consolidation scope. Its
        // prepared display may contain provisional balances, never proof upgrades.
        if($kind==='financial')app(ManagementReports::class)->scope($actor, $last['data']['analysis']['access_company_ids']??$companies);
        return array_replace($last, ['status' => 'REFRESHING']);
    }

    private function cached(string $key, string $scope, bool $lastVerified = false): ?array
    {
        $raw = Cache::store('file')->get($key);
        if (!is_string($raw) || strlen($raw) > 16 * 1024 * 1024) { return null; }
        try { $value = json_decode(Crypt::decryptString($raw), true, flags: JSON_THROW_ON_ERROR); }
        catch (\Illuminate\Contracts\Encryption\DecryptException|\JsonException) { return null; }
        if ($lastVerified && ($value['status'] ?? null) !== 'READY') { return null; }
        if (($value['scope'] ?? null) !== $scope || !in_array($value['status'] ?? null, ['READY','FAILED'], true) || !is_int($value['verified_at'] ?? null)
            || $value['verified_at'] > time() || $value['verified_at'] < time() - ($lastVerified?86400:(($value['status']??null)==='FAILED'?60:900))
            || (($value['status']??null)==='READY'&&!is_array($value['data']??null))) { return null; }
        return $value;
    }
}
