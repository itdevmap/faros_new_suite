<?php

use App\Models\ApDocumentResult;
use App\Models\ArDocumentResult;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Reconciliation\ApAnalysis;
use App\Services\Reconciliation\ApAutomation;
use App\Services\Reconciliation\ApReconciliation;
use App\Services\Reconciliation\ArAnalysis;
use App\Services\Reconciliation\ArAutomation;
use App\Services\Reconciliation\ArReconciliation;
use App\Services\Sap\SapLocalCurrency;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

/** Rebuild local read-only AR/AP projections through their authorized normal pipeline. No SAP request/approval. */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();


try {
    $db = config('database.connections.mysql');
    if ($db['host'] !== '127.0.0.1' || (int) $db['port'] !== 3306 || $db['database'] !== 'faros_phase01_local' || ! empty($db['url'])) {
        throw new DomainException('EXACT_FAROS_LOCAL_REQUIRED');
    }
    $options = getopt('', ['source:', 'apply']);
    if (! isset($options['source']) || ! ctype_digit($options['source'])) {
        throw new DomainException('EXPLICIT_SOURCE_REQUIRED');
    }
    $source = SapDataSource::where('is_active', true)->findOrFail((int) $options['source']);
    $currency = app(SapLocalCurrency::class)->required($source);
    $out = ['source_id' => $source->id, 'apply' => isset($options['apply']), 'modules' => []];
    foreach (['ar', 'ap'] as $module) {
        $engine = app($module === 'ar' ? ArAnalysis::class : ApAnalysis::class);
        $domain = app($module === 'ar' ? ArReconciliation::class : ApReconciliation::class);
        $snapshot = SapSnapshot::where('sap_data_source_id', $source->id)->where('company_id', $source->company_id)
            ->where('environment', $source->environment)->where('company_db', $source->company_db)
            ->withRequiredObjects($domain->requiredObjects())->inPublicationOrder()->firstOrFail();
        $actors = DB::table($module.'_analysis_runs')->where('sap_data_source_id', $source->id)->orderByDesc('created_at')->pluck('actor_id')->unique();
        $actor = $actors->map(fn ($id) => User::find($id))->first(fn ($user) => $user && app(AccessControl::class)->allows($user, $module.'.reconcile', $source->company_id));
        if (! $actor) {
            throw new DomainException('EXISTING_AUTHORIZED_ANALYSIS_ACTOR_REQUIRED');
        }
        $out['modules'][$module] = ['snapshot_id' => $snapshot->id, 'cutoff' => $snapshot->period_end, 'actor_id' => $actor->id];
        if (isset($options['apply'])) {
            $auto = app($module === 'ar' ? ArAutomation::class : ApAutomation::class);
            $run = $auto->ensure($actor, $snapshot, $snapshot->period_end, $currency);
            if (! $run) {
                throw new DomainException('ANALYSIS_CAPABILITY_REQUIRED');
            }
            $engine->execute($run->id);
            $run = $run->fresh();
            $engine->verify($actor, $run);
            $class = $module === 'ar' ? ArDocumentResult::class : ApDocumentResult::class;
            $speculative = 0;
            foreach ($class::where($module.'_analysis_run_id', $run->id)->lazyById(100) as $row) {
                $speculative += count($engine->document($row)['recommendations'] ?? []);
            }
            if ($speculative !== 0) {
                throw new DomainException('SPECULATIVE_AR_AP_CANDIDATES_PRESENT');
            }
            $out['modules'][$module] += ['run_id' => $run->id, 'status' => $run->status,
                'logical_results' => $class::where($module.'_analysis_run_id', $run->id)->count(), 'speculative_candidates' => $speculative];
        }
    }
    $out['status'] = 'PASS';
    echo json_encode($out, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    echo json_encode(['status' => 'BLOCKED', 'type' => get_class($error), 'reason' => $error instanceof DomainException ? $error->getMessage() : 'ANALYSIS_READINESS_FAILED']), PHP_EOL;
    exit(1);
}
