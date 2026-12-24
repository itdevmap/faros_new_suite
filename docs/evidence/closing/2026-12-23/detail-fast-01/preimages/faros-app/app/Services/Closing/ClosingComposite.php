<?php

namespace App\Services\Closing;

use App\Models\ClosingAutomaticSource;
use App\Models\ClosingCompositeSnapshot;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSyncRun;
use App\Services\Reconciliation\SnapshotEvidence;
use Carbon\CarbonImmutable as Date;
use DomainException;
use Illuminate\Support\Facades\Schema;

class ClosingComposite
{
    public function select(SapDataSource $source, string $start, string $end, bool $history = true): ?ClosingCompositeSnapshot
    {
        if (! Schema::hasTable('closing_automatic_sources') || ! ClosingAutomaticSource::whereKey($source->id)->where('source_version', $source->version)->exists()) {
            return null;
        }
        $facts = app(ClosingFactStore::class)->current($source);
        if (! $facts || isset($facts->facts['first_journal_date_error'])) {
            return null;
        }
        $first = $facts->facts['first_journal_date'];
        $candidates = SapSnapshot::withClosingPublications()->where('sap_data_source_id', $source->id)->where('company_id', $source->company_id)->where('environment', $source->environment)->where('company_db', $source->company_db)
            ->whereIn('sap_sync_run_id', SapSyncRun::where('sap_data_source_id', $source->id)->where('source_version', $source->version)->where('status', 'completed')->select('id'))
            ->orderByDesc('captured_at')->orderByDesc('id')->get()->filter(function ($s) {
                $run = SapSyncRun::findOrFail($s->sap_sync_run_id);

                return ! array_diff(['JournalEntries', 'ChartOfAccounts'], $run->object_types);
            });
        if ($candidates->isEmpty()) {
            return null;
        }
        $segments = [];
        $floor = $first ?? Date::parse($start)->startOfMonth()->toDateString();
        if (!$history) { $floor = max($floor, Date::parse($start)->subMonthNoOverflow()->startOfMonth()->toDateString()); }
        for ($d = Date::parse($end)->startOfMonth(); $d->endOfMonth()->toDateString() >= $floor; $d = $d->subMonthNoOverflow()->startOfMonth()) {
            $a = max($d->toDateString(), $floor);
            $b = min($d->endOfMonth()->toDateString(), $end);
            $snapshot = $candidates->first(fn ($s) => $s->period_start <= $a && $s->period_end >= $b);
            if (! $snapshot) {
                if ($b >= $start) {
                    throw new DomainException('PERIOD_COVERAGE_MISSING');
                }
                break;
            }
            $segments[] = ['snapshot' => $snapshot, 'start' => $a, 'end' => $b];
            if (count($segments) > 1200) {
                throw new DomainException('CLOSING_SYNC_WINDOW_INVALID');
            }
        }
        if (! $segments || min(array_column($segments, 'start')) > $start) {
            return null;
        }
        // A missing earlier month already makes every historical balance N/A.
        // Retain the requested range and its prior month for movement comparisons;
        // scanning a large unrelated annual suffix cannot establish the missing opening.
        if (min(array_column($segments, 'start')) > $floor) {
            $needed = Date::parse($start)->subMonthNoOverflow()->startOfMonth()->toDateString();
            $segments = array_values(array_filter($segments, fn ($s) => $s['end'] >= $needed));
        }
        $identity = array_map(fn ($s) => [$s['snapshot']->id, $s['start'], $s['end']], $segments);

        $master = $candidates->first(fn ($s) => $s->period_start <= $end && $s->period_end >= $end);

        return new ClosingCompositeSnapshot(['id' => 'closing:'.hash('sha256', json_encode([$identity, $facts->id], JSON_THROW_ON_ERROR)),
            'company_id' => $source->company_id, 'sap_data_source_id' => $source->id, 'environment' => $source->environment, 'company_db' => $source->company_db,
            'period_start' => min(array_column($segments, 'start')), 'period_end' => $end,
            'captured_at' => min(array_map(fn ($s) => $s['snapshot']->captured_at, $segments))], array_reverse($segments), $master, $facts->id);
    }

