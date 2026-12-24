<?php
/** Inspect financial/grouping candidate SCHEMA only. Never reads HR/employee rows. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 2) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]); $out = [];
foreach (App\Models\SapDataSource::where('is_active', true)->get() as $s) {
    app(App\Services\Closing\ClosingAccess::class)->authorize($actor, 'profit-loss', [$s->company_id], true);
    $f = app(App\Services\Closing\ClosingFactStore::class)->current($s);
    $doc = simplexml_load_string($f->facts['metadata_xml'], SimpleXMLElement::class, LIBXML_NONET);
    $types = [];
    foreach ($doc->xpath('//*[local-name()="EntityType" or local-name()="ComplexType"]') as $type) {
        $name = (string)$type->xpath('..')[0]['Namespace'].'.'.(string)$type['Name']; $props = [];
        foreach ($type->xpath('./*[local-name()="Property"]') as $p) { $props[(string)$p['Name']] = (string)$p['Type']; }
        $types[$name] = ['base' => (string)$type['BaseType'], 'properties' => $props];
    }
    $resolve = function (string $name, array $seen = []) use (&$resolve, $types): array {
        if (! isset($types[$name]) || isset($seen[$name]) || count($seen) > 20) { return []; }
        $seen[$name] = true; $type = $types[$name];
        return array_replace($type['base'] ? $resolve($type['base'], $seen) : [], $type['properties']);
    };
    $masters = [];
    foreach ($f->facts['entity_sets'] as $name => $type) {
        if (preg_match('/^U_.*(GROUP|LABA|PNL|PROFIT|COST|COA|ACCOUNT)/i', $name)) {
            $masters[$name] = ['properties' => $resolve($type), 'rows_read' => false, 'pnl_classification_verified' => false];
        }
    }
    app(App\Services\Closing\ClosingAccess::class)->authorize($actor, 'profit-loss', [$s->company_id], true);
    $out[] = ['source_id' => $s->id, 'company_db' => $s->company_db, 'environment' => $s->environment, 'source_version' => $s->version,
        'facts_id' => $f->id, 'masters' => $masters, 'note' => 'Names/schema alone cannot prove a P&L grouping master. HR rows are outside this financial schema review.'];
}
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
