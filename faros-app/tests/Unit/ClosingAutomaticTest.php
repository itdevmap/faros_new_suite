<?php

namespace Tests\Unit;

use App\Models\SapDataSource;
use App\Services\Closing\ClosingApiComparison;
use App\Services\Closing\ClosingJournalValidation;
use App\Services\Closing\ClosingReadApi;
use App\Services\Closing\ClosingSqlQuery;
use App\Services\Closing\ClosingSyncPlanner;
use App\Services\Sap\SapClient;
use App\Services\Sap\SapPolicy;
use DomainException;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Synthetic API contracts only; no live SAP or Finance acceptance claim. */
class ClosingAutomaticTest extends TestCase
{
    public function test_monthly_history_is_contiguous_recent_first_and_invalid_cutoffs_fail(): void
    {
        $p = new ClosingSyncPlanner;
        $windows = $p->months('2024-02-17', '2026-12-16');
        $this->assertCount(35, $windows);
        $this->assertSame(['start' => '2026-12-01', 'end' => '2026-12-16'], $windows[0]);
        $this->assertSame(['start' => '2024-02-17', 'end' => '2024-02-29'], end($windows));
        foreach ($windows as $i => $w) {
            $this->assertLessThanOrEqual(31, (new \DateTimeImmutable($w['start']))->diff(new \DateTimeImmutable($w['end']))->days + 1);
            if ($i > 0) {
                $this->assertSame($windows[$i - 1]['start'], (new \DateTimeImmutable($w['end']))->modify('+1 day')->format('Y-m-d'));
            }
        }
        foreach ([['2026-02-30', '2026-03-01'], ['2026-11-01', '2026-10-01']] as [$a, $b]) {
            try {
                $p->months($a, $b);
                $this->fail('Invalid window');
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_backdated_arrivals_select_old_months_and_invalid_or_duplicate_cursor_fails(): void
    {
        $p = new ClosingSyncPlanner;
        $this->assertSame(['cursor' => 13, 'months' => ['2024-01', '2026-11']], $p->arrivals([
            ['JdtNum' => 11, 'ReferenceDate' => '2024-01-31'], ['JdtNum' => 12, 'ReferenceDate' => '2026-11-15'], ['JdtNum' => 13, 'ReferenceDate' => '2024-01-01']], 10));
        foreach ([['JdtNum' => 10, 'ReferenceDate' => '2026-11-01'], ['JdtNum' => 11, 'ReferenceDate' => '2026-02-30'], ['JdtNum' => 11, 'ReferenceDate' => '2999-01-01'], ['JdtNum' => '11', 'ReferenceDate' => '2026-11-01']] as $bad) {
            try {
                $p->arrivals([$bad], 10);
                $this->fail('Invalid arrival');
            } catch (DomainException $e) {
                $this->assertSame('CLOSING_SYNC_CURSOR_INVALID', $e->getMessage());
            }
        }
    }

    public function test_journal_validation_rejects_missing_duplicate_and_unbalanced_details_but_keeps_negative_reversals(): void
    {
        $s = new ClosingJournalValidation;
        $j = ['JdtNum' => 1, 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'SYNTH_A', 'Debit' => '-9.0001', 'Credit' => '0'], ['Line_ID' => 1, 'AccountCode' => 'SYNTH_B', 'Debit' => '0', 'Credit' => '-9.0001']]];
        $s->check($j);
        $this->addToAssertionCount(1);
        $bad = $j;
        $bad['JournalEntryLines'][1]['Credit'] = '-9';
        $duplicate = $j;
        $duplicate['JournalEntryLines'][1]['Line_ID'] = 0;
        foreach ([$bad, $duplicate, ['JdtNum' => 1, 'JournalEntryLines' => []]] as $row) {
            try {
                $s->check($row);
                $this->fail('Incomplete journal accepted');
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_safe_query_definition_is_hash_reviewable_and_mutating_or_cross_schema_queries_are_refused(): void
    {
        $s = new ClosingSqlQuery;
        $s->assertSelect('SELECT "JdtNum" FROM "OJDT" WHERE "RefDate" >= :start_date', ['OJDT']);
        $this->addToAssertionCount(1);
        foreach (['DELETE FROM OJDT', 'SELECT * INTO target FROM OJDT', 'SELECT * FROM "OTHER"."OJDT"', 'SELECT * FROM JDT1', 'SELECT * FROM OJDT; DROP TABLE OJDT', 'CALL report()', 'SELECT * FROM OJDT -- comment'] as $sql) {
            try {
                $s->assertSelect($sql, ['OJDT']);
                $this->fail('Unsafe SQL');
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
        $policy = app(SapPolicy::class);
        foreach (['CompanyService_GetAdminInfo', 'CompanyService_GetCompanyInfo'] as $path) {
            $policy->request('POST', $path);
            $this->addToAssertionCount(1);
        }
        foreach (['CompanyService_UpdateAdminInfo', 'JournalEntries', 'SQLQueries', '$batch'] as $path) {
            try {
                $policy->request('POST', $path);
                $this->fail('SAP mutation');
            } catch (DomainException $e) {
                $this->assertSame('SAP_BUSINESS_WRITE_OR_PATH_FORBIDDEN', $e->getMessage());
            }
        }
    }

    public function test_read_pagination_preserves_filter_and_decimal_and_rejects_duplicate_and_external_next_link(): void
    {
        $source = (new SapDataSource)->forceFill(['base_url' => 'https://erp.example.invalid:50000/b1s/v2']);
        $client = $this->mock(SapClient::class);
        $reply = fn ($body) => new Response(new PsrResponse(200, [], $body));
        $client->shouldReceive('send')->once()->with($source, 'GET', 'SQLQueries', ['$filter' => 'x'], 50)->andReturn($reply('{"value":[{"Code":"a","Amount":123456789012.0001}],"odata.nextLink":"SQLQueries?$skip=1"}'));
        $client->shouldReceive('send')->once()->with($source, 'GET', 'SQLQueries', ['$filter' => 'x', '$skip' => '1'], 50)->andReturn($reply('{"value":[{"Code":"b"}]}'));
        $out = app(ClosingReadApi::class)->collection($client, $source, 'SQLQueries', ['$filter' => 'x'], 'Code');
        $this->assertSame('123456789012.0001', $out[0]['Amount']);
        $this->assertCount(2, $out);
        foreach (['{"value":[{"Code":"a"},{"Code":"a"}]}', '{"value":[{"Code":"a"}],"odata.nextLink":"https://elsewhere.invalid/SQLQueries?$skip=1"}'] as $body) {
            $fake = \Mockery::mock(SapClient::class);
            $fake->shouldReceive('send')->once()->andReturn($reply($body));
            try {
                app(ClosingReadApi::class)->collection($fake, $source, 'SQLQueries', [], 'Code');
                $this->fail('Unsafe pagination');
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_internal_arithmetic_never_implies_official_match_and_api_context_is_exact(): void
    {
        $s = new ClosingApiComparison;
        $context = ['company_id' => 901, 'environment' => 'Testing', 'period_start' => '2026-11-01'];
        $f = [['key' => 'revenue', 'amount' => '10.0001']];
        $this->assertSame('VALIDATION BLOCKED', $s->compare($context, $f, null)[0]['status']);
        $official = ['context' => $context, 'authority' => 'sap_official_report', 'finance_reference' => 'SYNTHETIC REVIEW', 'report_name' => 'SYNTHETIC SAP REPORT', 'query_sha256' => hash('sha256', 'SYNTHETIC'), 'rows' => $f];
        $this->assertSame('SAP OFFICIAL REPORT MATCHED', $s->compare($context, $f, $official)[0]['status']);
        $official['rows'][0]['amount'] = '10';
        $this->assertSame('0.0001', $s->compare($context, $f, $official)[0]['difference']);
        $this->assertSame('MISMATCH', $s->compare($context, $f, $official)[0]['status']);
        $official['context']['environment'] = 'Production';
        $this->expectExceptionMessage('CLOSING_OFFICIAL_API_CONTEXT_UNPROVEN');
        $s->compare($context, $f, $official);
    }

    public function test_no_argument_documented_company_reads_use_json_object_and_other_posts_never_reach_transport(): void
    {
        Http::preventStrayRequests();
        Http::fake(fn () => Http::response(['LocalCurrency' => 'SYNTHETIC']));
        $source = (new SapDataSource)->forceFill(['base_url' => 'https://192.0.2.10:50000/b1s/v2', 'environment' => 'Testing', 'credentials' => ['verify_tls' => true]]);
        $client = app(SapClient::class);
        foreach (['CompanyService_GetAdminInfo', 'CompanyService_GetCompanyInfo'] as $path) {
            $this->assertSame(200, $client->send($source, 'POST', $path)->status());
        }
        Http::assertSentCount(2);
        Http::assertNotSent(fn ($r) => $r->method() !== 'POST' || $r->body() !== '{}');
        foreach (['CompanyService_UpdateAdminInfo', 'SQLQueries', 'JournalEntries'] as $path) {
            try {
                $client->send($source, 'POST', $path);
                $this->fail('SAP write reached transport');
            } catch (DomainException $e) {
                $this->assertSame('SAP_BUSINESS_WRITE_OR_PATH_FORBIDDEN', $e->getMessage());
            }
        }
        Http::assertSentCount(2);
    }
}
