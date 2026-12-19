<?php

namespace App\Http;

use App\Models\ApAnalysisRun;
use App\Models\ArAnalysisRun;
use App\Models\User;
use App\Services\Reconciliation\ApAnalysis;
use App\Services\Reconciliation\ArAnalysis;
use DomainException;

class WorkspacePartnerOptions
{
    /** Expand the display's first 100 partners using only its verified analyses. */
    public function complete(User $actor, string $module, array $displayOptions, array $displayRuns): array
    {
        if (count($displayOptions) < 100) {
            return collect($displayOptions)->unique('hash')->values()->all();
        }

        [$model, $analysis, $field] = $module === 'ar'
            ? [ArAnalysisRun::class, app(ArAnalysis::class), 'customers']
            : [ApAnalysisRun::class, app(ApAnalysis::class), 'suppliers'];
        $cachedIds = collect($displayRuns)->reject(fn ($run) => $run instanceof $model)->pluck('id');
        $runs = $cachedIds->isEmpty() ? collect() : $model::whereKey($cachedIds->all())->get()->keyBy('id');
        $options = [];
        try {
            foreach ($displayRuns as $displayRun) {
                $direct = $displayRun instanceof $model;
                $run = $direct ? $displayRun : $runs->get($displayRun->id);
                if (! $run) {
                    return $displayOptions;
                }
                // Direct displays already verified the models in the same request.
                $payload = $direct ? $run->payload : $analysis->verify($actor, $run);
                foreach ($payload[$field] ?? [] as $hash => $entry) {
                    $options[] = ['hash' => $hash, 'name' => $entry['name'].' - '.$run->company_db];
                }
            }
        } catch (DomainException) {
            return $displayOptions;
        }

        return collect($options)->unique('hash')->values()->all();
    }
}
