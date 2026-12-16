<?php

namespace App\Services\Parsing;

use App\Models\AuditEvent;
use App\Models\BankStatement;
use App\Models\StatementCorrection;
use App\Models\StatementImport;
use App\Models\StatementParseRun;
use DomainException;

class StatementEvidence
{
    public function check(BankStatement $s): array
    {
        $source = StatementImport::findOrFail($s->statement_import_id);
        $account = app(StatementParsing::class)->ready($source);
        if ($s->company_id !== $source->company_id || $s->environment !== $source->environment || $s->bank_account_id !== $source->bank_account_id || $s->source_checksum !== $source->checksum) {
            throw new DomainException('STATEMENT_SOURCE_NAMESPACE');
        }
        $run = StatementParseRun::whereKey($s->statement_parse_run_id)->where('statement_import_id', $source->id)->where('status', 'completed')->firstOrFail();
        app(StatementParsing::class)->assertDateOrderEvidence($run);
        app(MaybankCsvLayout::class)->assertEvidence($run);
        $result = $run->result;
        if (! $result || ! hash_equals($run->result_hash, hash('sha256', json_encode($result, JSON_THROW_ON_ERROR)))) {
            throw new DomainException('STATEMENT_PARSE_TAMPERED');
        }
        $event = AuditEvent::where('action', 'parse.completed')->where('entity_id', $run->id)->first();
        if (! $event || ($event->after_data['checksum'] ?? null) !== $run->result_hash) {
            throw new DomainException('STATEMENT_PARSE_AUDIT_MISSING');
        }
        app(CsvPeriodConfirmation::class)->verify($run, $result);
        app(StatementUploadPeriod::class)->verify($run, $result);
        if (($result['auto_mapping']['layout']??null)!==($run->mapping['layout']??null)) throw new DomainException('PARSER_LAYOUT_EVIDENCE_INVALID');
        $rows = $result['rows'];
        $corrections = StatementCorrection::where('bank_statement_id', $s->id)->orderBy('version')->get();
        $correctionAudits = AuditEvent::where('action', 'statement.corrected')->whereIn('entity_id', $corrections->pluck('id'))->get()->keyBy('entity_id');
        foreach ($corrections as $correction) {
            $before = $correction->before_data;
            $after = $correction->after_data;
            $hash = hash('sha256', json_encode(['before' => $before, 'after' => $after, 'reason' => $correction->reason_code, 'version' => $correction->version], JSON_THROW_ON_ERROR));
            $audit = $correctionAudits->get($correction->id);
            if (! hash_equals($correction->change_hash, $hash) || ! $audit || ($audit->after_data['checksum'] ?? null) !== $hash) {
                throw new DomainException('STATEMENT_CORRECTION_TAMPERED');
            }
            foreach ($before as $position => $row) {
                if (! isset($rows[$position]) || $rows[$position] !== $row) {
                    throw new DomainException('STATEMENT_CORRECTION_CHAIN');
                }
            }
            foreach ($after as $position => $row) {
                $rows[$position] = $row;
            }
        }
        if ($rows !== $s->normalized_rows) {
            throw new DomainException('STATEMENT_ROWS_CHANGED');
        }
        $m = $result['metadata'];
        if ($s->period_start !== $m['period_start'] || $s->period_end !== $m['period_end'] || $s->currency_code !== $m['currency'] || $s->opening_balance !== $m['opening'] || $s->closing_balance !== $m['closing']) {
            throw new DomainException('STATEMENT_METADATA_CHANGED');
        }
        $validation = app(StatementValidation::class)->check($account, $result, $rows, $source->checksum);

        return ['source' => $source, 'account' => $account, 'result' => $result, 'rows' => $rows, 'validation' => $validation];
    }
}
