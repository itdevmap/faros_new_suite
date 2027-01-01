<?php

namespace App\Services\Closing;

use App\Models\{SapDataSource, SapSnapshot};
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\{Cache, Crypt};

/** Disposable associations only. Caller MUST authenticate original + ledger first. */
class ClosingCashJournalIndex
{
    public function afterIntegrity(SapSnapshot $snapshot, SapDataSource $source, array $rule, array $cashAccounts, callable $all, callable $byKeys): \Generator
    {
        foreach (['company_id', 'environment', 'company_db'] as $field) {
            if ($snapshot->$field !== $source->$field) { throw new DomainException('RECON_SNAPSHOT_INTEGRITY'); }
        }
        if ($snapshot->sap_data_source_id !== $source->id) { throw new DomainException('RECON_SNAPSHOT_INTEGRITY'); }
        $identity = [$snapshot->id, $snapshot->content_hash, $snapshot->period_start, $snapshot->period_end,
            $source->only(['id', 'company_id', 'version', 'environment', 'company_db']), $rule,
            app()->environment(), config('database.connections.'.config('database.default').'.database')];
        foreach (['ClosingCashJournalIndex', 'ClosingDecimal', 'ClosingJournalValidation'] as $name) { $identity[] = hash_file('sha256', __DIR__.'/'.$name.'.php'); }
        $digest = hash('sha256', json_encode($identity, JSON_THROW_ON_ERROR));
        $cache = Cache::store(config('closing.ledger_cache_store', 'file'));
        $key = 'faros:closing:cash-journals:'.$digest;
        $index = null;
        $raw = $cache->get($key);
        if (is_string($raw)) {
            try {
                $value = json_decode(Crypt::decryptString($raw), true, flags: JSON_THROW_ON_ERROR);
                if (($value['digest'] ?? null) === $digest && is_array($value['journals'] ?? null)) { $index = $value['journals']; }
            } catch (DecryptException|\JsonException) { /* Rebuild from authenticated originals. */ }
        }
        if ($index !== null) {
            $keys = []; $seen = [];
            foreach ($index as $item) {
                if (! is_array($item) || ! is_string($item['id'] ?? null) || ! ctype_digit($item['id']) || isset($seen[$item['id']]) || ! is_array($item['accounts'] ?? null)
                    || ! $item['accounts'] || array_filter($item['accounts'], fn ($code) => ! is_string($code) || $code === '')) {
                    $index = null; break;
                }
                $seen[$item['id']] = true;
                if (array_intersect($cashAccounts, $item['accounts'])) { $keys[] = $item['id']; }
            }
            if ($index !== null) {
                // Keys retain original row order. Never exceed prepared-statement
                // or payload bounds, even for a very large historical publication.
                foreach (array_chunk($keys, 500) as $batch) { yield from $byKeys($batch); }
                return;
            }
        }
        $index = []; $seen = [];
        foreach ($all() as $journal) {
            app(ClosingJournalValidation::class)->check($journal, $rule);
            $date = substr($journal['ReferenceDate'] ?? '', 0, 10);
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (! $parsed || $parsed->format('Y-m-d') !== $date || $date < $snapshot->period_start || $date > $snapshot->period_end) { throw new DomainException('JOURNAL_OUTSIDE_SNAPSHOT_COVERAGE'); }
            $id = (string) $journal['JdtNum'];
            if (isset($seen[$id])) { throw new DomainException('JOURNAL_DUPLICATE'); }
            $seen[$id] = true;
            $accounts = array_values(array_unique(array_column($journal['JournalEntryLines'], 'AccountCode')));
            $index[] = ['id' => $id, 'accounts' => $accounts];
            if (array_intersect($cashAccounts, $accounts)) { yield $journal; }
        }
        // No cache is published when a consumer stops early or validation fails.
        // Monetary values, customer/reference fields and classification are absent.
        $json = json_encode(['digest' => $digest, 'journals' => $index], JSON_THROW_ON_ERROR);
        if (strlen($json) <= 8 * 1024 * 1024) { $cache->put($key, Crypt::encryptString($json), 86400); }
    }
}
