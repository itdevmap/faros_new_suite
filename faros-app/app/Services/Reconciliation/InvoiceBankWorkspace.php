<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSnapshotRow;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Sap\SapLocalCurrency;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Independent invoice-to-bank view. Existing AR/AP analysis and matching are never executed. */
class InvoiceBankWorkspace
{
    public function options(User $actor, array $input): array
    {
        $today = CarbonImmutable::today('Asia/Jakarta');
        $filters = Validator::make($input + ['period_start' => $today->startOfMonth()->toDateString(), 'period_end' => $today->toDateString()], [
            'company_id' => 'nullable|integer|min:1', 'source_id' => 'nullable|integer|min:1',
            'environment' => ['nullable', Rule::in([config('faros.data_partition')])],
            'period_start' => ['required', 'date_format:Y-m-d', BusinessDate::notAfterToday()],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start', BusinessDate::notAfterToday()],
            'document_module' => 'nullable|in:all,ar,ap', 'bank_status' => ['nullable', Rule::in(['ALL', ...array_keys(InvoiceBankRelationGraph::STATUSES)])],
            'resolution' => ['nullable', Rule::in(['ALL', ...array_keys(InvoiceBankResolution::LABELS)])],
            'currency' => 'nullable|regex:/^[A-Z]{3}$/D', 'q' => 'nullable|string|max:64',
            'page' => 'nullable|integer|min:1|max:10000', 'per_page' => 'nullable|integer|in:15,25,50',
        ])->validate();
        abort_if(CarbonImmutable::parse($filters['period_start'])->diffInDays($filters['period_end']) > 365, 422, 'Pilih rentang maksimal satu tahun.');
        foreach (['environment' => config('faros.data_partition'), 'document_module' => 'all', 'bank_status' => 'HAS_BANK', 'page' => 1, 'per_page' => 15] as $field => $default) {
            $filters[$field] ??= $default;
        }
        $filters['resolution'] ??= 'ALL';
        $rights = app(AccessControl::class)->companyScopes($actor, ['bank.match.view', 'ar.view', 'ap.view']);
        $visible = ['ar' => array_values(array_intersect($rights['bank.match.view'], $rights['ar.view'])),
            'ap' => array_values(array_intersect($rights['bank.match.view'], $rights['ap.view']))];
        $companies = $filters['document_module'] === 'all' ? array_unique([...$visible['ar'], ...$visible['ap']]) : $visible[$filters['document_module']];
        abort_unless($companies, 403);
        if (! empty($filters['company_id'])) {
            abort_unless(in_array((int) $filters['company_id'], $companies, true), 403);
        }
        $sources = SapDataSource::whereIn('company_id', $companies)->where('environment', $filters['environment'])->where('is_active', true)
            ->when($filters['company_id'] ?? null, fn ($q, $id) => $q->where('company_id', $id))
            ->orderBy('id')->limit(101)->get(['id', 'company_id', 'company_db', 'environment', 'version']);
        abort_if($sources->count() > 100, 422, 'Persempit perusahaan pada sumber global.');
        $source = isset($filters['source_id']) ? $sources->firstWhere('id', (int) $filters['source_id']) : $sources->first();
        if (isset($filters['source_id'])) {
            abort_unless($source, 404);
        }
        if ($source) {
            $filters['source_id'] = $source->id;
        }

        return compact('filters', 'sources', 'source', 'visible');
    }

    public function read(User $actor, array $options): array
    {
        // Content requests arrive through options() again, with fresh rights and global source guards.
        return app(BankDisplayReadScope::class)->run(function () use ($actor, $options) {
            $identity = app(InvoiceBankDisplayCache::class)->identity($actor, $options);
            if ($identity && ($page = app(InvoiceBankPageCache::class)->read($identity, $options['filters'])) !== null) {
                return $page + ['cache_hit' => true, 'page_cache_hit' => true];
            }
            $data = $identity ? app(BankDisplayResultCache::class)->read($identity) : null;
            $hit = $data !== null;
            if ($data === null) {
                $data = $this->dataset($actor, $options);
                $data['prepared_at'] = now('Asia/Jakarta')->format('d/m H:i');
                if ($identity) {
                    app(BankDisplayResultCache::class)->put($identity, $data);
                }
            }

            return $this->present($data, $options['filters'], $identity) + ['cache_hit' => $hit, 'page_cache_hit' => false];
        });
    }

    protected function dataset(User $actor, array $options): array
    {
        ['filters' => $filters, 'source' => $source, 'visible' => $visible] = $options;
        $rows = $issues = $publications = [];
        if ($source) {
            foreach (['ar', 'ap'] as $module) {
                if (! in_array($source->company_id, $visible[$module], true)) {
                    continue;
                }
                try {
                    $data = $this->module($actor, $source, $module, $filters);
                    $rows = [...$rows, ...$data['rows']];
                    $issues = [...$issues, ...$data['issues']];
                    $publications[] = $data['publication'];
                } catch (DomainException|ModelNotFoundException|DecryptException) {
                    $issues[] = strtoupper($module).': bukti sumber belum dapat diverifikasi. Periksa snapshot dan data referensi pada Koneksi SAP & Sync.';
                }
            }
        }
        if (! empty($filters['currency'])) {
            $rows = array_values(array_filter($rows, fn ($row) => $row['currency'] === $filters['currency']));
        }

        return compact('rows', 'issues', 'publications');
    }

