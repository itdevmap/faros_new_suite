<?php

namespace App\Services\Reporting;

use App\Models\{ApprovedStatementSnapshot, AuditEvent, BankAccount, BankStatement, Company, SapDataSource, SapSnapshot, User};
use App\Services\{AccessControl, AuditTrailService, Parsing\StatementEvidence};
use App\Services\Reconciliation\{BankBalanceOverview, SnapshotEvidence};
use App\Support\Decimal as D;
use Carbon\CarbonImmutable as C;
use DomainException;

/** Read-only display. Approved bank evidence is independent of SAP availability. */
class BankBalanceConsolidation
{
    public const RIGHTS = ['reports.view', 'bank.statement.view', 'bank.match.view'];

    public function allowed(User $actor): array
    {
        $sets = array_map(fn ($right) => app(AccessControl::class)->companyIds($actor, $right), self::RIGHTS);
        $ids = array_values(array_intersect(...$sets)); sort($ids); return $ids;
    }

    public function authorize(User $actor, array $input): void
    {
        if (empty($input['company_ids']) || array_diff($input['company_ids'], $this->allowed($actor))) {
            app(AuditTrailService::class)->append('security','access.denied','dashboard',actorId:$actor->id,
                after:['permission_codes'=>self::RIGHTS,'description'=>'Dashboard 2 scope denied']);
            abort(403);
        }
    }

    public function build(User $actor, array $input, bool $bankOnly = false): array
    {
        $this->authorize($actor, $input);
        return app(\App\Services\Reconciliation\BankDisplayReadScope::class)->run(fn ()=>$this->buildRead($actor,$input,$bankOnly));
    }

