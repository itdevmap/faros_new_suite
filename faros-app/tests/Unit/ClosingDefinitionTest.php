<?php

namespace Tests\Unit;

use App\Models\SapDataSource;
use App\Services\Closing\ClosingDefinition;
use App\Services\Closing\ClosingReport;
use Tests\TestCase;

/** User-confirmed provisional semantics; no financial rows or SAP HTTP are written. */
class ClosingDefinitionTest extends TestCase
{
    private function source(int $id = 2147483000): SapDataSource
    {
        return (new SapDataSource)->forceFill(['id' => $id, 'company_id' => $id, 'version' => 7, 'environment' => 'Testing', 'company_db' => 'SYNTHETIC_'.$id]);
    }

    public function test_user_defaults_classify_revenue_and_cogs_with_exact_statement_signs(): void
    {
        $s = new ClosingDefinition;
        $profile = $s->profile($this->source());
        $this->assertSame('provisional', $profile['status']);
        $this->assertSame('direct', $profile['cash_flow']['method']);
        $revenue = $s->account(['Code' => 'R', 'U_AA_LB_PROFIT' => 'Y', 'U_AA_LB_COST' => 'N'], $profile);
        $cost = $s->account(['Code' => 'C', 'U_AA_LB_PROFIT' => 'N', 'U_AA_LB_COST' => 'Y'], $profile);
        $this->assertSame(['pl_group' => 'revenue', 'pl_sign' => -1, 'basis' => 'movement', 'sign' => -1], $revenue);
        $this->assertSame(['pl_group' => 'cogs', 'pl_sign' => -1, 'basis' => 'movement', 'sign' => 1], $cost);
        $this->assertSame([], $s->account(['Code' => 'OTHER', 'U_AA_LB_PROFIT' => 'N', 'U_AA_LB_COST' => 'N'], $profile));
        $this->assertSame([], $s->account(['Code' => 'MISSING'], $profile));
        $this->assertFalse($s->cashReady($profile['cash_flow']));
        $this->assertStringContainsString('AA_LB_PROFIT=Y', implode(';', $s->labels($profile)));
    }

    public function test_conflicting_flags_are_rejected_instead_of_double_counted(): void
    {
        $s = new ClosingDefinition;
        $this->expectExceptionMessage('REPORT_UDF_PNL_CONFLICT');
        $s->account(['Code' => 'CONFLICT', 'U_AA_LB_PROFIT' => 'Y', 'U_AA_LB_COST' => 'Y'], $s->profile($this->source()));
    }

    public function test_later_source_rules_and_account_override_do_not_leak_to_another_source(): void
    {
        $s = new ClosingDefinition;
        $source = $this->source();
        $override = $s->profile($source);
        $override['revision'] = 'SYNTHETIC-r2';
        $override['status'] = 'configured';
        $override['pl_rules'] = ['pl_cost' => ['group' => 'operating_expense', 'sign' => -1]];
        $override['accounts']['EXCEPTION'] = ['basis' => 'movement', 'sign' => 1, 'pl_group' => 'tax', 'pl_sign' => -1];
        config(['closing.profiles.'.$source->id => $override]);
        $changed = $s->profile($source);
        $this->assertSame('operating_expense', $s->account(['Code' => 'C', 'U_AA_LB_COST' => 'Y'], $changed)['pl_group']);
        $this->assertSame('tax', $s->account(['Code' => 'EXCEPTION', 'U_AA_LB_PROFIT' => 'Y', 'U_AA_LB_COST' => 'Y'], $changed)['pl_group']);
        $this->assertSame('cogs', $s->account(['Code' => 'C', 'U_AA_LB_COST' => 'Y'], $s->profile($this->source(2147482999)))['pl_group']);
        $source->version = 8;
        $this->expectExceptionMessage('REPORT_PROFILE_SOURCE_CHANGED');
        $s->profile($source);
    }

    public function test_rules_can_be_disabled_without_falling_back_to_the_provisional_meaning(): void
    {
        $s = new ClosingDefinition;
        $source = $this->source();
        $override = $s->profile($source);
        $override['pl_rules'] = [];
        config(['closing.profiles.'.$source->id => $override]);
        $this->assertSame([], $s->account(['Code' => 'R', 'U_AA_LB_PROFIT' => 'Y'], $s->profile($source)));
    }

    public function test_invalid_rules_and_unsupported_method_fail_closed(): void
    {
        $s = new ClosingDefinition;
        foreach ([['unknown_flag' => ['group' => 'revenue', 'sign' => -1]], ['pl_cost' => ['group' => 'unknown', 'sign' => -1]], ['pl_profit' => ['group' => 'revenue', 'sign' => 0]]] as $rules) {
            config(['closing.defaults.pl_rules' => $rules]);
            try {
                $s->profile($this->source());
                $this->fail('Invalid financial rules accepted');
            } catch (\DomainException $e) {
                $this->assertSame('REPORT_UDF_RULE_INVALID', $e->getMessage());
            }
        }
        $this->expectExceptionMessage('REPORT_CASH_FLOW_METHOD_UNSUPPORTED');
        $s->cashReady(['method' => 'indirect']);
    }

    public function test_direct_adapter_preserves_signed_cash_allocations_and_rejects_unproven_totals(): void
    {
        $s = new ClosingDefinition;
        $definition = ['method' => 'direct', 'allocation' => 'native_assignments', 'evidence_reference' => 'SYNTHETIC', 'cash_accounts' => ['CASH'], 'id_field' => 'Item', 'amount_field' => 'Amount', 'items' => ['PAY' => ['group' => 'operating', 'label' => 'SYNTHETIC']]];
        $this->assertTrue($s->cashReady($definition));
        $line = ['net' => '-30.0001', 'cash_assignments' => [['Item' => 'PAY', 'Amount' => '-30.0001']]];
        $this->assertSame('-30.0001', app(ClosingReport::class)->cashContributions($line, $definition)[0]['amount']);
        $line['net'] = '-30.0000';
        $this->expectExceptionMessage('CASH_ASSIGNMENT_TOTAL_DIFFERENCE');
        app(ClosingReport::class)->cashContributions($line, $definition);
    }
}
