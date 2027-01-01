<?php

namespace App\Services\Closing;

use App\Models\{Company, SapDataSource, SapSnapshot, SapSyncRun, User};
use App\Services\Reconciliation\BankDisplayReadScope;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\{Cache, Crypt};

/** Master identities only. Never establishes historical coverage or financial readiness. */
class ClosingCoaCatalog
{
    public function read(User $actor, array $input, array $scope): array
    {
        app(ClosingAccess::class)->authorize($actor, 'coa-trend', $scope['ids']);

        return app(BankDisplayReadScope::class)->run(function () use ($input, $scope): array {
            $catalog = []; $issues = []; $masters = [];
            foreach (Company::whereIn('id', $scope['ids'])->where('is_active', true)->orderBy('company_code')->get() as $company) {
                try {
                    $sources = SapDataSource::where('company_id', $company->id)->where('environment', $scope['environment'])
                        ->where('is_active', true)->when($scope['source_id'], fn ($q, $id) => $q->whereKey($id))->get();
                    if ($sources->count() !== 1) { throw new DomainException($sources->isEmpty() ? 'SOURCE_MISSING' : 'SOURCE_AMBIGUOUS'); }
                    $source = $sources->first();
                    $profile = app(ClosingDefinition::class)->profile($source);
                    $currency = app(ClosingFactStore::class)->currency($source) ?? config('sap.local_currencies.'.$source->id) ?? $profile['local_currency'] ?? null;
                    if ($currency !== $input['currency']) { throw new DomainException('REPORT_CURRENCY_UNPROVEN'); }
                    $runs = SapSyncRun::where('sap_data_source_id', $source->id)->where('source_version', $source->version)->where('status', 'completed')
                        ->get(['id', 'object_types'])->filter(fn ($r) => ! array_diff(['ChartOfAccounts', 'JournalEntries'], $r->object_types))->pluck('id');
                    $master = SapSnapshot::withClosingPublications()->where('sap_data_source_id', $source->id)->where('company_id', $company->id)
                        ->where('environment', $source->environment)->where('company_db', $source->company_db)->whereIn('sap_sync_run_id', $runs)
                        ->where('period_start', '<=', $input['end'])->where('period_end', '>=', $input['end'])->orderByDesc('captured_at')->orderByDesc('id')->first();
                    if (! $master) { throw new DomainException('COA_MASTER_UNAVAILABLE'); }
                    // Authenticate the complete original master publication, including
                    // non-COA rows. Reuse requires the existing exact mutation fence.
                    app(ClosingPublicationIntegrity::class)->read($master, $master->period_end);
                    $accounts = $this->accounts($master, $source, $profile);
                    foreach ($accounts as $a) {
                        $old = $catalog[$a['key']] ?? null;
                        if ($old && ($old['basis'] !== $a['basis'] || $old['sign'] !== $a['sign'] || $old['group'] !== $a['group'])) {
                            throw new DomainException('CONSOLIDATION_MAPPING_CONFLICT');
                        }
                    }
                    foreach ($accounts as $a) {
                        $key = $a['key'];
                        $catalog[$key] ??= ['key' => $key, 'code' => $a['code'], 'name' => $a['name'], 'basis' => $a['basis'], 'sign' => $a['sign'], 'group' => $a['group'], 'mapped' => $a['mapped'], 'companies' => [], 'udf' => [], 'gl_fallback' => $a['gl_fallback']];
                        $catalog[$key]['companies'][$company->id] = $company->company_code;
                        $catalog[$key]['udf'][$company->id] = $a['udf'] ?? [];
                    }
                    $masters[] = ['company' => $company->company_code, 'source_id' => $source->id, 'snapshot_id' => $master->id, 'captured_at' => $master->captured_at, 'accounts' => count($accounts)];
                } catch (DomainException $e) {
                    $issues[] = ['company' => $company->company_code, 'code' => $e->getMessage()];
                }
            }

            return compact('catalog', 'issues', 'masters');
        });
    }

    private function accounts(SapSnapshot $master, SapDataSource $source, array $profile): array
    {
        // Called ONLY after fresh ACL, source/currency and complete original proof.
        // This cache avoids repeated COA decryption while a long report is pending.
        $identity = [$master->id, $master->content_hash, $source->only(['id', 'company_id', 'version', 'environment', 'company_db']),
            $profile, config('closing'), app()->environment(), config('database.connections.'.config('database.default'))['database'],
            config('database.connections.'.config('database.default'))['host'], config('database.connections.'.config('database.default'))['port'],
            hash('sha256', json_encode([config('app.key'), config('app.previous_keys')], JSON_THROW_ON_ERROR))];
        foreach ([__FILE__, __DIR__.'/ClosingSource.php', __DIR__.'/ClosingDefinition.php', __DIR__.'/ClosingUdf.php', __DIR__.'/ClosingPnlNamePolicy.php', __DIR__.'/ClosingTrendAccounts.php'] as $file) {
            $identity[] = hash_file('sha256', $file);
        }
        $digest = hash('sha256', json_encode($identity, JSON_THROW_ON_ERROR));
        $cache = Cache::store(config('closing.catalog_cache_store', 'file'));
        $key = 'faros:closing:coa-master:'.$digest;
        $raw = $cache->get($key);
        if (is_string($raw) && strlen($raw) <= 8 * 1024 * 1024) {
            try {
                $value = json_decode(Crypt::decryptString($raw), true, flags: JSON_THROW_ON_ERROR);
                if (($value['digest'] ?? null) === $digest && is_array($value['accounts'] ?? null)) { return $value['accounts']; }
            } catch (DecryptException|\JsonException) { /* Rebuild only from authenticated original rows below. */ }
        }
        [$accounts] = app(ClosingSource::class)->accounts($master, $source, $profile);
        $accounts = app(ClosingTrendAccounts::class)->resolve($accounts);
        $json = json_encode(['digest' => $digest, 'accounts' => $accounts], JSON_THROW_ON_ERROR);
        if (strlen($json) <= 4 * 1024 * 1024) { $cache->put($key, Crypt::encryptString($json), 14400); }

        return $accounts;
    }
}
