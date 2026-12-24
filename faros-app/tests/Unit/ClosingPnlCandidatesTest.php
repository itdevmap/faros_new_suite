<?php

namespace Tests\Unit;

use App\Services\Closing\ClosingDefinition;
use App\Services\Closing\ClosingPnlCandidates;
use Tests\TestCase;

class ClosingPnlCandidatesTest extends TestCase
{
    public function test_only_confirmed_flags_map_while_names_and_parent_groups_remain_review_candidates(): void
    {
        $profile = config('closing.defaults');
        $rows = [['Code' => 'ROOT', 'Name' => 'Beban Operasional', 'AccountType' => 'at_Expenses'],
            ['Code' => 'CHILD', 'Name' => 'Synthetic administration', 'FatherAccountKey' => 'ROOT', 'AccountType' => 'at_Expenses', 'U_AA_TUSER' => 'NEVER EXPOSE'],
            ['Code' => 'TAX', 'Name' => 'Pajak Penghasilan', 'AccountType' => 'at_Expenses'],
            ['Code' => 'REV', 'Name' => 'Synthetic sales', 'AccountType' => 'at_Revenues', 'U_AA_LB_PROFIT' => 'Y'],
            ['Code' => 'COST', 'Name' => 'Synthetic cost', 'AccountType' => 'at_Expenses', 'U_AA_LB_COST' => 'Y']];
        $out = array_column((new ClosingPnlCandidates)->build($rows, $profile), null, 'account_code');
        $this->assertSame('operating_expense', $out['CHILD']['recommendation']);
        $this->assertSame('UNMAPPED', $out['CHILD']['status']);
        $this->assertNull($out['CHILD']['verified_group']);
        $this->assertFalse($out['CHILD']['automatic_promotion']);
        $this->assertArrayNotHasKey('U_AA_TUSER', $out['CHILD']['udf']);
        $this->assertSame('tax', $out['TAX']['recommendation']);
        $this->assertTrue($out['TAX']['requires_finance_confirmation']);
        $this->assertSame('revenue', $out['REV']['verified_group']);
        $this->assertSame('cogs', $out['COST']['verified_group']);
        $this->assertSame([], app(ClosingDefinition::class)->account($rows[2], $profile));
    }

    public function test_same_native_code_in_different_hierarchies_is_never_shared_between_companies(): void
    {
        $s = new ClosingPnlCandidates;
        $a = $s->build([['Code' => 'SAME', 'Name' => 'Beban Operasional', 'AccountType' => 'at_Expenses']], config('closing.defaults'));
        $b = $s->build([['Code' => 'SAME', 'Name' => 'Beban Nonoperasional', 'AccountType' => 'at_Expenses']], config('closing.defaults'));
        $this->assertSame('operating_expense', $a[0]['recommendation']);
        $this->assertSame('nonoperating_expense', $b[0]['recommendation']);
        $this->assertSame('UNMAPPED', $a[0]['status']);
        $this->assertSame('UNMAPPED', $b[0]['status']);
    }

    public function test_broken_hierarchy_and_conflicting_udfs_are_reported_without_promoting_names(): void
    {
        $rows = [['Code' => 'A', 'Name' => 'Synthetic', 'AccountType' => 'at_Expenses', 'FatherAccountKey' => 'B'],
            ['Code' => 'B', 'Name' => 'Synthetic', 'AccountType' => 'at_Expenses', 'FatherAccountKey' => 'A'],
            ['Code' => 'C', 'Name' => 'Synthetic', 'AccountType' => 'at_Expenses', 'U_AA_LB_PROFIT' => 'Y', 'U_AA_LB_COST' => 'Y']];
        $out = (new ClosingPnlCandidates)->build($rows, config('closing.defaults'));
        $this->assertSame('COA_HIERARCHY_CYCLE_OR_DEPTH', $out[0]['reason']);
        $this->assertSame('REPORT_UDF_PNL_CONFLICT', $out[2]['reason']);
        $this->assertSame(['UNMAPPED'], array_values(array_unique(array_column($out, 'status'))));
    }
}
