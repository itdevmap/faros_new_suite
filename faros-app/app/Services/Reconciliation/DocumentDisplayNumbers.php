<?php

namespace App\Services\Reconciliation;

use App\Models\ApDocumentResult;
use App\Models\ArDocumentResult;
use App\Models\User;
use App\Services\AccessControl;
use App\Support\DocumentRunDisplay;
use App\Support\SapDocumentNumbers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Resolve presentation labels from the already verified analysis run, without changing its payload. */
class DocumentDisplayNumbers
{
    public function page(string $module, User $actor, array $data): array
    {
        $documents = $data['rows']->getCollection()->keyBy('id');
        if ($data['selected']) {
            $documents->put($data['selected']->id, $data['selected']);
        }
        $runColumn = $module.'_analysis_run_id';
        $groups = [];
        foreach ($documents as $document) {
            $payload = $data['rowData'][$document->id] ?? $data['selectedData'] ?? [];
            $runId = $document->{$runColumn};
            $groups[$runId]['applications'] = array_merge($groups[$runId]['applications'] ?? [], $payload['applications'] ?? []);
            $groups[$runId]['reading_conflicts'] = array_merge($groups[$runId]['reading_conflicts'] ?? [], $payload['reading_conflicts'] ?? []);
        }
        $numbers = [];
        foreach ($groups as $runId => $payload) {
            if ($run = $data['runsById']->get($runId)) {
                $numbers[$runId] = $this->selected($module, $actor, $run, $payload)['display_doc_nums'] ?? [];
            }
        }
        foreach ($documents as $document) {
            $index = $numbers[$document->{$runColumn}] ?? [];
            if (isset($data['rowData'][$document->id])) {
                $data['rowData'][$document->id]['display_doc_nums'] = $index;
            }
            if ($data['selected']?->id === $document->id && $data['selectedData']) {
                $data['selectedData']['display_doc_nums'] = $index;
            }
        }

        return $data;
    }

    public function tasks(string $module, User $actor, iterable $tasks, Collection $runs): array
    {
        $tasks = collect($tasks)->filter()->unique('id');
        if ($tasks->isEmpty() || $runs->isEmpty()) {
            return [];
        }
        $model = $module === 'ar' ? ArDocumentResult::class : ApDocumentResult::class;
        $engine = app($module === 'ar' ? ArAnalysis::class : ApAnalysis::class);
        $runColumn = $module.'_analysis_run_id';
        $rows = $model::whereIn($runColumn, $runs->keys())->whereIn('source_key', $tasks->pluck('source_key'))->get();
        $numbers = [];
        foreach ($rows as $row) {
            $run = $runs->get($row->{$runColumn});
            app(AccessControl::class)->authorize($actor, $module.'.view', $run->company_id);
            $document = $engine->document($row);
            foreach ($tasks as $task) {
                if ($task->company_id === $run->company_id && $task->sap_data_source_id === $run->sap_data_source_id
                    && $task->environment === $run->environment && $task->company_db === $run->company_db && $task->family === $document['family']
                    && (string) $task->source_key === (string) $document['source_key']) {
                    $numbers[$task->id] = SapDocumentNumbers::label($document['doc_num'] ?? null);
                }
            }
        }

        return $numbers;
    }

    public function selected(string $module, User $actor, Model|DocumentRunDisplay $run, array $payload): array
    {
        abort_unless(in_array($module, ['ar', 'ap'], true), 404);
        app(AccessControl::class)->authorize($actor, $module.'.view', $run->company_id);
        $keys = [];
        foreach ($payload['applications'] ?? [] as $application) {
            $keys[] = $application['invoice_key'] ?? $application['source_key'] ?? null;
        }
        foreach ($payload['reading_conflicts'] ?? [] as $conflict) {
            $keys[] = $conflict['source_key'] ?? null;
        }
        $keys = array_values(array_unique(array_filter($keys, fn ($key) => $key !== null && $key !== '')));
        if (! $keys) {
            return $payload;
        }
        $model = $module === 'ar' ? ArDocumentResult::class : ApDocumentResult::class;
        $engine = app($module === 'ar' ? ArAnalysis::class : ApAnalysis::class);
        $runColumn = $module.'_analysis_run_id';
        $numbers = [];
        foreach ($model::where($runColumn, $run->id)->whereIn('source_key', $keys)->get() as $row) {
            $document = $engine->document($row);
            if (($number = SapDocumentNumbers::value($document['doc_num'] ?? null)) !== null) {
                $numbers[$document['family']][(string) $document['source_key']] = $number;
            }
        }
        $payload['display_doc_nums'] = $numbers;

        return $payload;
    }
}
