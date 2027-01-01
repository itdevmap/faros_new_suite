<?php

namespace App\Services\Reporting;

use App\Models\{ReconciliationCase, SapDataSource, SapSnapshot};
use App\Services\Reconciliation\BankDisplayReadScope;
use App\Services\Reconciliation\DocumentAnalysisPeriod;
use Illuminate\Support\Facades\{Cache, Crypt, DB, File, Schema, Storage};

/** Fresh, complete dependency digests for display only. Never financial evidence. */
class DashboardDisplayVersion
{
    private array $columns = [];
    private array $guards = [];
    public function read(string $kind, array $input): string
    {
        $consolidation = $kind === 'bank_consolidation';
        $kind = $consolidation ? 'financial' : $kind;
        $this->columns = [];
        if (DB::connection()->getDriverName() === 'mysql') {
            $columns = DB::table('information_schema.columns')->where('table_schema', DB::getDatabaseName())
                ->orderBy('table_name')->orderBy('ordinal_position')
                ->get(['table_name as owner_table', 'column_name as field_name']);
            foreach ($columns as $column) {
                $this->columns[$column->owner_table][] = $column->field_name;
            }
        }
        $this->guards = app(DashboardVersionGuards::class)->read();
        $companies = $input['company_ids'];
        if ($kind === 'financial') {
            $auditEntities=null;
            $accounts=DB::table('bank_accounts')->whereIn('company_id',$companies)->where('environment',$input['environment'])->select('id');
            $relatedSnapshots=DB::table('bank_allocations')->whereIn('bank_transaction_id',DB::table('bank_transactions')->whereIn('bank_account_id',$accounts)->select('id'))->select('reconciliation_snapshot_id');
            $companies=array_merge($companies,DB::table('reconciliation_snapshots')->whereIn('id',$relatedSnapshots)->pluck('company_id')->all());
            foreach (DB::table('holding_payment_links')->where('environment',$input['environment'])->where(fn($q)=>$q->whereIn('company_id',$input['company_ids'])->orWhereIn('holding_company_id',$input['company_ids']))->get(['company_id','holding_company_id']) as $link) { $companies=array_merge($companies,[$link->company_id,$link->holding_company_id]); }
            $cases = ReconciliationCase::whereIn('company_id', $companies)->where('environment', $input['environment']);
            if ($consolidation) { $cases->withoutGlobalScope('workspace_source'); }
            foreach ($cases->get(['payload']) as $case) { $companies = array_merge($companies, $case->payload['company_ids'] ?? []); }
            foreach (DB::table('cash_workflows')->where('environment',$input['environment'])->where(fn ($q) => $q->whereIn('company_id', $input['company_ids'])->orWhereIn('counterparty_company_id', $input['company_ids']))->get(['company_id', 'counterparty_company_id']) as $workflow) {
                $companies = array_merge($companies, [$workflow->company_id, $workflow->counterparty_company_id]);
            }
            $companies = array_values(array_unique(array_filter($companies)));
        }
        $sourceQuery = SapDataSource::whereIn('company_id', $companies)->where('environment', $input['environment'])
            ->when($kind==='portfolio'&&($input['source_id']??null),fn($q)=>$q->whereKey($input['source_id']));
        if ($consolidation) { $sourceQuery->withoutGlobalScope('workspace_source')->orderBy('id'); }
        $sources = $sourceQuery->pluck('id');
        $snapshotQuery = SapSnapshot::whereIn('sap_data_source_id', $sources);
        if ($consolidation) {
            // The job has no HTTP source attributes. Use the same explicitly
            // authorized company/partition evidence and ordering in both runtimes.
            $snapshotQuery->withoutGlobalScope('workspace_source')->where('environment', $input['environment'])->orderBy('id');
        }
        $snapshots = $snapshotQuery->pluck('id');
        $parts = [];
        foreach (['sap_data_sources', 'sap_sync_runs', 'sap_snapshots'] as $table) {
            $parts[$table] = $this->digest($table, \App\Services\Sap\SapPublicationPurpose::nativeMetadata(
                DB::table($table)->whereIn($table === 'sap_data_sources' ? 'id' : 'sap_data_source_id', $sources), $table
            ));
        }
        // The management/cash calculation consumes raw snapshot evidence. The
        // native portfolio consumes only the signed analysis + immutable index;
        // its publication/source/run/manifest bindings are authenticated below.
        if ($kind === 'financial') {
            if ($this->guards['sap'] ?? false) {
                // The original worker still verifies the complete evidence. SQL
                // guards prevent logical updates/deletes; every insert/storage
                // transition advances the authoritative PARENT source generation.
                $parts['snapshot_generation'] = \App\Services\Sap\SapPublicationPurpose::nativeGeneration($sources);
            } else {
                foreach ($snapshots as $id) { $parts['snapshot_rows'][$id] = app(BankDisplayReadScope::class)->fingerprint($id); }
            }
        }
        $entities = $snapshots->all();
        foreach (['ar', 'ap'] as $module) {
            $runs = DB::table($module.'_analysis_runs')->whereIn('sap_data_source_id', $sources);
            if (empty($input['period_start'])) { DocumentAnalysisPeriod::fullRuns($runs, $module); }
            $ids = (clone $runs)->pluck('id');
            $entities = array_merge($entities, $ids->all());
            $parts[$module.'_runs'] = $this->digest($module.'_analysis_runs', clone $runs);
            $selected = [];
            foreach ($sources as $sourceId) {
                $snapshot = \App\Models\SapSnapshot::query()->where('sap_data_source_id', $sourceId)->where('period_start', '<=', $input['cutoff'])->where('period_end', '>=', $input['cutoff'])->toBase()
                    ->select('id')->selectSub(DB::table('audit_events')->select('sequence')->whereColumn('entity_id', 'sap_snapshots.id')->where('action', 'sync.completed')->orderByDesc('sequence')->limit(1), 'publication_sequence')
                    ->orderByDesc('period_end')->orderByDesc('publication_sequence')->orderByDesc('captured_at')->first();
                if (!$snapshot) { continue; }
                if (!empty($input['period_start'])) {
                    $selected = array_merge($selected, (clone $runs)->where('sap_data_source_id', $sourceId)
                        ->where('sap_snapshot_id', $snapshot->id)->where('cutoff', $input['cutoff'])
                        ->where('currency_code', $input['currency'])->where('status', 'completed')->pluck('id')->all());
                    continue;
                }
                $run = (clone $runs)->where('sap_data_source_id', $sourceId)->where('sap_snapshot_id', $snapshot->id)->where('cutoff', $input['cutoff'])->where('currency_code', $input['currency'])
                    ->select('id')->selectSub(DB::table('audit_events')->select('sequence')->whereColumn('entity_id', $module.'_analysis_runs.id')->where('action', $module.'.analysis_queued')->orderByDesc('sequence')->limit(1), 'request_sequence')->orderByDesc('request_sequence')->first();
                if ($run) { $selected[] = $run->id; }
            }
            $parts[$module.'_results'] = $this->digest($module.'_document_results', app(\App\Services\Reconciliation\BoundedEvidenceQuery::class)
                ->documents($module, $selected, columns: ['id', $module.'_analysis_run_id', 'family', 'source_key']));
        }
        $publicationProofs = app(\App\Services\AuditReadIndex::class)->prefer(
            DB::table('audit_events')->whereIn('entity_id', $entities)
                ->whereIn('action', ['sync.completed', 'sync.coverage', 'ar.analysis_queued', 'ar.analysis_completed', 'ap.analysis_queued', 'ap.analysis_completed']),
            'audit_entity_action_sequence',
        );
        $parts['publication_proofs'] = $this->digest('audit_events', $publicationProofs);

        if ($kind === 'financial') {
            // Include both sides of related workflow evidence; calculations still
            // use and re-authorize the explicitly selected financial scope.
            foreach (['companies', 'bank_accounts', 'bank_transactions', 'bank_statements', 'approved_statement_snapshots',
                'bank_allocations', 'bank_transfer_legs', 'reconciliation_cases', 'reconciliation_snapshots',
                'cash_workflows', 'cash_snapshots', 'cash_plan_lines', 'cash_actual_classifications',
                'ar_settlements', 'ap_settlements', 'ar_allocation_claims', 'ap_allocation_claims', 'holding_payment_links',
                'bank_match_current', 'bank_match_results', 'bank_matching_runs', 'statement_imports', 'statement_parse_runs',
                'statement_corrections', 'statement_expectation_rules', 'approval_workflows', 'approval_workflow_versions',
                'approval_steps', 'approval_policy_bindings'] as $table) {
                $read=$this->financialQuery($table,$companies);
                $parts[$table] = $this->digest($table,clone $read);
                if(in_array('id',$this->columns[$table],true)){
                    $ids=(clone $read)->selectRaw('CAST(id AS CHAR(128)) AS evidence_entity')->reorder();
                    if($auditEntities===null)$auditEntities=$ids;else $auditEntities->unionAll($ids);
                }
            }
            // DISTINCT prevents derived merging: materialize this identity set
            // once, rather than executing an IN/UNION per unrelated audit row.
            $entitySet=DB::query()->fromSub($auditEntities,'audit_candidates')->select('evidence_entity')->distinct();
            $proofs = app(DisplayAuditQuery::class);
            if ($this->guards['audit'] ?? false) {
                // A conservative superset invalidates on every relevant action,
                // including cross-company evidence, without the correlated entity UNION.
                // Counts still detect lower-sequence inserts; financial proofs and ACLs
                // are verified by their original readers, independently of this UI stamp.
                $workflow = $proofs->actions();
                if (DB::getDriverName() === 'mysql' && Schema::hasIndex('audit_events', 'v2_audit_action_sequence_company')) {
                    $workflow->useIndex('v2_audit_action_sequence_company');
                }
            } else {
                $workflow = $proofs->actions()->where(fn ($q) => $q->whereIn('company_id', $companies)->orWhereNull('company_id')->orWhereIn('entity_id', $entities)
                    ->orWhereExists(DB::query()->fromSub($entitySet, 'display_entities')->selectRaw('1')
                        ->whereColumn('display_entities.evidence_entity', 'audit_events.entity_id')));
            }
            $parts['workflow_proofs'] = $this->digest('audit_events', $workflow);
            // File-backed opening evidence and original uploads must invalidate a
            // display when removed/changed, even without a business DB mutation.
            foreach (DB::table('statement_imports')->whereIn('company_id', $companies)->pluck('private_path') as $path) {
                $file = Storage::disk('statements')->path($path);
                $parts['uploads'][$path] = is_file($file) ? hash_file('sha256', $file) : 'MISSING';
            }
            foreach ($snapshots as $id) {
                $key = 'faros:bank-gl-opening:'.hash('sha256', json_encode([app()->environment(), config('database.connections.mysql.host'), config('database.connections.mysql.port'), config('database.connections.mysql.database'), $id]));
                $state=Cache::store('file')->get($key.':state');
                $parts['opening_state'][$id] = is_array($state)?array_intersect_key($state,array_flip(['status','run_id','verified_through','reason_code'])):null;
                $prefix = 'sap-bank-gl/'.hash('sha256', $key);
                foreach (Storage::disk('local')->allFiles($prefix) as $path) {
                    // Unpublished collector checkpoints/progress cannot contribute
                    // a financial balance and must not create a job per poll tick.
                    if(!str_ends_with($path,'/proof.enc'))continue;
                    $parts['opening_files'][$path]=hash_file('sha256',Storage::disk('local')->path($path));
                    try{$proof=json_decode(Crypt::decryptString(Storage::disk('local')->get($path)),true,flags:JSON_THROW_ON_ERROR);}
                    catch(\Illuminate\Contracts\Encryption\DecryptException|\JsonException){continue;}
                    if(!is_array($proof))continue;
                    $archive=$proof['archive']??null;
                    if(is_string($archive)&&str_starts_with($archive,dirname($path).'/')){
                        $file=Storage::disk('local')->path($archive);$parts['opening_files'][$archive]=is_file($file)?hash_file('sha256',$file):'MISSING';
                    }
                }
            }
        }
        foreach (['Services', 'Models', 'Support'] as $directory) {
            foreach (app(\App\Support\DisplayCodeDependencies::class)->directory($directory) as $file) { $parts['code'][$file['relative'].'|'.$directory] = $file['hash']; }
        }
        if ($consolidation) {
            return app(\App\Services\Reconciliation\MatchingEvidence::class)->hash($parts);
        }
        ksort($parts['code']);
        return hash('sha256', json_encode($parts, JSON_THROW_ON_ERROR));
    }