    public function integrity(ClosingCompositeSnapshot $projection, bool $withLedger = false): array
    {
        $source = SapDataSource::findOrFail($projection->sap_data_source_id);
        $facts = app(ClosingFactStore::class)->current($source);
        if (! $facts || $facts->id !== $projection->factsId) {
            throw new DomainException('CLOSING_FACTS_INTEGRITY');
        }
        $firsts = [];
        $ids = [];
        $ledger = [];
        $rule = $withLedger ? app(ClosingJournalBalancePolicy::class)->forSource($source) : [];
        $selectedIds = array_map(fn ($s) => $s['snapshot']->id, $projection->segments);
        foreach ($this->publications($projection) as $id => $p) {
            ClosingDisplay::checkpoint();
            // Selected immutable historical pieces are not a claim that no source sync is pending.
            // All original namespace/version/run/audit/coverage/full-content checks still run.
            [$proof, $summary] = app(\App\Services\Reconciliation\BankDisplayReadScope::class)->run(function () use ($id, $p, $withLedger, $selectedIds, $source, $rule) {
                $proof = app(ClosingPublicationIntegrity::class)->read($p['snapshot'], $p['cutoff']);
                if (($proof['coverage']['journal_collection_checked'] ?? false) !== true || ! array_key_exists('first_journal_date', $proof['coverage'])) { throw new DomainException('JOURNAL_COVERAGE_UNPROVEN'); }
                $summary = $withLedger && in_array($id, $selectedIds, true) ? app(ClosingLedgerHistory::class)->afterIntegrity($p['snapshot'], $source, $rule) : null;

                return [$proof, $summary];
            });
            ClosingDisplay::checkpoint();
            if ($summary !== null) { $ledger[$id] = $summary; }
            if (($proof['coverage']['journal_collection_checked'] ?? false) !== true || ! array_key_exists('first_journal_date', $proof['coverage'])) {
                throw new DomainException('JOURNAL_COVERAGE_UNPROVEN');
            }
            if ($proof['coverage']['first_journal_date'] !== null) {
                $firsts[] = $proof['coverage']['first_journal_date'];
            }
            $ids[] = $id;
        }
        if ($facts->facts['first_journal_date'] !== null) {
            $firsts[] = $facts->facts['first_journal_date'];
        }

        return ['coverage' => ['journal_collection_checked' => true, 'first_journal_date' => $firsts ? min($firsts) : null,
            'publication_ids' => $ids, 'facts_id' => $facts->id]] + ($withLedger ? ['ledger' => $ledger, 'ledger_rule' => $rule] : []);
    }

    public function publications(ClosingCompositeSnapshot $projection): array
    {
        $publications = [];
        foreach ($projection->segments as $s) { $publications[$s['snapshot']->id] = ['snapshot' => $s['snapshot'], 'cutoff' => $s['end']]; }
        if (!$projection->master) { throw new DomainException('PERIOD_COVERAGE_MISSING'); }
        $publications[$projection->master->id] = ['snapshot' => $projection->master, 'cutoff' => $projection->master->period_end];

        return $publications;
    }

    public function rows(ClosingCompositeSnapshot $projection, string $object, ?string $minimumDate = null, ?array $cashRead = null): \Generator
    {
        if ($object === 'ChartOfAccounts') {
            yield from app(ClosingSource::class)->rows($projection->master, $object);

            return;
        }
        if ($object !== 'JournalEntries') {
            throw new DomainException('CLOSING_COMPOSITE_OBJECT_INVALID');
        }
        $groups = [];
        $source = SapDataSource::findOrFail($projection->sap_data_source_id);
        $rule = app(ClosingJournalBalancePolicy::class)->forSource($source);
        foreach ($projection->segments as $segment) {
            if ($minimumDate !== null && $segment['end'] < $minimumDate) { continue; }
            $groups[$segment['snapshot']->id][] = $segment;
        }
        foreach ($groups as $segments) {
            $original = $segments[0]['snapshot'];
            $all = fn () => app(ClosingSource::class)->rows($original, 'JournalEntries');
            $indexed = config('closing.balance_journal_index', true) && ! empty($cashRead['accounts']) && ($cashRead['rule'] ?? null) === $rule
                && in_array($original->id, $cashRead['publications'] ?? [], true) && is_array($cashRead['ledger'][$original->id] ?? null);
            $rows = $indexed ? app(ClosingCashJournalIndex::class)->afterIntegrity($original, $source, $rule, $cashRead['accounts'], $all,
                fn ($keys) => app(ClosingSource::class)->rows($original, 'JournalEntries', null, null, $keys)) : $all();
            foreach ($rows as $row) {
                $date = substr($row['ReferenceDate'] ?? '', 0, 10);
                foreach ($segments as $segment) {
                    if ($date >= $segment['start'] && $date <= $segment['end']) {
                        app(ClosingJournalValidation::class)->check($row, $rule);
                        yield $row;
                        break;
                    }
                }
            }
        }
    }
}