    public function present(array $data, array $filters, ?array $cacheIdentity = null): array
    {
        ['rows' => $rows, 'issues' => $issues, 'publications' => $publications] = $data;
        $rows = array_values(array_filter($rows, fn ($row) => ($filters['document_module'] === 'all' || $row['module'] === $filters['document_module'])
            && ($filters['bank_status'] === 'ALL' ? $row['status'] !== 'CANCELED' : $row['status'] === $filters['bank_status'])
        ));
        $counts = array_fill_keys(array_keys(InvoiceBankRelationGraph::STATUSES), 0);
        $resolutions = array_fill_keys(array_keys(InvoiceBankResolution::LABELS), 0);
        foreach ($rows as $row) {
            $counts[$row['status']]++;
            $resolutions[$row['resolution']['state']]++;
        }
        $filtered = array_values(array_filter($rows, function ($row) use ($filters) {
            if (! empty($filters['currency']) && $row['currency'] !== $filters['currency']) {
                return false;
            }
            if (($filters['resolution'] ?? 'ALL') !== 'ALL' && $row['resolution']['state'] !== $filters['resolution']) {
                return false;
            }
            $search = trim($filters['q'] ?? '');
            $journals = array_column([...$row['links'], ...$row['outside'], ...$row['suspected']], 'journal');

            return $search === '' || stripos(($row['number'] ?? '').' '.$row['key'].' '.$row['partner'].' '.implode(' ', $journals), $search) !== false;
        }));
        $priority = ['HAS_BANK' => 0, 'CHECK' => 1, 'UNVERIFIED' => 2, 'NO_BANK' => 3, 'OUTSIDE' => 4, 'CANCELED' => 5];
        usort($filtered, fn ($a, $b) => [$priority[$a['status']], $a['module'], $a['number'] ?? $a['key']] <=> [$priority[$b['status']], $b['module'], $b['number'] ?? $b['key']]);
        $page = (int) $filters['page'];
        $perPage = (int) $filters['per_page'];
        $paginator = new LengthAwarePaginator(array_slice($filtered, ($page - 1) * $perPage, $perPage), count($filtered), $perPage, $page,
            ['path' => route('workspace.show', ['module' => 'ar-ap-bank']), 'query' => array_diff_key($filters, ['page' => true])]);

        $summary = ['counts' => $counts, 'resolutions' => $resolutions, 'issues' => array_values(array_unique($issues)),
            'publications' => $publications, 'prepared_at' => $data['prepared_at'] ?? null];
        if ($cacheIdentity) {
            app(InvoiceBankPageCache::class)->put($cacheIdentity, $filters, $filtered, $summary);
        }

        return ['rows' => $paginator] + $summary;
    }