    private function digest(string $table, $query): string
    {
        // Identifiers come exclusively from the local schema, never request input.
        // SHA2 in MySQL avoids transferring/decrypting encrypted business payloads.
        $columns = $this->columns[$table] ??= Schema::getColumnListing($table);
        // Existing SQL triggers prohibit UPDATE/DELETE on document results.
        // The canonical verifier authenticates every INDEX against the signed
        // manifest before preparing the cache. Bind EVERY immutable identity
        // here, with the COMPLETE signed manifest bound by the run payload
        // digest above. Inserted/removed rows force canonical revalidation.
        // All selected fields are covered by the existing unique identity index.
        if (in_array($table, ['ar_document_results', 'ap_document_results'], true)) { $columns = ['id',substr($table,0,2).'_analysis_run_id','family','source_key']; }
        // The installed UPDATE/DELETE guards make the audit set append-only.
        // Every added matching row changes its exact count, even an invalid
        // lower sequence. Parent membership/filter changes are independently
        // bound by the complete table digests above. Financial readers continue
        // authenticating the original proofs; this stamp only invalidates UI.
        if ($table === 'audit_events' && ($this->guards['audit'] ?? false)) {
            $stamp = $query->reorder()->selectRaw('COUNT(*) AS total, MAX(sequence) AS last_sequence')->first();

            return hash('sha256', json_encode(['append-only-audit-v1', $stamp], JSON_THROW_ON_ERROR));
        }
        $quoted = array_map(function ($c) {
            $name = '`'.str_replace('`', '``', $c).'`';
            // Hash the complete stored bytes before JSON framing. Large encrypted
            // payloads otherwise expand into temporary JSON strings on every GET.
            // NULL remains distinct and every column still contributes.
            return in_array($c, ['payload', 'before_data', 'after_data'], true) ? 'SHA2('.$name.',256)' : $name;
        }, $columns);
        $key = in_array('id', $columns, true) ? 'id' : $columns[0];
        $hash = hash_init('sha256');
        if (in_array($table, ['ar_document_results', 'ap_document_results'], true)) {
            $module=substr($table,0,2);
            // The existing unique identity index gives a complete deterministic
            // order without sorting large document indexes on each navigation.
            if (!app(\App\Services\Reconciliation\AnalysisResultRecords::class)->ready()) {
                $query->forceIndex($module.'_doc_identity');
            }
            $query->orderBy($module.'_analysis_run_id')->orderBy('family')->orderBy('source_key');
            foreach ($query->select($columns)->cursor() as $row) { hash_update($hash, json_encode((array) $row, JSON_THROW_ON_ERROR)); }
            return hash_final($hash);
        }
        if(in_array($table,['ar_analysis_runs','ap_analysis_runs'],true)){
            // Starting the same unpublished run cannot change any displayed
            // invoice amount. Identity/input/payload and all terminal states stay bound.
            foreach($columns as $i=>$column){
                if($column==='status')$quoted[$i]="CASE WHEN status IN ('queued','running') THEN 'PENDING' ELSE status END";
                if($column==='updated_at')$quoted[$i]="CASE WHEN status IN ('queued','running') THEN NULL ELSE updated_at END";
                // Completed payloads cannot change under the installed exact
                // SQL guard; content_hash and every other run field stay bound.
                if($column==='payload'&&($this->guards[substr($table,0,2)]??false))$quoted[$i]="CASE WHEN status = 'completed' THEN 'IMMUTABLE_COMPLETED_PAYLOAD' ELSE SHA2(payload,256) END";
            }
        }
        $query->selectRaw('SHA2(JSON_ARRAY('.implode(',', $quoted).'),256) AS digest');
        if(in_array('id',$columns,true))$query->orderBy($key);else $query->orderBy('digest');
        foreach ($query->cursor() as $row) { hash_update($hash, $row->digest); }
        return hash_final($hash);
    }