    private function buildRead(User $actor, array $input, bool $bankOnly): array
    {
        $accounts = BankAccount::whereIn('company_id', $input['company_ids'])->where('environment', $input['environment'])
            ->where('is_active', true)->when($input['source_id'] ?? null, fn ($q, $id) => $q->where('sap_data_source_id', $id))
            ->orderBy('company_id')->orderBy('id')->limit(1001)->get();
        if ($accounts->count() > 1000) { throw new DomainException('CONSOLIDATION_ACCOUNT_LIMIT'); }
        $companies = Company::whereIn('id', $input['company_ids'])->orderBy('company_code')->get();
        $sources = $bankOnly ? collect() : SapDataSource::whereIn('id', $accounts->pluck('sap_data_source_id'))->whereIn('company_id', $input['company_ids'])
            ->where('environment', $input['environment'])->where('is_active', true)->get()->keyBy('id');
        $dates = [];
        for ($i = $bankOnly ? 0 : 5; $i >= 0; $i--) {
            $month = C::parse($input['cutoff'])->startOfMonth()->subMonths($i)->endOfMonth()->toDateString();
            $dates[] = min($month, $input['cutoff']);
        }
        $candidates = BankStatement::whereIn('bank_account_id', $accounts->modelKeys())->whereIn('company_id', $input['company_ids'])
            ->where('environment', $input['environment'])->where('period_end', '<=', $input['cutoff'])
            ->where(function($query)use($dates){
                // Select latest-date candidates for each point, not every
                // historical encrypted statement/transaction payload.
                foreach($dates as $date)$query->orWhereRaw('period_end = (SELECT MAX(candidate.period_end) FROM bank_statements candidate WHERE candidate.bank_account_id = bank_statements.bank_account_id AND candidate.company_id = bank_statements.company_id AND candidate.environment = bank_statements.environment AND candidate.currency_code = bank_statements.currency_code AND candidate.period_end <= ?)',[$date]);
            });
        if ($bankOnly) {
            $this->checkPreviewSize(clone $candidates, 'OCTET_LENGTH(normalized_rows)');
        }
        $statements = $candidates->orderByDesc('period_end')->orderByDesc('created_at')->limit(6001)->get();
        if ($statements->count() > 6000) { throw new DomainException('CONSOLIDATION_STATEMENT_LIMIT'); }
        $approvedQuery = ApprovedStatementSnapshot::whereIn('bank_account_id', $accounts->modelKeys())->whereIn('company_id', $input['company_ids'])
            ->whereIn('bank_statement_id',$statements->modelKeys())
            ->where('environment', $input['environment'])->where('period_end', '<=', $input['cutoff']);
        if ($bankOnly) {
            $this->checkPreviewSize(clone $approvedQuery, 'OCTET_LENGTH(payload)');
            $this->checkPreviewSize(\App\Models\StatementParseRun::whereIn('id', $statements->pluck('statement_parse_run_id')), 'OCTET_LENGTH(result)');
            $this->checkPreviewSize(\App\Models\StatementCorrection::whereIn('bank_statement_id', $statements->modelKeys()), 'OCTET_LENGTH(before_data) + OCTET_LENGTH(after_data)');
        }
        $approved = $approvedQuery->orderByDesc('approved_at')->limit(6001)->get()->groupBy('bank_statement_id');
        if ($approved->flatten(1)->count() > 6000) { throw new DomainException('CONSOLIDATION_STATEMENT_LIMIT'); }
        $byAccount = $statements->groupBy('bank_account_id'); $proofs = []; $gl = []; $sync = []; $rows = []; $trend = []; $failures=[]; $pending=false;
        foreach ($sources as $source) {
            $snapshot = SapSnapshot::where('sap_data_source_id', $source->id)->where('company_id', $source->company_id)
                ->where('company_db', $source->company_db)->where('environment', $input['environment'])
                ->where('period_start', '<=', $input['cutoff'])->where('period_end', '>=', $input['cutoff'])
                ->select('sap_snapshots.*')->selectSub(AuditEvent::select('sequence')->whereColumn('entity_id', 'sap_snapshots.id')
                    ->where('action', 'sync.completed')->orderByDesc('sequence')->limit(1), 'publication_sequence')
                ->orderByDesc('period_end')->orderByDesc('publication_sequence')->orderByDesc('captured_at')->first();
            if (!$snapshot) { continue; }
            try {
                // The consolidation worker authenticates one snapshot per source.
                // The overview still computes the balance at the exact report date.
                $overview = app(BankBalanceOverview::class)->read($actor, $snapshot->id, $snapshot->period_end, $input['cutoff'], prepareBalances: true);
                $sync[$source->id] = $snapshot->captured_at;
                foreach ($overview['groups'] as $group) foreach ($group['rows'] as $row) {
                    $gl[$row['id']] = $row + ['snapshot_id' => $snapshot->id, 'snapshot_cutoff'=>$snapshot->period_end];
                    $pending=$pending||!empty($row['pending']);
                }
            } catch (DomainException $e) { $failures[$source->id]=$e->getMessage(); }
        }
        foreach ($accounts as $a) {
            $source = $sources->get($a->sap_data_source_id);
            $master = $source && $source->company_id === $a->company_id && $source->environment === $a->environment && $source->company_db;
            $position = $this->position($a, $byAccount->get($a->id, collect()), $approved, $input['cutoff'], $proofs);
            $ledger = $master ? ($gl[$a->id] ?? []) : [];
            $shared = !empty($ledger['shared_coa']);
            $difference = !$shared && $position['verified'] !== null && isset($ledger['gl_balance'])
                ? D::sub($position['verified'], $ledger['gl_balance']) : null;
            $status = $difference !== null ? (D::cmp($difference, '0') === 0 ? 'VALID' : 'REVIEW')
                : ($position['provisional'] !== null ? 'PROVISIONAL' : ($position['verified'] !== null ? 'REVIEW' : 'MISSING'));
            $url = route('workspace.show', ['module' => 'bank', 'mode' => 'operational', 'tab' => 'Bank-to-GL',
                'account_id' => $a->id, 'environment' => $input['environment'], 'cutoff' => $ledger['snapshot_cutoff'] ?? $input['cutoff'],
                'snapshot_id' => $ledger['snapshot_id'] ?? null, 'statement_snapshot_id' => $position['snapshot_id']]);
            $unfinished = null;
            if (!$bankOnly) {
                try {
                    $tx = \App\Models\BankTransaction::where('bank_account_id',$a->id)->where('company_id',$a->company_id)
                        ->where('environment',$a->environment)->where('currency_code',$a->currency_code)
                        ->whereBetween('transaction_date',[C::parse($input['cutoff'])->startOfMonth()->toDateString(),$input['cutoff']]);
                    if (!(clone $tx)->exists()) { $unfinished=0; }
                    else {
                        $states = \App\Models\BankMatchCurrent::where('bank_account_id',$a->id)->where('company_id',$a->company_id)
                            ->where('environment',$a->environment)->whereIn('bank_transaction_id',(clone $tx)->select('bank_transactions.id'));
                        $monitor = app(\App\Services\Reconciliation\BankMonitoringProjection::class)->read($states,$tx,collect([$a]),C::parse($input['cutoff'])->startOfMonth()->toDateString(),$input['cutoff']);
                        $unfinished = 0;
                        foreach($monitor['groups'] as $g)if($g['matching_status']==='MATCHED'&&$g['workflow_status']!=='FINALIZED')$unfinished+=(int)$g['n'];
                    }
                } catch (DomainException) { /* Unknown matching evidence stays unknown. */ }
            }
            $rows[] = $position + ['id' => $a->id, 'company_id' => $a->company_id, 'bank' => $a->bank_code,
                'account' => '••••'.$a->last_six, 'currency' => $a->currency_code, 'coa' => $a->gl_account,
                'source_id' => $a->sap_data_source_id, 'gl' => $shared ? null : ($ledger['gl_balance'] ?? null),
                'difference' => $difference, 'status' => $status, 'shared_coa' => $shared, 'url' => $url,
                'gl_reason' => $bankOnly ? 'Menunggu worker untuk memeriksa saldo GL' : ($shared ? 'COA dipakai beberapa rekening; selisih ditahan' : ($ledger['gl_status'] ?? ('Snapshot SAP / pemetaan GL pada cut-off belum tersedia'.(isset($failures[$a->sap_data_source_id])?' · '.$failures[$a->sap_data_source_id]:'')))),
                'last_sync' => $sync[$a->sap_data_source_id] ?? null, 'snapshot_cutoff'=>$ledger['snapshot_cutoff']??null, 'unfinished' => $unfinished,
                'source_url' => $position['import_id'] ? route('workspace.show', ['module' => 'statements', 'mode' => 'operational', 'import_id' => $position['import_id']]) : null];
            foreach ($bankOnly ? [] : $dates as $date) {
                $p = $this->position($a, $byAccount->get($a->id, collect()), $approved, $date, $proofs);
                $trend[$date][] = $p + ['currency' => $a->currency_code];
            }
        }
        $companyRows = [];
        foreach ($companies as $c) {
            $detail = array_values(array_filter($rows, fn ($r) => $r['company_id'] === $c->id));
            $companyRows[] = ['id' => $c->id, 'code' => $c->company_code, 'name' => $c->company_name,
                'rows' => $detail, 'accounts' => count($detail), 'groups' => $this->groups($detail)];
        }
        $history = [];
        foreach ($bankOnly ? [] : $dates as $date) { $history[] = ['date' => $date, 'groups' => $this->groups($trend[$date] ?? [])]; }
        return ['companies' => $companyRows, 'rows' => $rows, 'groups' => $this->groups($rows), 'trend' => $history,
            'currencies' => $accounts->pluck('currency_code')->unique()->sort()->values()->all(),
            'company_count' => $companies->count(), 'account_count' => $accounts->count(), 'cutoff' => $input['cutoff'],
            'last_sync' => $sync ? max($sync) : null, 'environment' => $input['environment'], 'pending'=>$pending || $bankOnly]
            + ($bankOnly ? ['bank_only'=>true] : []);
    }

