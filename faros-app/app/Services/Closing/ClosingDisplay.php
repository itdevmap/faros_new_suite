<?php

namespace App\Services\Closing;

use App\Jobs\WarmClosingDisplay;
use App\Models\Company;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\BankDisplayReadScope;
use App\Services\Reconciliation\ClosingRuntime;
use App\Services\Reporting\DashboardVersionGuards;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Disposable encrypted display, never SAP evidence or financial approval. */
class ClosingDisplay
{
    // Report lifetime matches the prepared CF projection. This never caches
    // permissions or source identity: fresh exact versions precede every read.
    private const REPORT_TTL = 14400;

    private static ?\Closure $preparation = null;

    /** Cooperative read boundary; no queue deletion or worker termination. */
    public static function checkpoint(): void
    {
        if (self::$preparation !== null) { (self::$preparation)(); }
    }

    protected function ticks(): float
    {
        return hrtime(true) / 1000000000;
    }

    public function version(User $actor, array $input, array $scope, string $kind, array $filter): string
    {
        return $this->versions($actor, $input, $scope, $kind, $filter)['version'];
    }

    private function versions(User $actor, array $input, array $scope, string $kind, array $filter): array
    {
        $input = $this->canonicalInput($input);
        app(ClosingAccess::class)->authorize($actor, $input['tab'], $scope['ids'], $kind !== 'report');
        // One exact actor/source/period series covers every COA choice and chart mode.
        // Detail retains its selection binding because target validation uses it.
        $reportInput = $input['tab'] === 'coa-trend' ? array_replace($input, ['coa' => [], 'trend_mode' => 'consolidated']) : $input;
        $reportVersion = DB::transaction(fn () => $this->versionRead($actor, $reportInput, $scope, 'report', []));

        return ['report' => $reportVersion, 'version' => $kind === 'report' ? $reportVersion : hash('sha256', json_encode([$reportVersion, $kind, $filter, $input['tab'] === 'coa-trend' ? $input['coa'] : null], JSON_THROW_ON_ERROR))];
    }

