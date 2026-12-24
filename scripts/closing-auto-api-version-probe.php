<?php
/** Same approved host/company/session credentials, alternate supported OData version; no saved config edit. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 4 || ! ctype_digit($argv[3])) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]); $s = App\Models\SapDataSource::findOrFail($argv[2]);
app(App\Services\AccessControl::class)->authorize($actor, 'sap.connection.manage');
app(App\Services\Closing\ClosingAccess::class)->authorize($actor, 'profit-loss', [$s->company_id], true);
$out = ['at' => gmdate('c'), 'source_id' => $s->id, 'source_version' => $s->version, 'company_db' => $s->company_db, 'environment' => $s->environment,
    'journal_id' => (int)$argv[3], 'stored_source_changed' => false, 'variants' => []];
foreach (['v1', 'v2'] as $version) {
    $probe = clone $s; $probe->base_url = preg_replace('~/v[12]$~D', '/'.$version, $s->base_url);
    try {
        $row = app(App\Services\Sap\SapClient::class)->session($probe, function ($client) use ($probe, $argv) {
            $body = App\Support\DecimalJson::decode($client->send($probe, 'GET', 'JournalEntries', ['$select' => 'JdtNum,OriginalJournal,Original,DocumentType,ReferenceDate', '$filter' => 'JdtNum eq '.(int)$argv[3], '$top' => 1])->body());
            return $body['value'][0] ?? null;
        });
        $out['variants'][$version] = ['found' => $row !== null, 'fields_present' => array_keys($row ?? []), 'original_journal' => $row['OriginalJournal'] ?? null,
            'document_type' => $row['DocumentType'] ?? null, 'posting_date' => isset($row['ReferenceDate']) ? substr($row['ReferenceDate'],0,10) : null];
    } catch (DomainException $e) { $out['variants'][$version] = ['reason' => $e->getMessage()]; }
}
if ($s->fresh()->only(['company_id','environment','company_db','version','base_url','is_active']) !== $s->only(['company_id','environment','company_db','version','base_url','is_active'])) { throw new DomainException('CLOSING_SOURCE_CHANGED'); }
app(App\Services\Closing\ClosingAccess::class)->authorize($actor, 'profit-loss', [$s->company_id], true);
$out['audit_id'] = app(App\Services\AuditTrailService::class)->append('closing', 'closing.api_version_probe', 'sap_data_source', $s->id, $actor->id, $s->company_id,
    after: ['source_id' => $s->id, 'version' => $s->version, 'checksum' => hash('sha256', json_encode($out, JSON_THROW_ON_ERROR)), 'status' => 'READ_ONLY_DIAGNOSTIC']);
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
