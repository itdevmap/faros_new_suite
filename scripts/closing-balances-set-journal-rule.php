<?php

/** Apply explicit Finance instruction to FAROS only; no SAP write or role grant. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || $app->configurationIsCached() || count($argv) !== 6 || ! preg_match('/^[A-Z0-9_]{8,100}$/D', $argv[4]) || ! preg_match('/^[a-z0-9-]+$/D', $argv[5])) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]); $source = App\Models\SapDataSource::findOrFail($argv[2]);
app(App\Services\AccessControl::class)->authorize($actor, 'sap.connection.manage');
foreach (array_keys(App\Services\Closing\ClosingAccess::TABS) as $tab) { app(App\Services\Closing\ClosingAccess::class)->authorize($actor, $tab, [$source->company_id], true); }
$maximum = App\Services\Closing\ClosingDecimal::of($argv[3], negative: false);
$currency = app(App\Services\Closing\ClosingFactStore::class)->currency($source);
if (! $currency || App\Services\Closing\ClosingDecimal::cmp($maximum, '0') <= 0) { throw new DomainException('CLOSING_JOURNAL_POLICY_INVALID'); }
$file = __DIR__.'/../docs/evidence/closing/2026-12-18/balances-01/'.$argv[5].'.json'; if (is_file($file)) { exit(3); }
$env = fopen($app->environmentFilePath(), 'c+'); if (! $env || ! flock($env, LOCK_EX)) { throw new DomainException('CLOSING_PRIVATE_CONFIG_LOCK_REQUIRED'); }
try {
    $before = stream_get_contents($env);
    if (preg_match('/^FAROS_CLOSING_JOURNAL_BALANCE_RULES\s*=/m', $before) || config('closing.journal_balance_rules')) { throw new DomainException('CLOSING_EXISTING_JOURNAL_RULE_REVIEW_REQUIRED'); }
    $definition = ['sap_data_source_id' => $source->id, 'company_id' => $source->company_id, 'source_version' => $source->version, 'environment' => $source->environment, 'company_db' => $source->company_db,
        'currency' => $currency, 'maximum_difference' => $maximum, 'finance_reference' => $argv[4]];
    $id = app(App\Services\AuditTrailService::class)->append('closing', 'closing.journal_balance_rule_configured', 'sap_data_source', $source->id, $actor->id, $source->company_id,
        after: ['source_id' => $source->id, 'checksum' => hash('sha256', json_encode($definition, JSON_THROW_ON_ERROR)), 'status' => 'FINANCE_VALIDATION_RULE_ONLY']);
    $rule = $definition + ['audit_id' => $id];
    config(['closing.journal_balance_rules' => [$source->id => $rule]]);
    app(App\Services\Closing\ClosingJournalBalancePolicy::class)->forSource($source);
    $line = 'FAROS_CLOSING_JOURNAL_BALANCE_RULES=\''.json_encode([$source->id => $rule], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_HEX_APOS).'\'';
    fseek($env, 0, SEEK_END);
    $append = (str_ends_with($before, "\n") ? '' : PHP_EOL).$line.PHP_EOL;
    if (fwrite($env, $append) !== strlen($append)) { throw new DomainException('CLOSING_PRIVATE_CONFIG_WRITE_FAILED'); }
    fflush($env);
    $out = ['at' => gmdate('c'), 'rule' => $rule, 'authenticated' => app(App\Services\AuditTrailService::class)->authenticate($id), 'private_config_change' => 'Appended only task-owned FAROS_CLOSING_JOURNAL_BALANCE_RULES line; no other environment content logged or changed.', 'sap_business_or_configuration_writes' => 0, 'financial_workflow_approval' => false];
    file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
} finally { flock($env, LOCK_UN); fclose($env); }
