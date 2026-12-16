<?php
// Read-only, allowlisted MAP Production evidence. Never dispatch jobs or start workers.
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || !$app->environment('local') || config('database.connections.mysql.database') !== 'faros_phase01_local') exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\DB::statement('SET SESSION TRANSACTION READ ONLY');
$actor = App\Models\User::findOrFail(4);
$source = App\Models\SapDataSource::findOrFail(4);
if ($source->company_id !== 4 || $source->environment !== 'Production' || App\Models\Company::findOrFail(4)->company_code !== 'MAP') exit(3);
app(App\Services\AccessControl::class)->authorize($actor, 'bank.match.view', 4);
$mode = $argv[1] ?? 'inventory';
if (!in_array($mode, ['inventory', 'currency'], true)) exit(2);
if ($mode === 'currency') {
    $proof = Illuminate\Support\Facades\DB::transaction(function () use ($actor) {
        $out = ['at_wib'=>now('Asia/Jakarta')->toIso8601String(), 'source_id'=>4, 'environment'=>'Production', 'configured_local_currency'=>config('sap.local_currencies.4'), 'local_currency_entry_present'=>array_key_exists(4,config('sap.local_currencies',[])), 'accounts'=>[]];
        foreach (App\Models\BankAccount::where('company_id',4)->where('sap_data_source_id',4)->where('environment','Production')->where('is_active',true)->orderBy('id')->get() as $a) {
            app(App\Services\AccessControl::class)->authorize($actor,'bank.match.view',4);
            $e = app(App\Services\Reconciliation\SnapshotEvidence::class)->readBank('b61078dc-dbaa-4681-a623-96f8b8325132', $a->id, '2026-12-10');
            $coa = collect($e['objects']['ChartOfAccounts'])->firstWhere('Code', $a->gl_account);
            $row = ['account_id'=>$a->id, 'gl_mapping'=>$a->gl_account, 'bank_currency'=>$a->currency_code, 'coa_found'=>(bool)$coa, 'coa_currency_fields'=>array_intersect_key($coa??[],array_flip(['Currency','AcctCurrency'])), 'snapshot_authenticated'=>true, 'activity_start'=>app(App\Services\Reconciliation\SapActivityWindow::class)->start($e), 'matching_gl_lines'=>0, 'line_currency_counts'=>[]];
            foreach ($e['objects']['JournalEntries'] as $je) {
                $date=substr($je['ReferenceDate']??'',0,10);
                if ($date < $row['activity_start'] || $date > '2026-12-10') continue;
                foreach ($je['JournalEntryLines']??[] as $line) {
                    if (($line['AccountCode']??null)!==$a->gl_account) continue;
                    $row['matching_gl_lines']++;
                    $key = array_key_exists('FCCurrency',$line) ? ($line['FCCurrency']===null?'NULL':($line['FCCurrency']===''?'EMPTY':$line['FCCurrency'])) : 'ABSENT';
                    $row['line_currency_counts'][$key]=($row['line_currency_counts'][$key]??0)+1;
                }
            }
            try { $lines=app(App\Services\Reconciliation\BankReconciliation::class)->lines($e,$a,'2026-12-10'); $row['original_engine']=['status'=>'passed','lines'=>count($lines)]; }
            catch (DomainException $error) { $row['original_engine']=['status'=>'blocked','reason'=>$error->getMessage()]; }
            $statement=App\Models\ApprovedStatementSnapshot::where('bank_account_id',$a->id)->orderByDesc('period_end')->firstOrFail();
            $s=App\Models\BankStatement::findOrFail($statement->bank_statement_id);
            $checked=app(App\Services\Parsing\StatementEvidence::class)->check($s);
            $row['statement']=['status'=>$s->status,'validated'=>$checked['validation']['validated'],'rows'=>count($checked['rows']),'snapshot_hash_valid'=>hash_equals($statement->content_hash,app(App\Services\Reconciliation\SnapshotEvidence::class)->hash($statement->payload))];
            $transactions=App\Models\BankTransaction::where('bank_account_id',$a->id)->get();
            $banks=app(App\Services\Reconciliation\BankReconciliation::class)->bankBatch($transactions,'2026-12-10');
            $row['canonical_bank_rows_verified']=count($banks);
            $out['accounts'][]=$row;
            unset($e,$checked,$banks,$transactions);
        }
        return $out;
    });
    Illuminate\Support\Facades\Http::assertNothingSent();
    $proof['sap_http']=0;
    $dir=__DIR__.'/../docs/evidence/map-bank-not-analyzed/2026-12-15';
    if (!is_dir($dir)) mkdir($dir,0700,true);
    file_put_contents($dir.'/currency-proof-'.gmdate('His').'.json',json_encode($proof,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode($proof,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
}
$out = Illuminate\Support\Facades\DB::transaction(function () use ($actor, $source) {
    $db = Illuminate\Support\Facades\DB::class;
    $out = ['at_wib' => now('Asia/Jakarta')->toIso8601String(), 'company_id' => 4, 'source_id' => 4, 'source_version' => $source->version, 'environment' => 'Production', 'inspection_actor_id' => 4,
        'migration_count' => $db::table('migrations')->count(), 'read_only' => $db::selectOne('SELECT @@session.transaction_read_only AS ro')->ro,
        'worker' => app(App\Services\Reconciliation\ReconciliationRuntime::class)->worker(), 'supervisor' => app(App\Services\ManagedWorkerSupervisor::class)->state('reconciliation'),
        'cooperative_stop' => is_file(app(App\Services\Reconciliation\ReconciliationRuntime::class)->path().'.stop'), 'accounts' => []];
    $out['snapshots'] = App\Models\SapSnapshot::where('company_id', 4)->where('sap_data_source_id', 4)->where('environment', 'Production')->orderByDesc('captured_at')->limit(4)->get(['id','sap_data_source_id','environment','period_start','period_end','captured_at'])->toArray();
    $automation = app(App\Services\Reconciliation\BankMatchingAutomation::class);
    $out['automation'] = ['feature_matching' => config('v2.matching'), 'feature_automatic' => config('v2.automatic_approval'), 'available_for_source' => $automation->available(4)];
    $policy = $automation->policy();
    $out['automation']['directive'] = $policy ? ['event_id' => $policy['event']->id, 'enabled' => $policy['definition']['enabled'], 'executor_id' => $policy['definition']['executor_id']] : null;
    foreach (App\Models\BankAccount::where('company_id', 4)->where('sap_data_source_id', 4)->where('environment', 'Production')->where('is_active', true)->orderBy('id')->get() as $account) {
        app(App\Services\AccessControl::class)->authorize($actor, 'bank.match.view', $account->company_id);
        $a = ['account_id' => $account->id, 'bank' => $account->bank_code, 'tail' => $account->last_six, 'currency' => $account->currency_code];
        $statements = App\Models\ApprovedStatementSnapshot::where('bank_account_id', $account->id)->orderByDesc('period_end')->get();
        $a['statements'] = $statements->map(fn ($s) => $s->only(['id','bank_statement_id','period_start','period_end','approved_at']))->all();
        $tx = App\Models\BankTransaction::where('company_id', 4)->where('environment', 'Production')->where('bank_account_id', $account->id)->orderBy('transaction_date')->get();
        $states = App\Models\BankMatchCurrent::whereIn('bank_transaction_id', $tx->pluck('id'))->get()->keyBy('bank_transaction_id');
        app(App\Services\Reconciliation\BankMatchingState::class)->verifyMany($states);
        $a['transactions'] = $tx->count(); $a['first_date'] = $tx->first()?->transaction_date; $a['last_date'] = $tx->last()?->transaction_date;
        $a['label_counts'] = []; $a['current_state_counts'] = []; $a['current_result_reasons'] = []; $a['current_run_ids'] = [];
        foreach ($tx as $t) {
            $s = $states->get($t->id);
            $r = $s?->bank_match_result_id ? App\Models\BankMatchResult::findOrFail($s->bank_match_result_id) : null;
            $status = $s?->workflow_status === 'ON_HOLD' ? 'ON_HOLD' : ($s?->matching_status ?? 'UNMATCHED');
            $label = $status === 'UNMATCHED' && !$r ? 'Belum dianalisis' : $status;
            $a['label_counts'][$label] = ($a['label_counts'][$label] ?? 0) + 1;
            $stateKey = $s ? $s->matching_status.'|'.$s->workflow_status.'|'.($s->bank_match_result_id ? 'HAS_RESULT' : 'NO_RESULT') : 'MISSING_CURRENT';
            $a['current_state_counts'][$stateKey] = ($a['current_state_counts'][$stateKey] ?? 0) + 1;
            if ($r) {
                app(App\Services\Reconciliation\SmartBankMatching::class)->resultIntegrity($r);
                $a['current_result_reasons'][$r->reason_code] = ($a['current_result_reasons'][$r->reason_code] ?? 0) + 1;
                $a['current_run_ids'][$r->bank_matching_run_id] = ($a['current_run_ids'][$r->bank_matching_run_id] ?? 0) + 1;
            }
        }
        $runs = App\Models\BankMatchingRun::where('company_id', 4)->where('sap_data_source_id', 4)->where('environment', 'Production')->where('bank_account_id', $account->id)->orderByDesc('generation')->limit(8)->get();
        $a['runs'] = [];
        foreach ($runs as $run) {
            app(App\Services\Reconciliation\SmartBankMatching::class)->runIntegrity($run);
            $failed = App\Models\AuditEvent::where('action','matching.failed')->where('entity_id',$run->id)->orderByDesc('sequence')->first();
            $failedProof = $failed ? ['id'=>$failed->id,'at'=>$failed->occurred_at,'status'=>$failed->after_data['status']??null,'reason'=>$failed->after_data['reason_code']??null,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($failed->id)] : null;
            $a['runs'][] = $run->only(['id','sap_snapshot_id','cutoff','generation','source_version','status','processed','total','error_code','created_at','started_at','completed_at']) + ['proof_authenticated' => true, 'failure_proof'=>$failedProof, 'immutable_results' => App\Models\BankMatchResult::where('bank_matching_run_id', $run->id)->count(), 'automatic_state' => $automation->state($run->id)];
        }
        $a['immutable_results_all_runs'] = App\Models\BankMatchResult::where('company_id', 4)->whereIn('bank_transaction_id', $tx->pluck('id'))->count();
        $events = App\Models\AuditEvent::where('company_id', 4)->where('entity_type', 'bank_account')->where('entity_id', (string) $account->id)->where('action', 'matching.automation_publication_blocked')->orderByDesc('sequence')->limit(6)->get();
        $a['publication_blocks'] = [];
        foreach ($events as $e) $a['publication_blocks'][] = ['id'=>$e->id,'at'=>$e->occurred_at,'reason'=>$e->after_data['reason_code'] ?? null,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($e->id)];
        $a['current_proofs_authenticated'] = $states->count();
        $out['accounts'][] = $a;
    }
    $out['queue_summary'] = $db::table('jobs')->whereIn('queue', ['bank_matching','reconciliation_batches'])->selectRaw('queue, count(*) AS total, min(created_at) AS oldest_created_unix, sum(reserved_at IS NOT NULL) AS reserved')->groupBy('queue')->get()->all();
    $out['jobs'] = [];
    foreach ($db::table('jobs')->whereIn('queue', ['bank_matching','reconciliation_batches'])->orderBy('id')->get(['id','queue','created_at','available_at','reserved_at','attempts','payload']) as $j) {
        $p = json_decode($j->payload, true, flags: JSON_THROW_ON_ERROR);
        $command = $p['data']['command'] ?? '';
        preg_match('/s:8:"sourceId";i:(\d+);/', $command, $sm);
        preg_match('/s:9:"accountId";(?:i:(\d+);|N;)/', $command, $am);
        $out['jobs'][] = ['id'=>$j->id,'queue'=>$j->queue,'job'=>$p['data']['commandName']??$p['displayName']??null,'source_id'=>isset($sm[1])?(int)$sm[1]:null,'account_id'=>isset($am[1])?(int)$am[1]:null,'created_unix'=>$j->created_at,'available_unix'=>$j->available_at,'reserved_unix'=>$j->reserved_at,'attempts'=>$j->attempts];
    }
    $out['failed_jobs'] = [];
    foreach ($db::table('failed_jobs')->whereIn('queue', ['bank_matching','reconciliation_batches'])->orderByDesc('failed_at')->limit(12)->get(['uuid','failed_at','queue','payload','exception']) as $j) {
        $p = json_decode($j->payload, true);
        preg_match('/(?:SQLSTATE\[[A-Z0-9]+\]|BANK_[A-Z_]+|AUTOMATION_[A-Z_]+|MaxAttemptsExceededException|TimeoutExceededException)/', $j->exception, $m);
        $out['failed_jobs'][] = ['id'=>$j->uuid,'at'=>$j->failed_at,'queue'=>$j->queue,'job'=>$p['displayName']??null,'reason'=>$m[0]??'SANITIZED_OTHER'];
    }
    return $out;
});
Illuminate\Support\Facades\Http::assertNothingSent();
$out['sap_http'] = 0;
$dir = __DIR__.'/../docs/evidence/map-bank-not-analyzed/2026-12-15';
if (!is_dir($dir)) mkdir($dir, 0700, true);
$path = $dir.'/inspection-'.gmdate('His').'.json';
file_put_contents($path, json_encode($out, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo json_encode(['evidence'=>basename($path)] + $out, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
