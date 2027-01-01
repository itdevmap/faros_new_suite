<?php

namespace App\Services\Closing;

use App\Models\ClosingCompositeSnapshot;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/** Disposable ledger sums. Caller MUST authenticate the entire publication first. */
class ClosingLedgerHistory
{
    public function afterIntegrity(SapSnapshot $snapshot, SapDataSource $source, array $rule): array
    {
        foreach (['company_id', 'environment', 'company_db'] as $field) { if ($snapshot->$field !== $source->$field) { throw new DomainException('RECON_SNAPSHOT_INTEGRITY'); } }
        if ($snapshot->sap_data_source_id !== $source->id) { throw new DomainException('RECON_SNAPSHOT_INTEGRITY'); }
        $identity = [$snapshot->id, $snapshot->content_hash, $snapshot->period_start, $snapshot->period_end,
            $source->only(['id', 'company_id', 'version', 'environment', 'company_db']), $rule,
            config('database.connections.'.config('database.default').'.database'), app()->environment()];
        foreach (['ClosingLedgerHistory', 'ClosingDecimal', 'ClosingJournalValidation'] as $name) { $identity[] = hash_file('sha256', __DIR__.'/'.$name.'.php'); }
        $digest = hash('sha256', json_encode($identity, JSON_THROW_ON_ERROR));
        $key = 'faros:closing:ledger:'.$digest;
        $cache = Cache::store(config('closing.ledger_cache_store', 'file'));
        $raw = $cache->get($key);
        if (is_string($raw)) {
            try {
                $value = json_decode(Crypt::decryptString($raw), true, flags: JSON_THROW_ON_ERROR);
                if (($value['digest'] ?? null) === $digest && is_array($value['months'] ?? null)) {
                    $cache->put($key, $raw, 86400);
                    return $value['months'];
                }
            } catch (DecryptException|\JsonException) { /* Rebuild only after original authentication. */ }
        }
        $months = []; $seen = [];
        foreach (app(ClosingSource::class)->rows($snapshot, 'JournalEntries') as $journal) {
            app(ClosingJournalValidation::class)->check($journal, $rule);
            $date = substr($journal['ReferenceDate'] ?? '', 0, 10);
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (! $parsed || $parsed->format('Y-m-d') !== $date || $date < $snapshot->period_start || $date > $snapshot->period_end) { throw new DomainException('JOURNAL_OUTSIDE_SNAPSHOT_COVERAGE'); }
            $id = (string) $journal['JdtNum'];
            if (isset($seen[$id])) { throw new DomainException('JOURNAL_DUPLICATE'); }
            $seen[$id] = true;
            $month = substr($date, 0, 7);
            $months[$month] ??= ['first' => $date, 'last' => $date, 'accounts' => [], 'journals' => []];
            $months[$month]['first'] = min($months[$month]['first'], $date); $months[$month]['last'] = max($months[$month]['last'], $date);
            $months[$month]['journals'][] = $id;
            foreach ($journal['JournalEntryLines'] as $line) {
                $code = $line['AccountCode'];
                $net = ClosingDecimal::sub(ClosingDecimal::of($line['Debit'], 'sap'), ClosingDecimal::of($line['Credit'], 'sap'));
                $months[$month]['accounts'][$code] = ClosingDecimal::add($months[$month]['accounts'][$code] ?? '0.0000', $net);
            }
        }
        $json = json_encode(['digest' => $digest, 'months' => $months], JSON_THROW_ON_ERROR);
        if (strlen($json) <= 8 * 1024 * 1024) { $cache->put($key, Crypt::encryptString($json), 86400); }

        return $months;
    }

    public function prefix(array $member, string $scanStart): ?array
    {
        $snapshot = $member['snapshot']; $ledger = $member['proof']['ledger'] ?? null;
        if (! $snapshot instanceof ClosingCompositeSnapshot || ! is_array($ledger)) { return null; }
        if (substr($scanStart, 8, 2) !== '01') { return null; }
        $seen = []; $accounts = []; $codes = [];
        foreach ($snapshot->segments as $segment) {
            $months = $ledger[$segment['snapshot']->id] ?? null;
            if (! is_array($months)) { return null; }
            foreach ($months as $month => $bucket) {
                if ($month < substr($segment['start'], 0, 7) || $month > substr($segment['end'], 0, 7)) { continue; }
                // Never infer a partial-month allocation from a whole-month sum.
                if ($bucket['first'] < $segment['start'] || $bucket['last'] > $segment['end']) { return null; }
                foreach ($bucket['journals'] as $id) {
                    if (isset($seen[$id])) { throw new DomainException('JOURNAL_DUPLICATE'); }
                    $seen[$id] = true;
                }
                foreach ($bucket['accounts'] as $code => $amount) {
                    $codes[$code] = true;
                    if ($bucket['last'] < $scanStart) { $accounts[$code] = ClosingDecimal::add($accounts[$code] ?? '0.0000', $amount); }
                }
            }
        }
        foreach ($codes as $code => $_) {
            if (! isset($member['accounts'][$code])) { throw new DomainException('JOURNAL_ACCOUNT_UNMAPPED'); }
        }

        return ['accounts' => $accounts, 'scan_start' => $scanStart];
    }
}