    private function versionRead(User $actor, array $input, array $scope, string $kind, array $filter): string
    {
        $movementFloor = $input['tab'] === 'profit-loss' ? \Carbon\CarbonImmutable::parse($input['start'])->subMonthNoOverflow()->startOfMonth()->toDateString() : null;
        $sources = SapDataSource::whereIn('company_id', $scope['ids'])->where('environment', $scope['environment'])
            ->when($scope['source_id'], fn ($q, $id) => $q->whereKey($id))->orderBy('id')->get(['id', 'company_id', 'environment', 'company_db', 'version', 'is_active']);
        $ids = $sources->pluck('id')->all();
        $automatic = Schema::hasTable('closing_automatic_sources')
            ? DB::table('closing_automatic_sources')->whereIn('sap_data_source_id', $ids)->orderBy('sap_data_source_id')
                ->get(['sap_data_source_id', 'company_id', 'source_version', 'environment', 'company_db', 'enabled'])->toArray() : [];
        $automaticIds = array_column(array_filter($automatic, fn ($r) => (bool) $r->enabled && $sources->contains(fn ($s) => $s->id === $r->sap_data_source_id && $s->version === $r->source_version)), 'sap_data_source_id');
        $runs = DB::table('sap_sync_runs')->whereIn('sap_data_source_id', $ids)->orderBy('id')->get()
            ->filter(fn ($r) => ! in_array($r->sap_data_source_id, $automaticIds, true) || $r->status === 'completed' && $r->period_start <= $input['end'] && ($movementFloor === null || $r->period_end >= $movementFloor))
            ->map(fn ($r) => in_array($r->sap_data_source_id, $automaticIds, true)
                ? array_diff_key((array) $r, array_flip(['fetched_count', 'started_at', 'completed_at', 'updated_at'])) : (array) $r)->values()->all();
        $automaticFacts = Schema::hasTable('closing_automatic_facts')
            ? DB::table('closing_automatic_facts')->whereIn('sap_data_source_id', $ids)->orderBy('id')->get(['id', 'source_version', 'content_hash', 'collected_at'])->toArray() : [];
        $snapshots = DB::table('sap_snapshots')->whereIn('sap_data_source_id', $ids)->orderBy('id')->get()
            ->filter(fn ($s) => ! in_array($s->sap_data_source_id, $automaticIds, true) || $s->period_start <= $input['end'] && ($movementFloor === null || $s->period_end >= $movementFloor))->values();
        $parts = ['runtime' => [app()->environment(), config('database.connections.mysql.host'), config('database.connections.mysql.port'), config('database.connections.mysql.database')],
            'actor' => $actor->id, 'input' => $input, 'scope' => ['ids' => $scope['ids'], 'source_id' => $scope['source_id'], 'environment' => $scope['environment']], 'kind' => $kind, 'filter' => $filter, 'automatic_facts' => $automaticFacts,
            'rights' => app(AccessControl::class)->permissionCodes($actor), 'profiles' => config('closing'), 'currencies' => config('sap.local_currencies'),
            'companies' => Company::whereIn('id', $scope['ids'])->orderBy('id')->get(['id', 'company_code', 'company_name', 'is_active'])->toArray(),
            'sources' => $sources->toArray(), 'snapshots' => $snapshots->toArray(),
            'runs' => $runs,
            'proofs' => DB::table('audit_events')->whereIn('entity_id', $snapshots->pluck('id'))->whereIn('action', ['sync.completed', 'sync.coverage'])->orderBy('sequence')->get()->toArray()];
        if (app(DashboardVersionGuards::class)->read()['sap']) {
            // Same installed immutable-source / storage-transition contract as existing Dashboard.
            $legacyIds = array_values(array_diff($ids, $automaticIds));
            $parts['generation'] = DB::table('evidence_read_generations')->whereIn('sap_data_source_id', $legacyIds)->where('module', 'sap')->max('id');
            if ($automaticIds) {
                $fence = app(ClosingReadGeneration::class)->read($automaticIds, $snapshots->filter(fn ($s) => in_array($s->sap_data_source_id, $automaticIds, true))->pluck('id')->all());
                if ($fence !== null) {
                    $parts['automatic_storage'] = $fence;
                } else {
                // Every normal row INSERT increments both counts; source storage
                // UPDATEs increment generations, DELETEs reduce rows. Future
                // monthly inserts cannot cancel this monotonic mutation fence.
                $generations = DB::table('evidence_read_generations')->whereIn('sap_data_source_id', $automaticIds)->where('module', 'sap')->count();
                // Read exact parent-bound counts once. Separate all/relevant
                // scans made every detail poll traverse the same history twice.
                $groups = DB::table('sap_snapshot_rows as r')->join('sap_snapshots as p', 'p.id', '=', 'r.sap_snapshot_id')
                    ->whereIn('p.sap_data_source_id', $automaticIds)->groupBy('r.sap_snapshot_id')
                    ->selectRaw('r.sap_snapshot_id, COUNT(*) AS rows_count, MAX(r.id) AS last_id')->get();
                $relevant = array_fill_keys($snapshots->filter(fn ($s) => in_array($s->sap_data_source_id, $automaticIds, true))->pluck('id')->all(), true);
                $rows = 0; $stats = ['rows_count' => 0, 'last_id' => null];
                foreach ($groups as $group) {
                    $rows += (int) $group->rows_count;
                    if (isset($relevant[$group->sap_snapshot_id])) {
                        $stats['rows_count'] += (int) $group->rows_count;
                        $stats['last_id'] = max($stats['last_id'], (int) $group->last_id);
                    }
                }
                $parts['automatic_storage'] = ['mutations' => $generations - $rows, 'relevant_rows' => $stats];
                }
            }
        } else {
            foreach ($snapshots as $s) {
                $parts['payloads'][$s->id] = app(BankDisplayReadScope::class)->fingerprint($s->id);
            }
        }
        foreach (['ClosingAccess', 'ClosingSource', 'ClosingReport', 'ClosingBalanceAnchor', 'ClosingDetail', 'ClosingMath', 'ClosingDisplay', 'ClosingUdf', 'ClosingDefinition', 'ClosingSelection', 'ClosingCashTransfers', 'ClosingFactStore', 'ClosingComposite', 'ClosingCounterpartCashFlow', 'ClosingCashFlowAliases', 'ClosingCashFlowMaster', 'ClosingJournalValidation', 'ClosingDecimal', 'ClosingJournalBalancePolicy'] as $name) {
            $parts['code'][$name] = hash_file('sha256', __DIR__.'/'.$name.'.php');
        }
        $parts['ledger_history'] = hash_file('sha256', __DIR__.'/ClosingLedgerHistory.php');
        $parts['pnl_name_policy'] = hash_file('sha256', __DIR__.'/ClosingPnlNamePolicy.php');
        $parts['pnl_closing_policy'] = hash_file('sha256', __DIR__.'/ClosingPnlClosingPolicy.php');
        $parts['cash_journal_index'] = hash_file('sha256', __DIR__.'/ClosingCashJournalIndex.php');
        $parts['publication_integrity'] = hash_file('sha256', __DIR__.'/ClosingPublicationIntegrity.php');
        $parts['publication_preparation'] = hash_file('sha256', __DIR__.'/ClosingPublicationPreparation.php');
        $parts['preparation_job'] = hash_file('sha256', app_path('Jobs/PrepareClosingPublication.php'));
        $parts['read_generation'] = hash_file('sha256', __DIR__.'/ClosingReadGeneration.php');
        $parts['payload_sizes'] = hash_file('sha256', __DIR__.'/ClosingPayloadSizes.php');
        $parts['trend_accounts'] = hash_file('sha256', __DIR__.'/ClosingTrendAccounts.php');
        $parts['trend_series'] = hash_file('sha256', __DIR__.'/ClosingTrendSeries.php');
        $parts['cash_detail_projection'] = hash_file('sha256', __DIR__.'/ClosingCashDetailProjection.php');
        $parts['reader'] = hash_file('sha256', app_path('Services/Reconciliation/SnapshotEvidence.php'));
        $parts['composite_model'] = hash_file('sha256', app_path('Models/ClosingCompositeSnapshot.php'));
        // Queue/progress checkpoints do not alter already published report data.
        // Enabled/source identity, completed publications, facts and their proofs still do.
        $parts['automatic_state'] = $automatic;
        $parts['facts_proofs'] = DB::table('audit_events')->where('action', 'closing.automatic_facts_published')->whereIn('entity_id', array_map(fn ($v) => $v->id, $automaticFacts))->orderBy('sequence')->get()->toArray();
        $parts['currency_proofs'] = DB::table('audit_events')->where('action', 'source.local_currency_read')
            ->where('entity_type', 'sap_data_source')->whereIn('entity_id', array_map('strval', $ids))->orderBy('sequence')->pluck('id')->all();
        $parts['facts_model'] = hash_file('sha256', app_path('Models/ClosingAutomaticFacts.php'));
        $parts['journal_balance_rules'] = $sources->map(fn ($source) => app(ClosingJournalBalancePolicy::class)->forSource($source))->all();
        $parts['cash_flow_account_aliases'] = $sources->map(fn ($source) => app(ClosingCashFlowAliases::class)->forSource($source))->all();
        $parts['cash_flow_masters'] = $sources->map(fn ($source) => app(ClosingCashFlowMaster::class)->stored($source)['checksum'] ?? null)->all();

        return hash('sha256', json_encode($parts, JSON_THROW_ON_ERROR));
    }

