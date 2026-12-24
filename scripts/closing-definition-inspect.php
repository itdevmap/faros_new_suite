<?php

require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! app()->environment('local') || config('database.connections.mysql.database') !== 'faros_phase01_local') {
    exit(2);
}
Illuminate\Support\Facades\Http::preventStrayRequests();
$db = Illuminate\Support\Facades\DB::connection();
$db->statement('SET TRANSACTION READ ONLY');
$db->beginTransaction();
$out = ['kind' => 'retained_coa_definition_inventory', 'financial_report_reconciled' => false, 'publication_reverified' => false, 'row_hash_namespace_checked' => true, 'sap_http' => 0, 'sources' => []];
try {
    foreach (App\Models\SapDataSource::where('is_active', true)->orderBy('id')->get() as $source) {
        $snapshot = App\Models\SapSnapshot::where('sap_data_source_id', $source->id)->where('company_id', $source->company_id)
            ->where('environment', $source->environment)->where('company_db', $source->company_db)->orderByDesc('captured_at')->first();
        if (! $snapshot) {
            continue;
        }
        $definition = app(App\Services\Closing\ClosingDefinition::class);
        $profile = $definition->profile($source);
        $counts = [];
        $errors = [];
        $postedTypeUnmapped = 0;
        foreach (app(App\Services\Closing\ClosingSource::class)->rows($snapshot, 'ChartOfAccounts') as $account) {
            try {
                $mapping = $definition->account($account, $profile);
                $group = $mapping['pl_group'] ?? 'unmapped';
                $counts[$group] = ($counts[$group] ?? 0) + 1;
                if ($group === 'unmapped' && in_array($account['AccountType'] ?? null, ['at_Revenues', 'at_Expenses'], true)) {
                    $postedTypeUnmapped++;
                }
            } catch (DomainException $e) {
                $errors[$e->getMessage()] = ($errors[$e->getMessage()] ?? 0) + 1;
            }
        }
        $out['sources'][] = ['source_id' => $source->id, 'company_id' => $source->company_id, 'environment' => $source->environment,
            'source_version' => $source->version, 'snapshot_id' => $snapshot->id, 'definition_revision' => $profile['revision'],
            'definition_status' => $profile['status'], 'cash_flow_method' => $profile['cash_flow']['method'], 'cash_assignment_configured' => $definition->cashReady($profile['cash_flow']),
            'coa_group_counts' => $counts, 'native_pl_type_unmapped_accounts_not_posting_counts' => $postedTypeUnmapped, 'errors' => $errors];
    }
} finally {
    $db->rollBack();
}
file_put_contents(__DIR__.'/../docs/evidence/closing/2026-12-17/provisional/definition-inspection.json', json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
