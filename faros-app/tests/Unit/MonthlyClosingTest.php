<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\AccessControl;
use App\Services\Reporting\ManagementReports;
use App\Services\Reporting\MonthlyClosing;
use DomainException;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;

class MonthlyClosingTest extends TestCase
{
    private function evidence(): array
    {
        $portfolio = ['enabled' => true, 'scope_complete' => true, 'expected_sources' => 2, 'verified_sources' => 2,
            'unknown' => 0, 'strict_unknown' => 0, 'closed_unmatched' => 0, 'discrepancy' => 0, 'issues' => [],
            'open_count' => 15, 'waiting' => 15, 'amount' => '125000.0000'];

        return ['policy' => 'internal-closing-v1', 'month_end' => '2026-11-30',
            'parameters' => ['company_ids' => [1], 'currency' => 'IDR', 'environment' => 'Production', 'sla_hours' => 48],
            'banks' => [['account_id' => 1, 'period_covered' => true, 'reason' => null, 'statement_proofs' => [['id' => 'proof', 'hash' => 'proof-v1']]]],
            'bank_transactions' => 10, 'bank_progress' => ['done' => 10, 'total' => 10, 'finalized' => 0],
            'bank_states' => [['bank_transaction_id' => 'tx', 'version' => 1, 'content_hash' => 'pair-A']],
            'portfolio' => ['ar' => $portfolio, 'ap' => $portfolio]];
    }

    public function test_known_open_invoices_and_nonfinal_cash_do_not_falsely_block_internal_closing(): void
    {
        $checks = (new MonthlyClosing)->evaluate($this->evidence(), '2026-12-01');
        $this->assertCount(5, $checks);
        $this->assertNotContains(false, array_column($checks, 'passed'));
        $this->assertStringContainsString('Approval kas tetap terpisah', $checks[2]['detail']);
    }

    public function test_partial_month_missing_statements_and_unmatched_bank_block_closing(): void
    {
        $evidence = $this->evidence();
        $evidence['banks'][0]['period_covered'] = false;
        $evidence['bank_progress']['done'] = 9;
        $checks = (new MonthlyClosing)->evaluate($evidence, '2026-11-20');
        $this->assertSame([false, false, false, true, true], array_column($checks, 'passed'));
        $this->assertFalse((new MonthlyClosing)->evaluate($this->evidence(), '2026-11-30')[0]['passed']);
    }

    public function test_uncertain_closed_relations_and_discrepancies_block_each_module(): void
    {
        $evidence = $this->evidence();
        $evidence['portfolio']['ar']['closed_unmatched'] = 1;
        $evidence['portfolio']['ap']['discrepancy'] = 1;
        $checks = (new MonthlyClosing)->evaluate($evidence, '2026-12-01');
        $this->assertFalse($checks[3]['passed']);
        $this->assertFalse($checks[4]['passed']);
    }

    public function test_missing_source_unknown_balances_and_disabled_modules_never_count_as_ready(): void
    {
        foreach (['unknown' => 1, 'verified_sources' => 1, 'scope_complete' => false, 'enabled' => false] as $key => $value) {
            $evidence = $this->evidence();
            $evidence['portfolio']['ar'][$key] = $value;
            $this->assertFalse((new MonthlyClosing)->evaluate($evidence, '2026-12-01')[3]['passed'], $key);
        }
    }

    public function test_zero_bank_movements_require_approved_month_coverage(): void
    {
        $evidence = $this->evidence();
        $evidence['bank_transactions'] = 0;
        $evidence['bank_progress'] = ['total' => null, 'done' => null];
        $service = new MonthlyClosing;
        $this->assertTrue($service->evaluate($evidence, '2026-12-01')[2]['passed']);
        $evidence['banks'] = [];
        $this->assertFalse($service->evaluate($evidence, '2026-12-01')[1]['passed']);
    }

