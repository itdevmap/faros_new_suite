<?php

namespace App\Services\Parsing;

use App\Jobs\ParseStatement;
use App\Models\BankAccount;
use App\Models\AuditEvent;
use App\Models\BankStatement;
use App\Models\StatementImport;
use App\Models\StatementParseRun;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Intake\StatementIntake;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StatementParsing
{
    public function request(User $actor, string $id, array $input): StatementParseRun
    {
        $i = StatementImport::findOrFail($id);
        app(AccessControl::class)->authorize($actor, 'bank.statement.upload', $i->company_id);
        $d = Validator::make($input, ['request_key' => ['required', 'uuid'], 'mapping' => ['sometimes', 'array:mode,delimiter,date_format,date_order,amount_locale,columns,sheet,pdf_mode,order,period,layout,layout_confirmed'], 'mapping.layout' => ['sometimes', Rule::in([MaybankCsvLayout::NAME])], 'mapping.layout_confirmed' => ['exclude_without:mapping.layout','required','accepted'], 'mapping.mode' => [Rule::in(['auto', 'manual'])], 'mapping.delimiter' => [Rule::in(['comma', 'semicolon', 'tab'])], 'mapping.date_format' => [Rule::in(['Y-m-d', 'd/m/Y', 'm/d/Y', 'd-m-Y', 'excel'])], 'mapping.date_order' => [Rule::in(['auto', 'dmy', 'mdy', 'ymd'])], 'mapping.amount_locale' => [Rule::in(['plain', 'id', 'international'])], 'mapping.sheet' => ['integer', 'min:1', 'max:20'], 'mapping.pdf_mode' => [Rule::in(['auto', 'ocr'])], 'mapping.order' => [Rule::in(['ascending', 'descending'])], 'mapping.columns' => ['array:date,reference,description,debit,credit,balance,native_id'], 'mapping.columns.*' => ['string', 'max:80'], 'mapping.period' => ['sometimes', 'required', 'array:start,end,confirmed'], 'mapping.period.start' => ['required_with:mapping.period', 'date_format:Y-m-d'], 'mapping.period.end' => ['required_with:mapping.period', 'date_format:Y-m-d', 'after_or_equal:mapping.period.start', 'before_or_equal:'.now('Asia/Jakarta')->toDateString()], 'mapping.period.confirmed' => ['exclude_without:mapping.period', 'required', 'accepted']])->validate();
        $mapping = array_merge(['delimiter' => 'comma', 'date_format' => 'Y-m-d', 'amount_locale' => 'plain', 'sheet' => 1, 'pdf_mode' => 'auto', 'order' => 'ascending', 'columns' => []], $d['mapping'] ?? []);
        $mapping['mode'] = $d['mapping']['mode'] ?? (in_array($i->format, ['csv', 'xlsx', 'xls'], true) && empty($d['mapping']) ? 'auto' : 'manual');
        $policyDateOrder = !isset($d['mapping']['date_order']) && $mapping['mode'] === 'auto' && in_array($i->format, ['csv','xlsx','xls'], true);
        if ($policyDateOrder) $mapping['date_order'] = config('parsing.default_date_order', 'auto');
        if($selection=app(StatementUploadPeriod::class)->read($i)){
            if(isset($mapping['period']))throw new DomainException('PARSER_PERIOD_SOURCE_PRESENT');
            $mapping['upload_period']=$selection;
        }
        if (isset($mapping['layout'])) {
            if ($i->format!=='csv' || $mapping['mode']!=='auto' || $this->ready($i)->bank_code!=='MAYBANK') {
                throw \Illuminate\Validation\ValidationException::withMessages(['mapping.layout'=>'Layout ini hanya untuk CSV MAYBANK otomatis yang telah dikonfirmasi.']);
            }
            $mapping['layout_confirmed']=true;
        }
        if (($mapping['date_order'] ?? 'auto') !== 'auto' && (!in_array($i->format, ['csv', 'xlsx', 'xls'], true) || $mapping['mode'] !== 'auto')) {
            throw \Illuminate\Validation\ValidationException::withMessages(['mapping.date_order' => 'Urutan tanggal terkonfirmasi hanya untuk CSV atau Excel otomatis.']);
        }
        if (isset($mapping['period'])) {
            if (!in_array($i->format, ['csv','xlsx','xls'], true) || $mapping['mode'] !== 'auto'
                || \Carbon\CarbonImmutable::parse($mapping['period']['start'])->diffInDays(\Carbon\CarbonImmutable::parse($mapping['period']['end'])) > 366) {
                throw \Illuminate\Validation\ValidationException::withMessages(['mapping.period' => 'Konfirmasi periode hanya untuk CSV atau Excel otomatis, maksimal 366 hari.']);
            }
            $mapping['period']['confirmed'] = true;
            ksort($mapping['period']);
        }
        $mapping['sheet'] = (int) $mapping['sheet'];
        if (($mapping['date_order'] ?? 'auto') === 'auto') {
            unset($mapping['date_order']); // Preserve normalized mapping identity of earlier requests.
        }
        ksort($mapping['columns']);
        if(isset($mapping['upload_period']))ksort($mapping['upload_period']);
        ksort($mapping);

        return DB::transaction(function () use ($actor, $id, $d, $mapping, $i, $policyDateOrder) {
            app(AccessControl::class)->lockForMutation($actor, 'bank.statement.upload', $i->company_id);
            $source = StatementImport::whereKey($id)->lockForUpdate()->firstOrFail();
            $key = hash('sha256', $d['request_key']);
            if ($old = StatementParseRun::where('statement_import_id', $id)->where('idempotency_key', $key)->first()) {
                $oldMapping = $old->mapping;
                $oldMapping['mode'] ??= 'manual';
                if (isset($oldMapping['period'])) { ksort($oldMapping['period']); }
                if (isset($oldMapping['upload_period'])) { ksort($oldMapping['upload_period']); }
                ksort($oldMapping['columns']);
                ksort($oldMapping);
                if ($oldMapping !== $mapping) {
                    throw new DomainException('PARSER_IDEMPOTENCY_CONFLICT');
                }

                return $old;
            }
            $this->ready($source);
            if(($mapping['upload_period']['event_id']??null)!==(app(StatementUploadPeriod::class)->read($source)['event_id']??null))throw new DomainException('PARSER_SOURCE_CHANGED');
            if (BankStatement::where('approved_import_id', $id)->exists()) {
                throw new DomainException('PARSER_APPROVED_SOURCE_LOCKED');
            }
            if (StatementParseRun::where('statement_import_id', $id)->whereIn('status', ['queued', 'running'])->exists()) {
                throw new DomainException('PARSER_ALREADY_PENDING');
            }
            $parserVersion = in_array($i->format, ['xlsx','xls'], true) && $mapping['mode'] === 'auto' ? 'faros-'.$i->format.'-auto-v2.2' : (config('v2.inventory') && in_array($i->format, ['csv', 'xlsx', 'xls'], true) ? ($i->format === 'csv' && $mapping['mode'] === 'auto' ? 'faros-inventory-v2.3' : 'faros-inventory-v2.2') : ($i->format === 'csv' && $mapping['mode'] === 'auto' ? 'faros-csv-auto-v2.3' : 'faros-parser-v1'));
            $run = StatementParseRun::create(['id' => (string) Str::uuid(), 'statement_import_id' => $id, 'actor_id' => $actor->id, 'source_checksum' => $source->checksum, 'idempotency_key' => $key, 'mapping' => $mapping, 'status' => 'queued', 'parser_version' => $parserVersion]);
            app(AuditTrailService::class)->append('statements', 'parse.queued', 'statement_parse_run', $run->id, $actor->id, $i->company_id, after: ['status' => 'queued', 'checksum' => $source->checksum]);
            if (isset($mapping['layout'])) {
                app(AuditTrailService::class)->append('statements','parse.layout_confirmed','statement_parse_run',$run->id,$actor->id,$i->company_id,
                    after:['label'=>MaybankCsvLayout::NAME,'checksum'=>app(MaybankCsvLayout::class)->checksum($run),'reason_code'=>'USER_CONFIRMED_HEADERLESS_LAYOUT']);
            }
            if (isset($mapping['date_order']) && $mapping['mode'] === 'auto') {
                app(AuditTrailService::class)->append('statements', 'parse.date_order_confirmed', 'statement_parse_run', $run->id, $actor->id, $i->company_id, after: ['label' => strtoupper($i->format).'_DATE_ORDER_'.strtoupper($mapping['date_order']), 'checksum' => $this->mappingChecksum($mapping), 'reason_code' => $policyDateOrder ? 'ORGANIZATION_DATE_POLICY' : 'USER_CONFIRMED_DATE_ORDER']);
            }
            if (isset($mapping['period'])) {
                app(AuditTrailService::class)->append('statements', 'parse.period_confirmed', 'statement_parse_run', $run->id, $actor->id, $i->company_id, after: ['label' => strtoupper($i->format).'_EXPORT_PERIOD_CONFIRMED', 'reason_code' => 'bank_download_selection', 'checksum' => $this->mappingChecksum($mapping)]);
            }
            ParseStatement::dispatch($run->id)->onQueue('parsing')->afterCommit();

            return $run;
        }, 3);
    }

    public function ready(StatementImport $source): BankAccount
    {
        if (! $source->hasAcceptedSecurity() || $source->status !== 'ready' || $source->scan_checksum !== $source->checksum) {
            throw new DomainException('PARSER_SOURCE_NOT_CLEAN');
        }
        app(StatementIntake::class)->assertCleanEvidence($source);
        $a = BankAccount::whereKey($source->bank_account_id)->where('company_id', $source->company_id)->where('environment', $source->environment)->where('is_active', true)->firstOrFail();
        app(StatementIntake::class)->privatePath($source);

        return $a;
    }

    public function mappingChecksum(array $mapping): string
    {
        if (isset($mapping['columns'])) { ksort($mapping['columns']); }
        if (isset($mapping['period'])) { ksort($mapping['period']); }
        if (isset($mapping['upload_period'])) { ksort($mapping['upload_period']); }
        ksort($mapping);

        return hash('sha256', json_encode($mapping, JSON_THROW_ON_ERROR));
    }

    public function assertDateOrderEvidence(StatementParseRun $run): void
    {
        $mapping = $run->mapping;
        $event = AuditEvent::where('entity_id', $run->id)->where('action', 'parse.date_order_confirmed')->first();
        if (! isset($mapping['date_order']) && ! $event) {
            return;
        }
        if (! isset($mapping['columns']) || ! is_array($mapping['columns'])) {
            throw new DomainException('PARSER_DATE_ORDER_EVIDENCE_INVALID');
        }
        ksort($mapping['columns']);
        ksort($mapping);
        if (! $event || ($mapping['mode'] ?? '') !== 'auto'
            || ! app(AuditTrailService::class)->authenticate($event->id)
            || ($event->after_data['checksum'] ?? null) !== $this->mappingChecksum($mapping)) {
            throw new DomainException('PARSER_DATE_ORDER_EVIDENCE_INVALID');
        }
    }

    public function execute(string $id): void
    {
        $run = DB::transaction(function () use ($id) {
            $r = StatementParseRun::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($r->status !== 'queued') {
                return null;
            }
            $source = StatementImport::findOrFail($r->statement_import_id);
            if ($source->environment !== config('faros.data_partition')) {
                return null;
            }
            $r->update(['status' => 'running', 'started_at' => now('UTC')]);
            app(AuditTrailService::class)->append('statements', 'parse.started', 'statement_parse_run', $id, $r->actor_id, $source->company_id, after: ['status' => 'running']);

            return $r;
        }, 3);
        if (! $run) {
            return;
        }
        try {
            $actor = User::findOrFail($run->actor_id);
            $source = StatementImport::findOrFail($run->statement_import_id);
            app(AccessControl::class)->authorize($actor, 'bank.statement.upload', $source->company_id);
            $a = $this->ready($source);
            $this->assertDateOrderEvidence($run);
            app(MaybankCsvLayout::class)->assertEvidence($run);
            app(CsvPeriodConfirmation::class)->assertMapping($run);
            if ($source->checksum !== $run->source_checksum) {
                throw new DomainException('PARSER_SOURCE_CHANGED');
            }
            $parseMapping = $run->mapping;
            $parseMapping['inventory_errors'] = config('v2.inventory') === true && in_array($source->format, ['csv', 'xlsx', 'xls'], true);
            $result = app(StatementParser::class)->parse(app(StatementIntake::class)->privatePath($source), $source->format, $parseMapping, function ($done, $total, ?array $rows = null) use ($run, $actor, $source) {
                app(AccessControl::class)->authorize($actor, 'bank.statement.upload', $source->company_id);
                if ($done < 0 || $done > $total || $total > config('parsing.max_pages')) {
                    throw new DomainException('PARSER_PROGRESS_INVALID');
                }
                StatementParseRun::whereKey($run->id)->where('status', 'running')->update(['pages_done' => $done, 'pages_total' => $total]);
                if ($rows || $source->format === 'pdf') {
                    app(ParsingProgress::class)->record($run->id, $rows['done'] ?? $done, $rows['total'] ?? $total, $rows ? 'baris' : 'halaman');
                }
            });
            $result = app(CsvPeriodConfirmation::class)->apply($run, $result);
            $result = app(StatementUploadPeriod::class)->apply($run, $result);
            $result = app(DerivedStatementBalances::class)->apply($result);
            $validation = app(StatementValidation::class)->check($a, $result, $result['rows'], $source->checksum);
            DB::transaction(function () use ($run, $source, $actor, $result, $validation) {
                app(AccessControl::class)->lockForMutation($actor, 'bank.statement.upload', $source->company_id);
                $i = StatementImport::whereKey($source->id)->lockForUpdate()->firstOrFail();
                $account = $this->ready($i);
                if (BankStatement::where('approved_import_id', $i->id)->exists()) {
                    throw new DomainException('PARSER_APPROVED_SOURCE_LOCKED');
                }
                $current = StatementParseRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
                if ($current->status !== 'running') {
                    throw new DomainException('PARSER_RUN_CHANGED');
                }
                foreach (BankStatement::where('statement_import_id', $i->id)->whereNotIn('status', ['approved', 'superseded'])->lockForUpdate()->get() as $old) {
                    $old->update(['status' => 'superseded', 'version' => $old->version + 1]);
                    app(AuditTrailService::class)->append('statements', 'statement.superseded', 'bank_statement', $old->id, $actor->id, $old->company_id, after: ['version' => $old->version, 'status' => 'superseded']);
                }
                $m = $result['metadata'];
                $hash = hash('sha256', json_encode($result, JSON_THROW_ON_ERROR));
                $statement = BankStatement::create(['id' => (string) Str::uuid(), 'statement_parse_run_id' => $run->id, 'statement_import_id' => $i->id, 'company_id' => $i->company_id, 'bank_account_id' => $account->id, 'environment' => $i->environment, 'source_checksum' => $i->checksum, 'period_start' => $m['period_start'], 'period_end' => $m['period_end'], 'currency_code' => $m['currency'], 'opening_balance' => $m['opening'], 'closing_balance' => $m['closing'], 'normalized_rows' => $result['rows'], 'source_checks' => $validation['checks'], 'evidence_status' => $validation['validated'] ? 'validated_source' : 'incomplete', 'maker_id' => $actor->id, 'status' => 'draft', 'version' => 1]);
                $current->update(['status' => 'completed', 'engine' => $result['engine'], 'result' => $result, 'result_hash' => $hash, 'pages_done' => $result['pages'], 'pages_total' => $result['pages'], 'completed_at' => now('UTC')]);
                app(RowInventory::class)->persist($current, $i, $result);
                if ($result['auto_mapping'] ?? null) {
                    app(AuditTrailService::class)->append('statements', 'parse.mapping_detected', 'statement_parse_run', $run->id, $actor->id, $i->company_id, after: ['label' => 'CSV_AUTO_V2', 'changed_fields' => $result['auto_mapping']['fields'], 'counts' => ['header_row' => $result['auto_mapping']['header_row'], 'rows' => count($result['rows'])], 'checksum' => $i->checksum]);
                }
                app(AuditTrailService::class)->append('statements', 'parse.completed', 'statement_parse_run', $run->id, $actor->id, $i->company_id, after: ['checksum' => $hash, 'status' => 'completed', 'entity_ids' => [$statement->id], 'counts' => ['pages' => $result['pages'], 'rows' => count($result['rows'])]]);
            }, 3);
        } catch (\Throwable $e) {
            $this->failed($id, $e instanceof DomainException && preg_match('/^(PARSER|DECIMAL|INTAKE)_[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'PARSER_PROCESS_FAILED');
        }
    }

    public function failed(string $id, string $reason = 'PARSER_WORKER_FAILED'): void
    {
        DB::transaction(function () use ($id, $reason) {
            $r = StatementParseRun::whereKey($id)->lockForUpdate()->first();
            if (! $r || in_array($r->status, ['completed', 'failed'], true)) {
                return;
            }
            $i = StatementImport::findOrFail($r->statement_import_id);
            if ($i->environment !== config('faros.data_partition')) {
                return;
            }
            $r->update(['status' => 'failed', 'error_code' => $reason, 'completed_at' => now('UTC')]);
            app(AuditTrailService::class)->append('statements', 'parse.failed', 'statement_parse_run', $id, $r->actor_id, $i->company_id, after: ['status' => 'failed', 'reason_code' => $reason]);
        }, 3);
    }
}
