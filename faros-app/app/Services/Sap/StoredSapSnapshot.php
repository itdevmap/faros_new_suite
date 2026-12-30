<?php

namespace App\Services\Sap;

use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSnapshotRow;
use App\Models\SapSyncRun;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\GlobalSourceContext;
use App\Services\Reconciliation\SnapshotEvidence;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use JsonException;

/** Browse authorized, signed FAROS publications without opening a SAP session. */
final class StoredSapSnapshot
{
    public function browse(User $actor, SapDataSource $source, array $filters): ?array
    {
        app(AccessControl::class)->authorize($actor, 'sap.view', $source->company_id);
        $global = app(GlobalSourceContext::class)->current();
        abort_unless($source->environment === config('faros.data_partition')
            && ($global['company_id'] ?? $source->company_id) === $source->company_id
            && ($global['source_id'] ?? $source->id) === $source->id, 404);

        $mode = $filters['stored'];
        $runId = $filters['stored_run'] ?? null;
        $groups = array_filter($filters['stored_groups'] ?? []);
        $required = $mode === 'coa' ? ['ChartOfAccounts'] : array_values(array_unique(array_merge(
            ...array_map(fn ($group) => config('sap.groups')[$group], $groups),
        )));
        $scope = $source->only(['company_id', 'company_db', 'environment']) + ['sap_data_source_id' => $source->id];
        $query = SapSnapshot::where($scope)->withRequiredObjects($required)
            ->whereIn('sap_sync_run_id', SapSyncRun::where($scope)->where('source_version', $source->version)->select('id'));
        if ($mode === 'history' && isset($filters['stored_from'], $filters['stored_to'])) {
            // A later extraction window cannot silently stand in for this cutoff.
            $periodRuns = SapSyncRun::where($scope)->where('coverage_mode', 'period')->select('id');
            $query->whereIn('sap_sync_run_id', $periodRuns)
                ->where('period_start', '<=', $filters['stored_from'])->where('period_end', $filters['stored_to']);
        }

        if ($runId !== null) {
            $candidates = [$query->where('sap_sync_run_id', $runId)->firstOrFail()];
        } elseif ($mode === 'coa') {
            // CoA metadata is ordered by extraction time, regardless of transaction cutoff.
            $candidates = $query->withPublicationSequence()->orderByDesc('captured_at')->orderByDesc('publication_sequence')->limit(10)->get();
        } else {
            $candidates = $query->inPublicationOrder()->limit(10)->get();
        }

        $evidence = app(SnapshotEvidence::class);
        foreach ($candidates as $snapshot) {
            try {
                $context = $evidence->historicalContext($snapshot->id, $required, $snapshot->period_end);
            } catch (DomainException $error) {
                if ($runId !== null) {
                    throw $error;
                }

                continue;
            }
            $objects = $context['run']->object_types;
            $object = $mode === 'coa' ? 'ChartOfAccounts' : ($filters['stored_object'] ?? $required[0] ?? $objects[0]);
            abort_unless(in_array($object, $objects, true), 404);
            $prefix = $filters['stored_key'] ?? null;
            $coa = $object === 'ChartOfAccounts';
            $query = SapSnapshotRow::where($scope)->where('sap_snapshot_id', $snapshot->id)->where('object_type', $object)
                ->select(['source_key', 'posting_date', 'company_id', 'sap_data_source_id', 'environment', 'company_db', 'object_type', 'version_hash'])
                ->when(filled($prefix), fn ($query) => $query->whereRaw("source_key LIKE ? ESCAPE '!'", [str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $prefix).'%']))
                ->when(isset($filters['stored_from'], $filters['stored_to']) && config('sap.objects.'.$object.'.date'), fn ($query) => $query
                    ->whereBetween('posting_date', [$filters['stored_from'], $filters['stored_to']]));
            if ($coa) {
                $query->addSelect('payload');
            }
            $rows = $query->orderBy('source_key')->simplePaginate(20, ['*'], 'stored_page')
                ->withQueryString()->appends(['stored_run' => $snapshot->sap_sync_run_id, 'stored_object' => $object])
                ->fragment('sap-stored')->through(fn (SapSnapshotRow $row) => $coa ? $this->displayCoa($row) : ['key' => $row->source_key, 'date' => $row->posting_date]);

            return ['snapshot' => $snapshot, 'run' => $context['run'], 'objects' => $objects, 'object' => $object, 'rows' => $rows];
        }

        return null;
    }

    private function displayCoa(SapSnapshotRow $row): array
    {
        $empty = ['key' => $row->source_key, 'date' => null, 'label' => null, 'currency' => null, 'verified' => false];
        try {
            $payload = $row->payload;
            if (! is_array($payload) || (string) ($payload['Code'] ?? '') !== (string) $row->source_key
                || ! hash_equals($row->version_hash, hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)))) {
                return $empty;
            }
        } catch (DecryptException|DomainException|JsonException) {
            return $empty;
        }

        $label = $payload['Name'] ?? $payload['AccountName'] ?? null;
        $label = is_string($label)
            ? preg_replace_callback('/\\d(?:[. -]*\\d){10,}/u', fn ($match) => '••••'.substr(preg_replace('/\\D/', '', $match[0]), -4), $label) : null;

        return ['key' => $row->source_key, 'date' => $row->posting_date, 'label' => $label,
            'currency' => SapCoaAccount::currency($payload), 'verified' => true];
    }
}
