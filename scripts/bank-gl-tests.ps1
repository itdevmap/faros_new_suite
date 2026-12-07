$ErrorActionPreference = 'Stop'
$taskRoot = Split-Path $PSScriptRoot -Parent
Set-Location -LiteralPath (Join-Path $taskRoot 'faros-app')
# Another documented task owns a mutating fixture suite on this SAME Testing DB.
# Wait for its process rather than killing it or running two financial fixtures together.
while (@(Get-CimInstance Win32_Process | Where-Object { $_.Name -like 'php*' -and $_.CommandLine -like '*phpunit*' }).Count -gt 0) { Start-Sleep -Seconds 2 }
Start-Sleep -Seconds 2
if (@(Get-CimInstance Win32_Process | Where-Object { $_.Name -like 'php*' -and $_.CommandLine -like '*phpunit*' }).Count -gt 0) { throw 'Another fixture suite started; run sequentially.' }
& php vendor/phpunit/phpunit/phpunit '--filter=test_partial_and_multiple_final_allocations_count_once_while_draft_does_not|test_matching_explanations_authenticate_current_run_and_do_not_reuse_older_cutoff' --log-junit ../docs/evidence/bank-gl/2026-11-22/tests-analysis-corrected.xml *> ../docs/evidence/bank-gl/2026-11-22/tests-analysis-corrected.log
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
& php vendor/phpunit/phpunit/phpunit '--filter=test_verified_cutoff_requires_exact_statement_and_historical_gl|test_main_monitoring_dashboard_includes_portfolio_but_bank_workspace_does_not_and_no_finance_is_written|test_hash_chain_is_valid_for_ordered_changes_and_refuses_sensitive_metadata|test_database_triggers_block_query_builder_update_and_delete_without_model_bypass|test_audit_key_rotation_verifies_retained_previous_keys_without_rewriting_history|DashboardOperationalControlsTest' --log-junit ../docs/evidence/bank-gl/2026-11-22/tests-dependencies-final.xml *> ../docs/evidence/bank-gl/2026-11-22/tests-dependencies-final.log
exit $LASTEXITCODE