    public function test_changed_pair_with_identical_totals_and_changed_source_proofs_invalidate_closing(): void
    {
        $service = new MonthlyClosing;
        $evidence = $this->evidence();
        $old = $service->fingerprint($evidence);
        $evidence['bank_states'][0]['content_hash'] = 'pair-B';
        $this->assertNotSame($old, $service->fingerprint($evidence));
        $evidence = $this->evidence();
        $evidence['banks'][0]['statement_proofs'][0]['hash'] = 'proof-v2';
        $this->assertNotSame($old, $service->fingerprint($evidence));
        $evidence = $this->evidence();
        $evidence['parameters']['company_ids'] = [2];
        $this->assertNotSame($old, $service->fingerprint($evidence));
    }

    public function test_sla_display_preference_does_not_change_closing_evidence(): void
    {
        $evidence = $this->evidence();
        $service = new MonthlyClosing;
        $old = $service->fingerprint($evidence);
        $evidence['parameters']['sla_hours'] = 72;
        $this->assertSame($old, $service->fingerprint($evidence));
    }

    public function test_month_end_balances_include_older_invoices_and_do_not_block_for_cancelled_unknowns(): void
    {
        $service = new MonthlyClosing;
        $input = $service->portfolioInput(['period_start' => '2026-11-01', 'cutoff' => '2026-11-30', 'company_ids' => [1]]);
        $this->assertArrayNotHasKey('period_start', $input);
        $this->assertSame('2026-11-30', $input['cutoff']);
        $evidence = $this->evidence();
        $evidence['portfolio']['ar']['strict_unknown'] = 2;
        $this->assertTrue($service->evaluate($evidence, '2026-12-01')[3]['passed']);
    }

    public function test_changed_evidence_is_rejected_before_signoff(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Bukti berubah');
        (new MonthlyClosing)->assertClosable(['fingerprint' => str_repeat('a', 64), 'ready' => true], str_repeat('b', 64));
    }

    public function test_incomplete_evidence_cannot_be_closed_even_with_matching_fingerprint(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Closing belum siap');
        (new MonthlyClosing)->assertClosable(['fingerprint' => str_repeat('a', 64), 'ready' => false], str_repeat('a', 64));
    }

    public function test_signoff_requires_all_three_company_approval_rights(): void
    {
        $container = Container::getInstance();
        $previous = $container->bound(AccessControl::class) ? $container->make(AccessControl::class) : null;
        $access = $this->createStub(AccessControl::class);
        $access->method('allows')->willReturnCallback(fn ($user, $permission, $company) => $company === 1 && in_array($permission, MonthlyClosing::APPROVALS, true));
        $container->instance(AccessControl::class, $access);
        try {
            $this->assertTrue((new MonthlyClosing)->canClose(new User, 1));
            $this->assertFalse((new MonthlyClosing)->canClose(new User, 2));
            $access = $this->createStub(AccessControl::class);
            $access->method('allows')->willReturnCallback(fn ($user, $permission) => $permission !== 'ap.approve');
            $container->instance(AccessControl::class, $access);
            $this->assertFalse((new MonthlyClosing)->canClose(new User, 1));
        } finally {
            if ($previous) {
                $container->instance(AccessControl::class, $previous);
            } else {
                $container->forgetInstance(AccessControl::class);
            }
        }
    }

    public function test_closing_export_keeps_notes_and_protects_spreadsheet_formulas(): void
    {
        $payload = ['parameters' => ['currency' => 'IDR', 'cutoff' => '2026-11-30'], 'companies' => [],
            'captured_at' => '2026-12-01 01:00:00', 'closing' => ['actor_name' => 'Manager', 'notes' => '=SUM(1,2)', 'fingerprint' => str_repeat('a', 64)]];
        $csv = (new ManagementReports)->csv($payload);
        $this->assertStringContainsString('INTERNAL_PERIOD_CLOSED', $csv);
        $this->assertStringContainsString("'=SUM(1,2)", $csv);
    }
}