    private function financialQuery(string $table, array $companies)
    {
        $query = DB::table($table);
        $columns = $this->columns[$table] ??= Schema::getColumnListing($table);
        if($table==='companies')return $query->whereIn('id',$companies);
        // Child rows are included through their authoritative parent even when
        // their own namespace is malformed. Such an extra row must invalidate a
        // previously verified display, so the canonical reader can reject it.
        $accounts=DB::table('bank_accounts')->whereIn('company_id',$companies)->select('id');
        if(in_array($table,['bank_transactions','bank_statements','approved_statement_snapshots','statement_imports','bank_match_current'],true))return $query->whereIn('bank_account_id',$accounts);
        $snapshots=DB::table('reconciliation_snapshots')->whereIn('company_id',$companies)->select('id');
        if($table==='bank_allocations')return $query->where(fn($q)=>$q->whereIn('reconciliation_snapshot_id',$snapshots)->orWhereIn('bank_transaction_id',DB::table('bank_transactions')->whereIn('bank_account_id',$accounts)->select('id')));
        if(in_array($table,['ar_settlements','ap_settlements','holding_payment_links'],true))return $query->where(fn($q)=>$q->whereIn('company_id',$companies)->orWhereIn('reconciliation_snapshot_id',$snapshots));
        $currentResults=DB::table('bank_match_current')->whereIn('company_id',$companies)->whereNotNull('bank_match_result_id')->select('bank_match_result_id');
        if($table==='bank_match_results')return $query->whereIn('id',$currentResults);
        if($table==='bank_matching_runs')return $query->whereIn('id',DB::table('bank_match_results')->whereIn('id',$currentResults)->select('bank_matching_run_id'));
        if (in_array('company_id', $columns, true)) {
            return $query->where(function ($q) use ($columns, $companies) {
                $q->whereIn('company_id', $companies);
                foreach (['counterparty_company_id', 'holding_company_id'] as $column) { if (in_array($column, $columns, true)) { $q->orWhereIn($column, $companies); } }
            });
        }
        foreach (['reconciliation_snapshot_id'=>['reconciliation_snapshots','company_id'], 'reconciliation_case_id'=>['reconciliation_cases','company_id'],
            'cash_workflow_id'=>['cash_workflows','company_id'], 'statement_import_id'=>['statement_imports','company_id'], 'bank_statement_id'=>['bank_statements','company_id']] as $column=>$parent) {
            if (in_array($column, $columns, true)) { return $query->whereIn($column, DB::table($parent[0])->whereIn($parent[1], $companies)->select('id')); }
        }
        // Shared approval policy metadata has no company parent of its own.
        return $query;
    }

}
