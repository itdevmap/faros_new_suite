<?php

require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || ! in_array(count($argv), [3, 4], true) || isset($argv[3]) && ! preg_match('/^[1-9][0-9]?$/D', $argv[3])) { exit(2); }
$dir = __DIR__.'/../docs/evidence/closing/2026-12-17/automatic-01';
$file = $dir.'/discovery-source-'.(int) $argv[2].(isset($argv[3]) ? '-retry-'.$argv[3] : '').'.json';
if (file_exists($file)) { exit(3); }
$actor = App\Models\User::findOrFail($argv[1]);
$source = App\Models\SapDataSource::findOrFail($argv[2]);
try {
    $data = app(App\Services\Closing\ClosingDiscovery::class)->read($actor, $source);
    $id = (string) Illuminate\Support\Str::uuid();
    $encrypted = Illuminate\Support\Facades\Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR));
    $private = 'closing-automatic/'.$id.'.enc';
    if (! Illuminate\Support\Facades\Storage::disk('local')->put($private, $encrypted)) { throw new DomainException('CLOSING_EVIDENCE_STORAGE_FAILED'); }
    $audit = app(App\Services\AuditTrailService::class)->append('closing', 'closing.automatic_discovered', 'closing_discovery', $id, $actor->id, $source->company_id,
        after: ['source_id' => $source->id, 'version' => $source->version, 'checksum' => hash('sha256', $encrypted), 'status' => 'DISCOVERED']);
    $out = ['source' => $data['source'], 'at' => $data['at'], 'private_artifact_id' => $id, 'audit_id' => $audit,
        'reads' => [], 'candidate_entities' => array_values(array_filter(array_keys($data['entity_sets']), fn ($n) => preg_match('/Report|Financial|CashFlow|SQLQuer|U_GROUP|JournalEntr|ChartOfAccount/i', $n)))];
    foreach ($data['reads'] as $name => $read) {
        $out['reads'][$name] = array_intersect_key($read, array_flip(['status', 'reason', 'method']));
        if (isset($read['body'])) {
            $out['reads'][$name]['fields'] = array_keys($read['body']);
            if (isset($read['body']['value'])) { $out['reads'][$name]['row_count'] = count($read['body']['value']); $out['reads'][$name]['next_page'] = isset($read['body']['odata.nextLink']) || isset($read['body']['@odata.nextLink']); }
            if (str_starts_with($name, 'CompanyService_')) {
                $out['reads'][$name]['company_facts'] = array_intersect_key($read['body'], array_flip(['LocalCurrency', 'SystemCurrency', 'Version', 'CompanyDB', 'ChartofAccountsTemplate', 'MainCurrency']));
            }
            if ($name === 'SQLQueries') { $out['reads'][$name]['queries'] = array_map(fn ($q) => ['code' => $q['SqlCode'] ?? null, 'fields' => array_keys($q), 'sha256' => hash('sha256', json_encode($q, JSON_THROW_ON_ERROR))], $read['body']['value'] ?? []); }
        }
    }
} catch (Throwable $e) { $out = ['source_id' => $source->id, 'status' => 'VALIDATION BLOCKED', 'reason' => $e instanceof DomainException && preg_match('/^[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'CLOSING_DISCOVERY_REFUSED']; }
file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo json_encode($out, JSON_PRETTY_PRINT).PHP_EOL;
