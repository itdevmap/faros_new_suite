<?php

namespace App\Services\Reconciliation;

use App\Models\ReconciliationCase;
use App\Models\ReconciliationSnapshot;
use App\Models\User;
use App\Services\AccessControl;
use DomainException;

class InvoiceBankTrace
{
    /** Resolve bank evidence once for the visible documents, instead of on each modal click. */
    public function forPage(string $module, User $actor, array $data): array
    {
        $family = $module === 'ar' ? 'IncomingPayments' : 'VendorPayments';
        $runs = collect($data['runs'])->keyBy('id');
        $documents = $data['rows']->getCollection()->keyBy('id');
        if ($data['selected']) {
            $documents->put($data['selected']->id, $data['selected']);
        }
        $payloads = $data['rowData'];
        if ($data['selectedData']) {
            $payloads[$data['selected']->id] = $data['selectedData'];
        }

        $access = app(AccessControl::class);
        $rights = [];
        $references = [];
        foreach ($documents as $id => $document) {
            $run = $runs->get($document->{$module.'_analysis_run_id'});
            $payload = $payloads[$id] ?? null;
            if (! $run || ! $payload) {
                continue;
            }
            $rights[$run->company_id] ??= $access->allows($actor, $module.'.view', $run->company_id)
                && $access->allows($actor, 'bank.match.view', $run->company_id);
            if (! $rights[$run->company_id]) {
                continue;
            }
            $keys = $payload['family'] === $family ? [$payload['source_key']]
                : array_column(array_filter($payload['applications'], fn ($application) => $application['kind'] === 'payment'), 'source_key');
            foreach (array_unique($keys) as $key) {
                $references[$run->sap_data_source_id][(string) $key][$id] = true;
            }
        }

        $links = [];
        foreach ($references as $sourceId => $payments) {
            $snapshots = ReconciliationSnapshot::where('module', 'bank')->where('sap_data_source_id', $sourceId)
                ->where('cutoff', '<=', $data['cutoff'])->orderByDesc('approved_at')->limit(100)->get();
            foreach ($snapshots as $snapshot) {
                $case = ReconciliationCase::findOrFail($snapshot->reconciliation_case_id);
                app(ReconciliationWorkflow::class)->integrity($case);
                if ($case->status !== 'approved'
                    || ! hash_equals($snapshot->content_hash, app(SnapshotEvidence::class)->hash($snapshot->payload))
                    || $case->content_hash !== $snapshot->content_hash) {
                    throw new DomainException(strtoupper($module).'_BANK_TRACE_INTEGRITY');
                }
                foreach (['company_id', 'sap_data_source_id', 'environment', 'company_db', 'sap_snapshot_id', 'cutoff', 'currency_code'] as $field) {
                    if ($snapshot->$field !== $case->$field) {
                        throw new DomainException(strtoupper($module).'_BANK_TRACE_INTEGRITY');
                    }
                }
                app(MatchingEvidence::class)->event('recon.snapshot_completed', $snapshot->id, $snapshot->content_hash);
                foreach ($snapshot->payload['document_evidence'] ?? [] as $evidence) {
                    if (($evidence['family'] ?? null) !== $family) {
                        continue;
                    }
                    foreach ($payments[(string) ($evidence['source_key'] ?? '')] ?? [] as $id => $_) {
                        $links[$id][$snapshot->id] = ['snapshot_id' => $snapshot->id, 'case_id' => $case->id,
                            'account_id' => $snapshot->payload['account_id'], 'cutoff' => $snapshot->cutoff];
                    }
                }
            }
        }

        return array_map('array_values', $links);
    }
}
