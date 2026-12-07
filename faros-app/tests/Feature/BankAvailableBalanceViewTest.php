<?php

namespace Tests\Feature;

use Tests\TestCase;

class BankAvailableBalanceViewTest extends TestCase
{
    private function renderGroup(array $values): string
    {
        $group = array_replace(['currency' => 'IDR', 'rows' => [], 'bank_total' => null, 'gl_total' => null,
            'bank_subtotal' => null, 'gl_subtotal' => null, 'bank_known' => 0, 'account_count' => 2,
            'gl_known' => 0, 'coa_count' => 2, 'unmapped' => 0, 'difference' => null], $values);
        return view('workspace.pages.bank-balance-overview', ['bankBalanceOverview' => [
            'company' => ['company_code' => 'QA', 'company_name' => 'Synthetic view fixture'],
            'environment' => 'Testing', 'source_id' => 1, 'date' => '2026-10-31',
            'snapshot_cutoff' => '2026-11-18', 'groups' => [$group],
        ]])->render();
    }

    public function test_available_bank_and_gl_are_headline_values_despite_incomplete_other_accounts(): void
    {
        $html = $this->renderGroup(['bank_subtotal' => '64154337.3800', 'bank_known' => 1,
            'gl_subtotal' => '62000000.0000', 'gl_known' => 1]);
        $this->assertStringContainsString('data-balance-total="bank">Rp 64.154.337,38</strong>', $html);
        $this->assertStringContainsString('data-balance-total="gl">Rp 62.000.000</strong>', $html);
        $this->assertStringContainsString('1 rekening belum tersedia', $html);
        $this->assertStringContainsString('Sebagian saldo', $html);
        $this->assertStringContainsString('data-balance-total="difference">Belum tersedia</strong>', $html);
        $this->assertStringContainsString('Saldo rekening tersedia', $html);
    }

    public function test_proven_zero_is_shown_while_missing_evidence_is_not_zero(): void
    {
        $html = $this->renderGroup(['bank_subtotal' => '0.0000', 'bank_known' => 1]);
        $this->assertStringContainsString('data-balance-total="bank">Rp 0</strong>', $html);
        $this->assertStringContainsString('data-balance-total="gl">Belum tersedia</strong>', $html);
        $this->assertStringContainsString('Belum ada saldo GL yang terbukti', $html);
        $empty = $this->renderGroup([]);
        $this->assertStringContainsString('data-balance-total="bank">Belum tersedia</strong>', $empty);
    }

    public function test_complete_balances_keep_total_labels_and_proven_difference(): void
    {
        $html = $this->renderGroup(['bank_total' => '100.0000', 'gl_total' => '90.0000',
            'difference' => '10.0000', 'bank_known' => 2, 'gl_known' => 2]);
        $this->assertStringContainsString('Total saldo rekening', $html);
        $this->assertStringContainsString('Total saldo GL terkait', $html);
        $this->assertStringContainsString('data-balance-total="difference">Rp 10</strong>', $html);
        $this->assertStringNotContainsString('Sebagian saldo', $html);
    }

    public function test_partial_difference_compares_only_accounts_with_both_proven_balances(): void
    {
        $html=$this->renderGroup(['bank_subtotal'=>'100','gl_total'=>'900','bank_known'=>1,'gl_known'=>2,'paired_difference'=>'10.0000','paired_count'=>1]);
        $this->assertStringContainsString('data-balance-total="difference">Rp 10</strong>',$html);
        $this->assertStringContainsString('1 / 2 rekening memiliki kedua saldo',$html);
        $this->assertStringContainsString('Selisih rekening tersedia',$html);
        $this->assertStringNotContainsString('Rp -800',$html);
    }
}