    private function pendingKey(User $actor, array $input, array $scope): string
    {
        return 'faros:closing:pending:'.hash('sha256', json_encode([$actor->id, $this->canonicalInput($input),
            array_intersect_key($scope, array_flip(['ids', 'environment', 'source_id'])),
            [app()->environment(), config('database.connections.mysql.host'), config('database.connections.mysql.port'), config('database.connections.mysql.database')]], JSON_THROW_ON_ERROR));
    }

    protected function rememberPending(User $actor, array $input, array $scope, string $version): void
    {
        $key = $this->pendingKey($actor, $input, $scope);
        Cache::store('file')->put($key, Crypt::encryptString(json_encode(['key' => $key, 'version' => $version, 'at' => time()], JSON_THROW_ON_ERROR)), 60);
    }

    /** Scheduling hints only. READY/FAILED responses still require the full fresh read. */
    public function poll(User $actor, array $input, array $scope): array
    {
        app(ClosingAccess::class)->authorize($actor, $input['tab'], $scope['ids']);
        $key = $this->pendingKey($actor, $input, $scope);
        $cache = Cache::store('file');
        $raw = $cache->get($key);
        if (is_string($raw)) {
            try {
                $hint = json_decode(Crypt::decryptString($raw), true, flags: JSON_THROW_ON_ERROR);
                if (($hint['key'] ?? null) === $key && ($hint['at'] ?? 0) <= time() && ($hint['at'] ?? 0) >= time() - 60
                    && preg_match('/^[a-f0-9]{64}$/D', $hint['version'] ?? '')) {
                    $displayKey = 'faros:closing:display:'.$hint['version'];
                    if (! $cache->has($displayKey)) {
                        return ['status' => 'PREPARING', 'value' => null] + $this->progress($displayKey);
                    }
                }
            } catch (DecryptException|\JsonException) {
                // Disposable hint corruption never bypasses a fresh source read.
            }
        }

        return $this->read($actor, $input, $scope);
    }

