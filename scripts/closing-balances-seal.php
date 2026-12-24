<?php

/** Local engineering evidence signature, never Finance approval or SAP report match. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 2) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]);
foreach (App\Models\Company::where('is_active', true)->pluck('id') as $company) {
    foreach (array_keys(App\Services\Closing\ClosingAccess::TABS) as $tab) { app(App\Services\Closing\ClosingAccess::class)->authorize($actor, $tab, [$company], true); }
}
$dir = __DIR__.'/../docs/evidence/closing/2026-12-18/balances-01';
if (is_file($dir.'/completion.json')) { exit(3); }
$read = fn ($name) => json_decode(file_get_contents($dir.'/'.$name), true, flags: JSON_THROW_ON_ERROR);
$tests = $read('test-summary.json'); $ownership = $read('ownership.json'); $actual = $read('actual-finance-completed.json'); $preserved = $read('prior-evidence-preservation.json');
$web = $read('web-runtime-readiness.json');
$indexed = $read('indexed-other-companies.json');
$managed = $read('pmi-managed-detail-integrity-final.json');
$prepared = $read('original-integrity-prepared.json');
foreach ([$indexed, $managed, $prepared] as $proof) {
    $unsignedProof = array_diff_key($proof, array_flip(['audit_id', 'authenticated']));
    $proofEvent = App\Models\AuditEvent::findOrFail($proof['audit_id']);
    if (! app(App\Services\AuditTrailService::class)->authenticate($proofEvent->id)
        || ! hash_equals($proofEvent->after_data['checksum'] ?? '', hash('sha256', json_encode($unsignedProof, JSON_THROW_ON_ERROR)))) { throw new DomainException('CLOSING_INDEX_AUDIT_INVALID'); }
}
if ($managed['final_status'] !== 'READY' || $managed['target'] !== 'balance:closing' || $managed['period'] !== '2026-11'
    || $indexed['baseline_audit_id'] !== $actual['audit_id']) { throw new DomainException('CLOSING_INDEX_ACTUAL_NOT_CHECKED'); }
foreach ($managed['observed_code_hashes'] as $name => $hash) {
    $path = $name === 'SnapshotEvidence' ? app_path('Services/Reconciliation/SnapshotEvidence.php') : app_path('Services/Closing/'.$name.'.php');
    if (! hash_equals($hash, hash_file('sha256', $path))) { throw new DomainException('CLOSING_MANAGED_OBSERVER_SUPERSEDED'); }
}
$indexedIds = [];
foreach ($indexed['companies'] as $company) {
    $original = collect($actual['companies'])->firstWhere('source_id', $company['source_id']);
    if (! $original || $original['source_version'] !== $company['source_version']) { throw new DomainException('CLOSING_INDEX_SOURCE_CHANGED'); }
    foreach (['opening', 'closing'] as $target) {
        $check = $company['checks'][$target]; $baseline = $original['periods']['2026-11']['detail'][$target];
        if (! $check['matched'] || $check['actual']['count'] !== $baseline['count']) { throw new DomainException('CLOSING_INDEX_DETAIL_MISMATCH'); }
        foreach (['report_total', 'filtered_total', 'page_subtotal'] as $key) {
            if (App\Services\Closing\ClosingDecimal::cmp($check['actual'][$key], $baseline[$key]) !== 0) { throw new DomainException('CLOSING_INDEX_DETAIL_MISMATCH'); }
        }
    }
    $indexedIds[] = $company['source_id'];
}
$original = collect($actual['companies'])->firstWhere('source_id', $managed['source_id']);
if (! $original || $original['source_version'] !== $managed['source_version'] || $managed['environment'] !== 'Production') { throw new DomainException('CLOSING_INDEX_SOURCE_CHANGED'); }
$baseline = $original['periods']['2026-11']['detail']['closing'];
if ($managed['result']['count'] !== $baseline['count']) { throw new DomainException('CLOSING_INDEX_DETAIL_MISMATCH'); }
foreach (['report_total', 'filtered_total', 'page_subtotal'] as $key) {
    if (App\Services\Closing\ClosingDecimal::cmp($managed['result'][$key], $baseline[$key]) !== 0) { throw new DomainException('CLOSING_INDEX_DETAIL_MISMATCH'); }
}
$indexedIds[] = $managed['source_id'];
$expectedIds = collect($actual['companies'])->filter(fn ($c) => isset($c['periods']))->pluck('source_id')->all();
sort($expectedIds); sort($indexedIds);
if ($indexedIds !== $expectedIds) { throw new DomainException('CLOSING_INDEX_SCOPE_INCOMPLETE'); }
if ($tests['unique_tests'] < 1 || $tests['passed'] !== $tests['unique_tests'] || ! $ownership['reverse_check_passed'] || $actual['official_sap_report_matched'] !== false || $actual['financial_approval'] !== false) { throw new DomainException('CLOSING_BALANCE_DELIVERY_NOT_READY'); }
if (! empty($preserved['changed']) || ($preserved['verified'] ?? 0) < 1) { throw new DomainException('CLOSING_PRIOR_EVIDENCE_CHANGED'); }
$unsigned = array_diff_key($actual, array_flip(['audit_id', 'authenticated']));
$event = App\Models\AuditEvent::findOrFail($actual['audit_id']);
if (! app(App\Services\AuditTrailService::class)->authenticate($event->id) || ! hash_equals($event->after_data['checksum'] ?? '', hash('sha256', json_encode($unsigned, JSON_THROW_ON_ERROR)))) { throw new DomainException('CLOSING_BALANCE_AUDIT_INVALID'); }
$captures = [];
foreach (glob($dir.'/*-completed-browser.json') as $browserFile) {
    $browser = json_decode(file_get_contents($browserFile), true, flags: JSON_THROW_ON_ERROR);
    if (! count($browser['checks']) || count(array_filter($browser['checks'], fn ($check) => ! $check['passed']))) { throw new DomainException('CLOSING_BROWSER_BALANCE_FAILED'); }
    $capture = $read($browser['capture']);
    if ($capture['final_status'] !== 'READY' || ! $capture['report']['cashReconciled']) { throw new DomainException('CLOSING_ACTUAL_DISPLAY_NOT_READY'); }
    $captures[$capture['source_id']] = $capture;
}
$checked = 0; $missing = [];
foreach ($actual['companies'] as $company) {
    if (($company['status'] ?? null) === 'SOURCE_MISSING') { $missing[] = $company['company']; continue; }
    if (! empty($company['issues']) || count($company['periods']) !== 2 || count($company['history']) !== 1 || ! $company['history'][0]['complete']) { throw new DomainException('CLOSING_BALANCE_HISTORY_NOT_CHECKED'); }
    $capture = $captures[$company['source_id']] ?? null;
    if (! $capture || $capture['source_version'] !== $company['source_version'] || $capture['environment'] !== 'Production') { throw new DomainException('CLOSING_ACTUAL_DISPLAY_NOT_CHECKED'); }
    foreach (['opening', 'netCash', 'closing'] as $key) {
        if (App\Services\Closing\ClosingDecimal::cmp($capture['report'][$key], $company['periods'][$capture['period']][$key]) !== 0) { throw new DomainException('CLOSING_ACTUAL_DISPLAY_AMOUNT_CHANGED'); }
    }
    $previous = null;
    foreach ($company['periods'] as $period) {
        if (! $period['cfReady'] || ! $period['cashReconciled'] || $period['opening'] === null || $period['closing'] === null
            || App\Services\Closing\ClosingDecimal::cmp(App\Services\Closing\ClosingDecimal::add(App\Services\Closing\ClosingDecimal::add($period['opening'], $period['netCash']), $period['adjustment']), $period['closing']) !== 0) { throw new DomainException('CLOSING_BALANCE_EQUATION_FAILED'); }
        if ($previous !== null && App\Services\Closing\ClosingDecimal::cmp($previous, $period['opening']) !== 0) { throw new DomainException('CLOSING_BALANCE_MONTH_CONTINUITY_FAILED'); }
        foreach (['opening', 'closing'] as $balance) {
            if (App\Services\Closing\ClosingDecimal::cmp($period['detail'][$balance]['report_total'], $period[$balance]) !== 0
                || App\Services\Closing\ClosingDecimal::cmp($period['detail'][$balance]['filtered_total'], $period[$balance]) !== 0) { throw new DomainException('CLOSING_BALANCE_DETAIL_FAILED'); }
        }
        $previous = $period['closing']; $checked++;
    }
}
if ($checked === 0) { throw new DomainException('CLOSING_BALANCE_NO_ACTUAL_CHECK'); }
$files = [];
foreach (array_merge($ownership['modified'], $ownership['new']) as $entry) {
    $path = __DIR__.'/../'.$entry['path'];
    if (! hash_equals($entry['sha256'], hash_file('sha256', $path))) { throw new DomainException('CLOSING_OWNED_SOURCE_CHANGED'); }
    $files[$entry['path']] = $entry['sha256'];
}
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
    if (! $file->isFile() || in_array($file->getFilename(), ['delivery-manifest.json', 'completion.json'], true)) { continue; }
    $path = 'docs/evidence/closing/2026-12-18/balances-01/'.str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
    $files[$path] = hash_file('sha256', $file->getPathname());
}
ksort($files);
$manifest = ['at' => gmdate('c'), 'basis' => 'Exact Closing calculation and source-history recovery; independent SAP official report reconciliation remains open.', 'tests' => $tests['unique_tests'], 'assertions' => $tests['assertions'], 'actual_company_periods_checked' => $checked, 'missing_source_companies' => $missing,
    'official_sap_report_matched' => false, 'financial_approval' => false, 'sap_business_or_configuration_writes' => 0, 'schema_change' => false, 'local_http_status' => $web['status'], 'browser_http_login_verified' => false, 'files' => $files];
$bytes = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
file_put_contents($dir.'/delivery-manifest.json', $bytes, LOCK_EX);
$status = $web['status'] !== 'HTTP_PUBLIC_ENDPOINTS_AVAILABLE' ? 'BALANCE_CALCULATION_CHECKED_HTTP_AND_FINANCE_REVIEW_OPEN' : 'BALANCE_CALCULATION_CHECKED_FINANCE_RECONCILIATION_OPEN';
$id = app(App\Services\AuditTrailService::class)->append('closing', 'closing.balance_recovery_handover_recorded', 'closing_delivery', null, $actor->id,
    after: ['checksum' => hash('sha256', $bytes), 'status' => $status, 'counts' => ['tests' => $tests['unique_tests'], 'actual_company_periods' => $checked]]);
$out = ['at' => gmdate('c'), 'status' => $status, 'audit_id' => $id, 'authenticated' => app(App\Services\AuditTrailService::class)->authenticate($id), 'manifest_sha256' => hash('sha256', $bytes),
    'official_sap_report_matched' => false, 'financial_approval' => false, 'sap_business_or_configuration_writes' => 0, 'schema_change' => false, 'local_http_status' => $web['status'], 'browser_http_login_verified' => false];
file_put_contents($dir.'/completion.json', json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