    private function checkPreviewSize(\Illuminate\Database\Eloquent\Builder $query, string $bytes): void
    {
        // These SQL expressions are fixed encrypted columns. Bound the work
        // before reading payloads into the HTTP process during memory pressure.
        $size = $query->toBase()->selectRaw("COUNT(*) AS records, COALESCE(SUM($bytes), 0) AS bytes")->first();
        if ((int) $size->records > 250 || (int) $size->bytes > 4 * 1024 * 1024) {
            throw new DomainException('CONSOLIDATION_PREVIEW_LIMIT');
        }
    }

    /** Exact closing dates only. Older data remains explicitly provisional, never carried forward as verified. */
    private function position(BankAccount $a, $statements, $approved, string $date, array &$proofs): array
    {
        $empty = ['verified' => null, 'provisional' => null, 'evidence_date' => null, 'snapshot_id' => null,
            'statement_id' => null, 'import_id' => null, 'reason' => 'Statement belum tersedia'];
        $eligible = $statements->where('period_end', '<=', $date)->where('currency_code', $a->currency_code);
        if ($eligible->isEmpty()) { return $empty; }
        $latestDate = $eligible->first()->period_end; $candidates = $eligible->where('period_end', $latestDate);
        $valid = []; $draft = [];
        foreach ($candidates as $s) {
            if (!array_key_exists($s->id, $proofs)) {
                $proofs[$s->id] = null;
                try {
                    $e = app(StatementEvidence::class)->check($s);
                    if (!$e['validation']['validated'] || $s->company_id !== $a->company_id || $s->bank_account_id !== $a->id
                        || $s->environment !== $a->environment || $s->currency_code !== $a->currency_code) { throw new DomainException('CONSOLIDATION_SOURCE'); }
                    $snap = ($approved[$s->id] ?? collect())->first(); $signed = false;
                    if ($snap && $s->status === 'approved') {
                        $payload = $snap->payload;
                        $event = AuditEvent::where('action', 'statement.snapshot_completed')->where('entity_id', $snap->id)->first();
                        $signed = $event && hash_equals($snap->content_hash, app(SnapshotEvidence::class)->hash($payload))
                            && ($event->after_data['checksum'] ?? null) === $snap->content_hash
                            && app(AuditTrailService::class)->authenticate($event->id);
                        foreach (['company_id','bank_account_id','environment','currency_code','period_start','period_end','opening_balance','closing_balance','source_checksum'] as $field) {
                            $signed = $signed && ($payload[$field] ?? null) === $s->$field;
                            if (!in_array($field, ['opening_balance','closing_balance'], true)) { $signed = $signed && $snap->$field === $s->$field; }
                        }
                        $signed = $signed && ($payload['rows'] ?? null) === $s->normalized_rows && ($payload['statement_id'] ?? null) === $s->id;
                    }
                    $proofs[$s->id] = ['amount' => D::of($s->closing_balance), 'signed' => $signed,
                        'statement_id' => $s->id, 'snapshot_id' => $signed ? $snap->id : null, 'import_id' => $e['source']->id];
                } catch (DomainException|\Illuminate\Contracts\Encryption\DecryptException) { /* Fail closed, preserve other rows. */ }
            }
            if ($proofs[$s->id] !== null) {
                if ($proofs[$s->id]['signed']) { $valid[] = $proofs[$s->id]; } else { $draft[] = $proofs[$s->id]; }
            }
        }
        $values = array_merge($valid, $draft);
        if (!$values) { return array_replace($empty, ['reason' => 'Bukti scan/parsing/identitas belum valid']); }
        $first = $values[0];
        if (array_filter($values, fn ($r) => D::cmp($r['amount'], $first['amount']) !== 0)) {
            return array_replace($empty, ['reason' => 'Saldo sumber pada tanggal sama bertentangan; perlu review']);
        }
        $verified = $latestDate === $date && count($valid) > 0;
        return array_replace($empty, ['verified' => $verified ? $first['amount'] : null,
            'provisional' => $verified ? null : $first['amount'], 'evidence_date' => $latestDate,
            'snapshot_id' => $first['snapshot_id'], 'statement_id' => $first['statement_id'], 'import_id' => $first['import_id'],
            'reason' => $verified ? 'Closing statement approved tepat pada cut-off' : ($latestDate < $date ? 'Saldo terakhir; statement belum mencapai cut-off' : 'Saldo telah dibaca; menunggu approval sumber')]);
    }

    /** Nullable subtotals by native currency, never sum unlike currencies or unknown values as zero. */
    public function groups(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) { $groups[$row['currency']][] = $row; }
        $out = [];
        foreach ($groups as $currency => $list) {
            $g = ['currency' => $currency, 'accounts' => count($list), 'counts' => array_fill_keys(['VALID','REVIEW','PROVISIONAL','MISSING'], 0)];
            foreach (['verified','provisional','gl','difference'] as $field) {
                $values = array_values(array_filter(array_column($list, $field), fn ($v) => $v !== null));
                $g[$field] = $values ? D::sum($values) : null; $g[$field.'_known'] = count($values);
            }
            foreach ($list as $row) { if (isset($row['status'])) { $g['counts'][$row['status']]++; } }
            $pairs=array_values(array_filter($list,fn($r)=>($r['difference']??null)!==null));
            $g['paired_bank']=$pairs?D::sum(array_column($pairs,'verified')):null;
            $g['paired_gl']=$pairs?D::sum(array_column($pairs,'gl')):null;
            $out[$currency] = $g;
        }
        return $out;
    }
}
