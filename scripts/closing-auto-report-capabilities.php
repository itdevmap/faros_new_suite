<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 2) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]); $out = [];
foreach (App\Models\SapDataSource::where('is_active', true)->get() as $s) {
    app(App\Services\Closing\ClosingAccess::class)->authorize($actor, 'profit-loss', [$s->company_id], true);
    $f = app(App\Services\Closing\ClosingFactStore::class)->current($s);
    $d = $f->facts; $names = [];
    $doc = simplexml_load_string($d['metadata_xml'], SimpleXMLElement::class, LIBXML_NONET);
    foreach ($doc->xpath('//*[local-name()="FunctionImport"]') as $op) {
        $name = (string) $op['Name'];
        if (preg_match('/Profit|Balance|FinancialReport|GeneralLedger|CashFlow|Report/i', $name)) {
            $a = $op->attributes('http://schemas.microsoft.com/ado/2007/08/dataservices/metadata');
            $names[$name] = ['method' => (string)($a['HttpMethod'] ?? ''), 'return_type' => (string)$op['ReturnType']];
        }
    }
    $out[] = ['source' => $s->only(['id', 'company_id', 'environment', 'company_db', 'version']), 'facts_id' => $f->id,
        'matching_entities' => array_filter($d['entity_sets'], fn($v,$k) => preg_match('/Profit|Balance|FinancialReport|GeneralLedger|CashFlow|Report/i', $k), ARRAY_FILTER_USE_BOTH),
        'matching_operations' => $names, 'executed_additional_sap_operations' => false];
}
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
