<?php

namespace Tests\Unit;

use App\Services\Closing\ClosingCashTransfers;
use App\Services\Closing\ClosingDefinition;
use App\Services\Closing\ClosingMetadataAudit;
use App\Services\Closing\ClosingReport;
use App\Services\Closing\ClosingReportComparison;
use App\Services\Sap\SapPolicy;
use DomainException;
use Tests\TestCase;

/** Technical synthetic contracts only, never evidence of actual SAP financial reconciliation. */
class ClosingActualValidationTest extends TestCase
{
    private function context(): array
    {
        return array_replace(array_fill_keys(ClosingReportComparison::CONTEXT, 'SYNTHETIC'), [
            'company_id' => 901, 'sap_data_source_id' => 901, 'source_version' => 1, 'environment' => 'Testing',
            'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'dimensions' => [], 'precision' => 'exact_4dp']);
    }

    private function report(array $rows, ?array $context = null): array
    {
        return ['context' => $context ?? $this->context(), 'rows' => $rows, 'provenance' => ['kind' => 'official_sap_export',
            'original_sha256' => hash('sha256', 'SYNTHETIC EXPORT'), 'original_filename' => 'SYNTHETIC.csv',
            'finance_reference' => 'SYNTHETIC TEST ONLY', 'report_name' => 'SYNTHETIC P&L', 'exported_at' => '2026-12-17T10:00:00Z']];
    }

    public function test_comparison_requires_external_evidence_and_preserves_missing_and_unmapped(): void
    {
        $rows = [['key' => 'revenue', 'amount' => '10.0001'], ['key' => 'tax', 'amount' => null, 'blocker' => 'UNMAPPED']];
        $s = new ClosingReportComparison;
        $pending = $s->compare($this->context(), $rows, null);
        $this->assertFalse($pending['official_export_supplied']);
        $this->assertFalse($pending['financial_approval']);
        $this->assertSame(['DATA NOT AVAILABLE', 'UNMAPPED'], array_column($pending['rows'], 'status'));
        $this->assertNull($pending['rows'][0]['sap_value']);
        $this->assertNull($pending['rows'][0]['difference']);
        $comparison = $s->compare($this->context(), $rows, $this->report([['key' => 'revenue', 'amount' => '10.0001'], ['key' => 'tax', 'amount' => '2'], ['key' => 'sap_only', 'amount' => '3']]), 'SYNTHETIC EXPORT');
        $this->assertSame(['MATCHED', 'UNMAPPED', 'UNMAPPED'], array_column($comparison['rows'], 'status'));
    }

    public function test_comparison_exact_difference_margins_and_provisional_context(): void
    {
        $s = new ClosingReportComparison;
        $f = [['key' => 'net', 'amount' => '-4.0001'], ['key' => 'margin', 'amount' => '33.33333333', 'unit' => 'percent']];
        $r = $this->report([['key' => 'net', 'amount' => '-4'], ['key' => 'margin', 'amount' => '33.33333332', 'unit' => 'percent']]);
        $result = $s->compare($this->context(), $f, $r, 'SYNTHETIC EXPORT');
        $this->assertSame(['MISMATCH', 'MISMATCH'], array_column($result['rows'], 'status'));
        $this->assertSame(['-0.0001', '0.00000001'], array_column($result['rows'], 'difference'));
        $context = $this->context();
        $context['template_name'] = null;
        $this->assertSame('NEED CONFIRMATION', $s->compare($context, $f, $r, 'SYNTHETIC EXPORT')['rows'][0]['status']);
        $f[0]['blocker'] = 'NEED CONFIRMATION';
        $this->assertSame('NEED CONFIRMATION', $s->compare($this->context(), $f, $r, 'SYNTHETIC EXPORT')['rows'][0]['status']);
    }

    public function test_export_hash_and_every_context_dimension_are_enforced(): void
    {
        $s = new ClosingReportComparison;
        $f = [['key' => 'revenue', 'amount' => '1']];
        $report = $this->report($f);
        foreach (ClosingReportComparison::CONTEXT as $key) {
            $bad = $report;
            $bad['context'][$key] = 'WRONG';
            try {
                $s->compare($this->context(), $f, $bad, 'SYNTHETIC EXPORT');
                $this->fail('Mismatched '.$key.' accepted');
            } catch (DomainException $e) {
                $this->assertSame('CLOSING_COMPARISON_CONTEXT_MISMATCH', $e->getMessage());
            }
        }
        $this->expectExceptionMessage('CLOSING_OFFICIAL_EXPORT_PROVENANCE_REQUIRED');
        $s->compare($this->context(), $f, $report, 'TAMPERED');
    }

    public function test_duplicate_rows_and_floating_money_are_rejected(): void
    {
        $s = new ClosingReportComparison;
        foreach ([[['key' => 'a', 'amount' => '1'], ['key' => 'a', 'amount' => '1']], [['key' => 'a', 'amount' => 0.1]]] as $rows) {
            try {
                $s->compare($this->context(), $rows, null);
                $this->fail('Unsafe rows accepted');
            } catch (DomainException $e) {
                $this->assertContains($e->getMessage(), ['CLOSING_COMPARISON_ROW_INVALID', 'DECIMAL_EXACT_STRING_REQUIRED']);
            }
        }
    }

    public function test_pure_cash_transfer_requires_complete_balanced_configured_cash_journal(): void
    {
        $s = new ClosingCashTransfers;
        $a = ['AccountCode' => 'SYNTH_CASH_A', 'Debit' => '25.0001', 'Credit' => '0'];
        $b = ['AccountCode' => 'SYNTH_CASH_B', 'Debit' => '0', 'Credit' => '25.0001'];
        $j = ['JournalEntryLines' => [$a, $b]];
        $cash = ['SYNTH_CASH_A', 'SYNTH_CASH_B'];
        $this->assertTrue($s->internal($j, $cash));
        $this->assertFalse($s->internal($j, []));
        $this->assertFalse($s->internal($j, ['SYNTH_CASH_A']));
        $j['JournalEntryLines'][1]['Credit'] = '24';
        $this->assertFalse($s->internal($j, $cash));
        $j['JournalEntryLines'][] = ['AccountCode' => 'EXPENSE', 'Debit' => '0', 'Credit' => '1.0001'];
        $this->assertFalse($s->internal($j, $cash));
        $j = ['JournalEntryLines' => [array_replace($a, ['Debit' => '-25.0001']), array_replace($b, ['Credit' => '-25.0001'])]];
        $this->assertTrue($s->internal($j, $cash));
        $this->assertSame([], app(ClosingReport::class)->cashContributions(['internal_cash_transfer' => true], []));
    }

    public function test_metadata_reads_do_not_open_writes_arbitrary_queries_or_actions(): void
    {
        $s = app(SapPolicy::class);
        foreach (['UserFieldsMD', 'CashFlowLineItems', 'FinancialReportTemplates', 'JournalEntryDocumentTypes', 'U_GROUP_CASHFLOW', 'SQLQueries', "SQLQueries('reviewed')/List"] as $path) {
            $s->request('GET', $path);
            foreach (['POST', 'PATCH', 'PUT', 'DELETE'] as $method) {
                try {
                    $s->request($method, $path);
                    $this->fail('Write accepted');
                } catch (DomainException $e) {
                    $this->assertSame('SAP_BUSINESS_WRITE_OR_PATH_FORBIDDEN', $e->getMessage());
                }
            }
        }
        foreach (["SQLQueries('x')/List/anything", "SQLQueries('x%27')/List", 'UserFieldsMD/../JournalEntries', 'CashFlowLineItems(1)', 'CashFlowLineItemsService_GetCashFlowLineItemList', 'CompanyService_UpdateAdminInfo', '$batch'] as $path) {
            try {
                $s->request('GET', $path);
                $this->fail('Arbitrary path accepted');
            } catch (DomainException $e) {
                $this->assertSame('SAP_BUSINESS_WRITE_OR_PATH_FORBIDDEN', $e->getMessage());
            }
        }
        $this->assertArrayNotHasKey('UserFieldsMD', config('sap.objects'));
        $this->assertArrayNotHasKey('CashFlowLineItems', config('sap.objects'));
    }

    public function test_metadata_schema_is_not_udf_business_meaning_and_unsafe_xml_is_denied(): void
    {
        $xml = '<Schema Namespace="TEST"><EntityType Name="Account"><Property Name="U_FLAG" Type="Edm.String" DefaultValue="N"/></EntityType><EntityContainer><EntitySet Name="ChartOfAccounts" EntityType="TEST.Account"/></EntityContainer></Schema>';
        $s = new ClosingMetadataAudit;
        $data = $s->parse($xml);
        $this->assertSame('N', $data['entities']['ChartOfAccounts']['properties']['U_FLAG']['default']);
        $this->assertArrayNotHasKey('business_meaning', $data);
        $this->expectExceptionMessage('CLOSING_METADATA_UNSAFE');
        $s->parse('<!DOCTYPE schema [<!ENTITY x SYSTEM "file:///secret">]>'.$xml);
    }

    public function test_pnl_journal_filters_require_valid_rules_and_confirmation_evidence(): void
    {
        $s = new ClosingDefinition;
        $this->assertTrue($s->includePnlLine(['net' => '0'], ['pl_journals' => ['excluded_original_types' => ['ttClosingBalance'], 'evidence_reference' => 'SYNTHETIC']]));
        foreach (['invalid', ['excluded_original_types' => [['invalid']]], ['excluded_original_types' => ['x', 'x']], ['excluded_original_types' => ['ttClosingBalance']]] as $rule) {
            try {
                $s->includePnlLine(['original_journal' => 'ttJournalEntry'], ['pl_journals' => $rule]);
                $this->fail('Unproven/invalid exclusion accepted');
            } catch (DomainException $e) {
                $this->assertContains($e->getMessage(), ['REPORT_PNL_JOURNAL_RULE_INVALID', 'REPORT_PNL_JOURNAL_EVIDENCE_REQUIRED']);
            }
        }
    }
}