    public function read(User $actor, array $input, array $scope, string $kind = 'report', array $filter = [], bool $prepare = false, ?string $expected = null): array
    {
        $input = $this->canonicalInput($input);
        app(ClosingAccess::class)->authorize($actor, $input['tab'], $scope['ids'], $kind !== 'report');
        if (! config('closing.async_display')) {
            return $this->present(['status' => 'READY', 'value' => $this->calculate($input, $scope, $kind, $filter)], $input, $kind);
        }
        // Source preparation is advisory, independently authenticated work. Do
        // not scan the entire report's generation history after every small
        // preparation batch. No financial value can leave this pending path.
        if ($prepare && $expected !== null && config('closing.publication_preparation', true)) {
            try {
                $progress = $this->preparePublications($actor, $input, $scope, $kind, $filter, $expected);
                if ($progress !== null) {
                    Cache::store('file')->put('faros:closing:display:'.$expected.':progress', Crypt::encryptString(json_encode($progress, JSON_THROW_ON_ERROR)), 900);

                    return ['status' => 'PREPARING', 'value' => null] + $progress;
                }
            } catch (\Throwable $error) {
                if ($error instanceof DomainException && $error->getMessage() === 'QUEUE_LEASE_LOST') {
                    throw $error;
                }
                // Re-enter the canonical versioned failure path below. An
                // advisory preflight failure must not create an endless wait.
            }
        }
        // Only the short metadata read shares this transaction/memo. No source
        // payload scan, queue preparation or financial calculation is held here.
        [$selection, $versions] = app(BankDisplayReadScope::class)->run(function () use ($actor, $input, $scope, $kind, $filter, $prepare, $expected): array {
            $selection = ! $prepare && $expected === null
                ? app(ClosingSelection::class)->load($scope, $input['start'], $input['end'], $input['currency'], $input['tab']) : null;
            $incomplete = $selection !== null && $selection['issues'] && ($input['tab'] !== 'coa-trend' || ! $selection['members']);

            return [$selection, $incomplete ? null : $this->versions($actor, $input, $scope, $kind, $filter)];
        });
        if ($selection !== null) {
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
        $version = $versions['version'];
        if ($expected !== null && ! hash_equals($expected, $version)) {
            return ['status' => 'SUPERSEDED', 'value' => null];
        }
        $detail = app(ClosingCashDetailProjection::class)->read($versions['report'], $input, $kind, $filter);
        if ($detail !== null) { return ['version' => $version, 'status' => 'READY', 'value' => $detail]; }
        $cache = Cache::store('file');
        $key = 'faros:closing:display:'.$version;
        $raw = $cache->get($key);
        if (is_string($raw)) {
            try {
                $value = json_decode(Crypt::decryptString($raw), true, flags: JSON_THROW_ON_ERROR);
                if (($value['version'] ?? null) === $version && ($value['verified_at'] ?? 0) <= time() && ($value['verified_at'] ?? 0) >= time() - ($kind === 'report' && ($value['status'] ?? null) === 'READY' ? self::REPORT_TTL : 900)) {
                    return $this->present($value, $input, $kind);
                }
            } catch (DecryptException|\JsonException) {
            }
        }
        if (! $prepare) {
            if (config('queue.default') === 'sync') {
                return ['status' => 'WORKER_REQUIRED', 'value' => null];
            }
            WarmClosingDisplay::dispatch($actor->id, $input, array_intersect_key($scope, array_flip(['ids', 'environment', 'source_id'])), $kind, $filter, $version)
                ->onQueue(config('closing.queue', 'closing_display'))->afterCommit();
            app(ClosingRuntime::class)->ensure();
            if ($kind === 'report') {
                $this->rememberPending($actor, $input, $scope, $version);
            }

            return ['status' => 'PREPARING', 'value' => null] + $this->progress($key);
        }
        $lock = new ClosingWorkLock;
        if (! $lock->acquire($key.':build')) {
            return ['status' => 'PREPARING', 'value' => null];
        }
        $previousPreparation = self::$preparation;
        $lastCheck = $this->ticks();
        self::$preparation = function () use ($actor, $input, $scope, $kind, $filter, $version, &$lastCheck): void {
            $now = $this->ticks();
            if ($now - $lastCheck < 30) { return; }
            $lastCheck = $now;
            if (! hash_equals($version, $this->version($actor, $input, $scope, $kind, $filter))) {
                throw new DomainException('CLOSING_DISPLAY_SUPERSEDED');
            }
        };
        try {
            if (config('closing.publication_preparation', true)) {
                $progress = $this->preparePublications($actor, $input, $scope, $kind, $filter, $version);
                if ($progress !== null) {
                    $cache->put($key.':progress', Crypt::encryptString(json_encode($progress, JSON_THROW_ON_ERROR)), 900);

                    return ['status' => 'PREPARING', 'value' => null] + $progress;
                }
            }
            $projection = null;
            $result = $this->calculate($input, $scope, $kind, $filter, $versions['report'], $projection);
            self::checkpoint();
            if (! hash_equals($version, $this->version($actor, $input, $scope, $kind, $filter))) {
                return ['status' => 'SUPERSEDED', 'value' => null];
            }
            if ($projection !== null) { app(ClosingCashDetailProjection::class)->publish($projection); }
            $value = ['version' => $version, 'status' => 'READY', 'value' => $result, 'verified_at' => time()];
            $json = json_encode($value, JSON_THROW_ON_ERROR);
            if (strlen($json) > 8 * 1024 * 1024) {
                throw new DomainException('CLOSING_DISPLAY_SIZE');
            }
            $cache->put($key, Crypt::encryptString($json), $kind === 'report' ? self::REPORT_TTL : 900);
            app(AuditTrailService::class)->append('closing', 'closing.display_prepared', 'closing_report', actorId: $actor->id, after: ['checksum' => $version, 'status' => $kind]);

            return $value;
        } catch (\Throwable $e) {
            if ($e instanceof DomainException && $e->getMessage() === 'CLOSING_DISPLAY_SUPERSEDED') {
                return ['status' => 'SUPERSEDED', 'value' => null];
            }
            if ($e instanceof DomainException && $e->getMessage() === 'QUEUE_LEASE_LOST') {
                throw $e;
            }
            $code = $e instanceof DomainException && preg_match('/^[A-Z0-9_]{1,80}$/D', $e->getMessage()) ? $e->getMessage() : 'CLOSING_PREPARATION_FAILED';
            // Preserve a diagnostic without logging financial bindings, payloads
            // or exception messages containing SQL/credentials.
            \Illuminate\Support\Facades\Log::error('closing.preparation_failed', [
                'reason_code' => $code,
                'exception_class' => $e::class,
                'file' => basename($e->getFile()),
                'line' => $e->getLine(),
                'sqlstate' => $e instanceof \Illuminate\Database\QueryException ? ($e->errorInfo[0] ?? null) : null,
                'driver_code' => $e instanceof \Illuminate\Database\QueryException ? ($e->errorInfo[1] ?? null) : null,
            ]);
            $failed = ['version' => $version, 'status' => 'FAILED', 'value' => null, 'verified_at' => time(), 'code' => $code];
            $cache->put($key, Crypt::encryptString(json_encode($failed)), 60);
            app(AuditTrailService::class)->append('closing', 'closing.display_failed', 'closing_report', actorId: $actor->id, after: ['checksum' => $version, 'reason_code' => $code]);

            return $failed;
        } finally {
            self::$preparation = $previousPreparation;
            $lock->release();
        }
    }

    /** Keep unselected series out of the response; the encrypted cache holds the full catalog. */
    private function present(array $display, array $input, string $kind): array
    {
        if ($input['tab'] !== 'coa-trend' || $kind !== 'report' || ! is_array($display['value'] ?? null)) { return $display; }
        $report = &$display['value'];
        foreach ($input['coa'] as $key) {
            if (! isset($report['catalog'][$key]) && ! $report['issues']) { throw new DomainException('COA_SELECTION_UNAVAILABLE'); }
        }
        $keys = array_fill_keys($input['coa'], true);
        $report['series'] = array_intersect_key($report['series'], $keys);
        foreach ($report['matrix'] as &$row) { $row = array_intersect_key($row, $keys); }
        unset($row);
        return $display;
    }

    private function progress(string $key): array
    {
        $raw = Cache::store('file')->get($key.':progress');
        if (is_string($raw)) {
            try { return json_decode(Crypt::decryptString($raw), true, flags: JSON_THROW_ON_ERROR); }
            catch (DecryptException|\JsonException) { /* Disposable scheduling status. */ }
        }

        return [];
    }

    protected function preparePublications(User $actor, array $input, array $scope, string $kind, array $filter, string $version): ?array
    {
        [$total, $ready, $pending] = app(BankDisplayReadScope::class)->run(function () use ($scope, $input): array {
            $total = $ready = 0; $pending = [];
            $selection = app(ClosingSelection::class)->load($scope, $input['start'], $input['end'], $input['currency'], $input['tab']);
            foreach ($selection['members'] as $member) {
                if (!$member['snapshot'] instanceof \App\Models\ClosingCompositeSnapshot) { continue; }
                foreach (app(ClosingComposite::class)->publications($member['snapshot']) as $publication) {
                    $task = app(ClosingPublicationPreparation::class)->task($publication['snapshot'], $member['source'], $publication['cutoff'], $input['tab'] !== 'profit-loss');
                    $state = app(ClosingPublicationPreparation::class)->state($task); $total++;
                    if ($state['status'] === 'FAILED') { throw new DomainException($state['code'] ?? 'CLOSING_SOURCE_PREPARATION_FAILED'); }
                    if ($state['status'] === 'READY') { $ready++; } else { $pending[$member['source']->id][] = $task; }
                }
            }

            return [$total, $ready, $pending];
        });
        if (!$pending) { return null; }
        // Round robin across selected sources, rather than warming one company's
        // complete history before giving another company a turn.
        $batch = []; $limit = max(1, min(8, (int)config('closing.preparation_batch', 3)));
        while ($pending && count($batch) < $limit) {
            foreach ($pending as $id => &$tasks) {
                $batch[] = array_shift($tasks);
                if (!$tasks) { unset($pending[$id]); }
                if (count($batch) >= $limit) { break; }
            }
            unset($tasks);
        }
        \App\Jobs\PrepareClosingPublication::dispatch($actor->id, ['batch' => $batch], $input, array_intersect_key($scope, array_flip(['ids', 'environment', 'source_id'])), $kind, $filter, $version)
            ->onQueue(config('closing.queue', 'closing_display'))->afterCommit();

        return ['phase' => 'SOURCE_PREPARATION', 'progress' => ['ready' => $ready, 'total' => $total]];
    }

    private function canonicalInput(array $input): array
    {
        if (($input['tab'] ?? null) !== 'coa-trend' && isset($input['end_month'])) {
            $input['start_month'] = $input['end_month'];
        }

        return $input;
    }

    private function calculate(array $input, array $scope, string $kind, array $filter, ?string $reportVersion = null, ?array &$projection = null): array
    {
        $scope['companies'] = Company::whereIn('id', $scope['ids'])->orderBy('company_code')->get(['id', 'company_code', 'company_name']);
        $data = app(ClosingSource::class)->load($scope, $input['start'], $input['end'], $input['currency'], $input['tab']);
        if ($kind === 'journal') {
            $rows = [];
            foreach ($data['members'] as $m) {
                if ($m['source']->id !== (int) $filter['journal_source']) {
                    continue;
                }
                $m = $this->journalMember($m, $filter['journal'], $input['start']);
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
        $reportInput = $input;
        if ($kind === 'report' && $input['tab'] === 'coa-trend') {
            $keys = [];
            foreach ($data['members'] as $member) { foreach ($member['accounts'] as $account) { $keys[$account['key']] = true; } }
            $reportInput['coa'] = array_keys($keys);
        }
        $report = app(ClosingReport::class)->build($data, $reportInput);
        if ($reportVersion !== null && $input['tab'] === 'cash-flow') {
            try { $projection = app(ClosingCashDetailProjection::class)->build($data, $report, $input, $reportVersion); }
            catch (DomainException $e) {
                // A bounded display optimisation cannot make a valid report
                // unavailable. Oversized scopes retain the canonical worker path.
                if ($e->getMessage() !== 'CLOSING_DETAIL_PROJECTION_SIZE') { throw $e; }
            }
        }

        return $kind === 'detail' ? app(ClosingDetail::class)->page($data, $report, $input, $filter) : $report;
    }

    private function journalMember(array $member, string $journal, string $start): array
    {
        $snapshot = $member['snapshot'];
        if (!$snapshot instanceof \App\Models\ClosingCompositeSnapshot || !isset($member['proof']['ledger'])) { return $member; }
        // Original publications are already authenticated. Validate global ID
        // uniqueness/COA coverage before using their ledger IDs as a read index.
        if (app(ClosingLedgerHistory::class)->prefix($member, \Carbon\CarbonImmutable::parse($start)->startOfMonth()->toDateString()) === null) { return $member; }
        $ids = [];
        foreach ($member['proof']['ledger'] as $id => $months) {
            foreach ($months as $month => $bucket) {
                $selected = false;
                foreach ($snapshot->segments as $segment) {
                    if ($segment['snapshot']->id === $id && $month >= substr($segment['start'], 0, 7) && $month <= substr($segment['end'], 0, 7)) { $selected = true; break; }
                }
                if ($selected && in_array($journal, $bucket['journals'], true)) { $ids[$id] = true; }
            }
        }
        $segments = array_values(array_filter($snapshot->segments, fn ($s) => isset($ids[$s['snapshot']->id])));
        $attributes = $snapshot->getAttributes();
        $attributes['id'] = 'closing-journal:'.hash('sha256', $snapshot->id.'|'.$journal);
        $member['snapshot'] = new \App\Models\ClosingCompositeSnapshot($attributes, $segments, $snapshot->master, $snapshot->factsId);

        return $member;
    }
}
