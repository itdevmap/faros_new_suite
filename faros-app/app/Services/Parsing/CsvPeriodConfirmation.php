<?php

namespace App\Services\Parsing;

use App\Models\AuditEvent;
use App\Models\StatementImport;
use App\Models\StatementParseRun;
use App\Services\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\Validator;

// Supplemental download selection is attributed evidence, never a fabricated source header.
class CsvPeriodConfirmation
{
    public function assertMapping(StatementParseRun $run): void
    {
        $mapping = $run->mapping;
        $event = AuditEvent::where('entity_id', $run->id)->where('action', 'parse.period_confirmed')->first();
        if (! array_key_exists('period', $mapping) && ! $event) {
            return;
        }
        $source = StatementImport::findOrFail($run->statement_import_id);
        $period = $mapping['period'] ?? null;
        $valid = is_array($period) && Validator::make($period, [
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start', 'before_or_equal:'.now('Asia/Jakarta')->toDateString()],
            'confirmed' => ['required', 'accepted'],
        ])->passes();
        if (! $valid || array_diff(array_keys($period), ['start', 'end', 'confirmed'])
            || ($period['confirmed'] ?? null) !== true || ($mapping['mode'] ?? '') !== 'auto' || !in_array($source->format, ['csv','xlsx','xls'], true)
            || \Carbon\CarbonImmutable::parse($period['start'])->diffInDays(\Carbon\CarbonImmutable::parse($period['end'])) > 366
            || $run->source_checksum !== $source->checksum
            || ! $event || $event->actor_id !== $run->actor_id || $event->company_id !== $source->company_id
            || ! app(AuditTrailService::class)->authenticate($event->id)
            || ($event->after_data['checksum'] ?? null) !== app(StatementParsing::class)->mappingChecksum($mapping)) {
            throw new DomainException('PARSER_PERIOD_EVIDENCE_INVALID');
        }
    }

    private function proof(StatementParseRun $run): array
    {
        return ['basis' => 'user_confirmed_bank_download', 'source_checksum' => $run->source_checksum,
            'start' => $run->mapping['period']['start'], 'end' => $run->mapping['period']['end']];
    }

    private function assertSourceCoverage(StatementParseRun $run, array $result): void
    {
        if (isset($result['coverage_month']) && (!preg_match('/^[0-9]{4}-(?:0[1-9]|1[0-2])$/D',$result['coverage_month'])
            || substr($run->mapping['period']['start'],0,7)!==$result['coverage_month']
            || substr($run->mapping['period']['end'],0,7)!==$result['coverage_month'])) {
            throw new DomainException('PARSER_PERIOD_SOURCE_CONFLICT');
        }
    }

    public function apply(StatementParseRun $run, array $result): array
    {
        $this->assertMapping($run);
        if (! isset($run->mapping['period'])) {
            return $result;
        }
        if ($result['metadata']['period_start'] !== null || $result['metadata']['period_end'] !== null) {
            throw new DomainException('PARSER_PERIOD_SOURCE_PRESENT');
        }
        $this->assertSourceCoverage($run,$result);
        $result['metadata']['period_start'] = $run->mapping['period']['start'];
        $result['metadata']['period_end'] = $run->mapping['period']['end'];
        $result['period_confirmation'] = $this->proof($run);

        return $result;
    }

    public function verify(StatementParseRun $run, array $result): void
    {
        $this->assertMapping($run);
        if (! isset($run->mapping['period'])) {
            if (isset($result['period_confirmation'])) {
                throw new DomainException('PARSER_PERIOD_EVIDENCE_INVALID');
            }

            return;
        }
        $expected = $this->proof($run);
        $this->assertSourceCoverage($run,$result);
        // MySQL JSON key order is canonicalized for comparison, not used as an integrity bypass.
        $actual = $result['period_confirmation'] ?? [];
        ksort($expected);
        ksort($actual);
        if ($actual !== $expected || $result['metadata']['period_start'] !== $run->mapping['period']['start']
            || $result['metadata']['period_end'] !== $run->mapping['period']['end']) {
            throw new DomainException('PARSER_PERIOD_EVIDENCE_INVALID');
        }
    }
}