    protected function module(User $actor, SapDataSource $source, string $module, array $filters): array
    {
        $required = app($module === 'ar' ? ArReconciliation::class : ApReconciliation::class)->requiredObjects();
        $snapshot = SapSnapshot::where('sap_data_source_id', $source->id)->where('company_id', $source->company_id)
            ->where('environment', $source->environment)->where('company_db', $source->company_db)->withRequiredObjects($required)
            ->where('period_start', '<=', CarbonImmutable::today('Asia/Jakarta')->toDateString())->inPublicationOrder()->first();
        $invoiceSource = $snapshot !== null;
        $snapshot ??= SapSnapshot::where('sap_data_source_id', $source->id)->where('company_id', $source->company_id)
            ->where('environment', $source->environment)->where('company_db', $source->company_db)->withRequiredObjects(['JournalEntries', 'ChartOfAccounts'])
            ->where('period_start', '<=', CarbonImmutable::today('Asia/Jakarta')->toDateString())->inPublicationOrder()->first();
        if (! $snapshot) {
            throw new DomainException('INVOICE_BANK_SNAPSHOT_MISSING');
        }
        $cutoff = min($snapshot->period_end, CarbonImmutable::today('Asia/Jakarta')->toDateString());
        $bankSnapshot = SapSnapshot::where('sap_data_source_id', $source->id)->where('company_id', $source->company_id)
            ->where('environment', $source->environment)->where('company_db', $source->company_db)
            ->withRequiredObjects(['JournalEntries', 'ChartOfAccounts'])->where('period_start', '<=', CarbonImmutable::today('Asia/Jakarta')->toDateString())
            ->inPublicationOrder()->first() ?? $snapshot;
        $bankCutoff = min($bankSnapshot->period_end, CarbonImmutable::today('Asia/Jakarta')->toDateString());
        $context = app(InvoiceBankSourceContext::class)->read($snapshot->id, $cutoff, current: $snapshot->id === $bankSnapshot->id);
        $bankContext = $snapshot->id === $bankSnapshot->id ? $context : app(InvoiceBankSourceContext::class)->read($bankSnapshot->id, $bankCutoff);
        $accounts = BankAccount::where('company_id', $source->company_id)->where('sap_data_source_id', $source->id)
            ->where('environment', $source->environment)->where('is_active', true)
            ->when($filters['currency'] ?? null, fn ($q, $value) => $q->where('currency_code', $value))->orderBy('id')->limit(101)->get();
        if ($accounts->count() > 100) {
            throw new DomainException('INVOICE_BANK_ACCOUNT_LIMIT');
        }
        $pairs = $issues = [];
        if (! $invoiceSource) {
            $issues[] = strtoupper($module).': detail invoice belum tersedia. Identitas dari referensi JE yang memiliki pasangan bank tetap ditampilkan.';
        }
        $objects = [];
        foreach ([$bankContext, $context] as $publication) {
            foreach ($publication['objects'] as $family => $items) {
                $identity = $family === 'JournalEntries' ? 'JdtNum' : ($family === 'InternalReconciliations' ? 'ReconNum' : 'DocEntry');
                foreach ($items as $item) {
                    if (isset($item[$identity])) {
                        $objects[$family][(string) $item[$identity]] ??= $item + ['_source_cutoff' => $publication['snapshot']->period_end];
                    }
                }
            }
        }
        $objects = array_map('array_values', $objects);
        $complete = $accounts->isNotEmpty();
        foreach ($accounts as $account) {
            try {
                $recorded = app(InvoiceBankExistingPairs::class)->read($actor, $account, $bankContext, $bankCutoff, $filters['period_start']);
                $pairs = [...$pairs, ...$recorded['pairs']];
                foreach ($recorded['objects'] as $family => $items) {
                    $identity = $family === 'JournalEntries' ? 'JdtNum' : ($family === 'InternalReconciliations' ? 'ReconNum' : 'DocEntry');
                    $existing = array_fill_keys(array_column($objects[$family] ?? [], $identity), true);
                    foreach ($items as $item) {
                        if (! isset($existing[$item[$identity]])) {
                            $objects[$family][] = $item;
                            $existing[$item[$identity]] = true;
                        }
                    }
                }
            } catch (DomainException|ModelNotFoundException|DecryptException) {
                $complete = false;
                $issues[] = $account->bank_code.' - xxxx'.$account->last_four.': pasangan atau dokumen bank belum dapat diverifikasi.';
            }
        }
        if ($accounts->isEmpty()) {
            $issues[] = 'Belum ada rekening bank aktif yang terhubung dengan sumber ini.';
        }
        $this->journalReferences($bankSnapshot, $objects, $pairs);
        $rows = app(InvoiceBankRelationGraph::class)->build($module, $objects, $pairs, $filters['period_start'], $filters['period_end'],
            $bankCutoff, app(SapLocalCurrency::class)->resolve($source), $complete);

        return ['rows' => $rows, 'issues' => $issues,
            'publication' => ['module' => strtoupper($module), 'date' => $cutoff, 'bank_date' => $bankCutoff, 'snapshot_id' => $snapshot->id]];
    }

    /** Read original JE document-number fields omitted from the common AR/AP projection. */
    protected function journalReferences(SapSnapshot $snapshot, array &$objects, array $pairs): void
    {
        if (! $pairs) {
            return;
        }
        $headers = [];
        foreach (collect($pairs)->groupBy(fn ($pair) => $pair['evidence_snapshot_id'] ?? $snapshot->id) as $snapshotId => $items) {
            $publication = $snapshotId === $snapshot->id ? $snapshot : SapSnapshot::findOrFail($snapshotId);
            if ($publication->company_id !== $snapshot->company_id || $publication->sap_data_source_id !== $snapshot->sap_data_source_id
                || $publication->environment !== $snapshot->environment || $publication->company_db !== $snapshot->company_db) {
                throw new DomainException('INVOICE_BANK_JOURNAL_INTEGRITY');
            }
            foreach (array_chunk($items->pluck('journal')->unique()->all(), 100) as $chunk) {
                foreach (SapSnapshotRow::where('sap_snapshot_id', $publication->id)->where('object_type', 'JournalEntries')->whereIn('source_key', $chunk)->get() as $row) {
                    $payload = $row->payload;
                    if ($row->company_id !== $snapshot->company_id || $row->sap_data_source_id !== $snapshot->sap_data_source_id
                        || $row->environment !== $snapshot->environment || $row->company_db !== $snapshot->company_db
                        || ! hash_equals($row->version_hash, app(SnapshotEvidence::class)->hash($payload))) {
                        throw new DomainException('INVOICE_BANK_JOURNAL_INTEGRITY');
                    }
                    $headers[(string) $payload['JdtNum']] = array_intersect_key($payload, array_flip(['BaseReference', 'BaseRef', 'OriginalDocNum']));
                }
            }
        }
        foreach ($objects['JournalEntries'] as &$journal) {
            $journal += $headers[(string) $journal['JdtNum']] ?? [];
        }
        unset($journal);
    }
}
