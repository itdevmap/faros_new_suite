<?php

namespace Tests\Unit;

use App\Models\BankTransaction;
use App\Services\Reconciliation\BankCandidateGraph;
use App\Services\Reconciliation\BankInvoicePayee;
use Tests\TestCase;

class BankInvoicePayeeTest extends TestCase
{
    private function proof(): array
    {
        return app(BankInvoicePayee::class)->project([
            'DocType' => 'dDocument_Service', 'CardName' => 'Cash',
            'Comments' => 'Klaim ditransfer ke Rek BCA 000000123 an Nadia Putri Permatasi.',
        ]);
    }

    private function transaction(string $name = 'NADIA PUTRI PERMATA'): BankTransaction
    {
        return new BankTransaction([
            'transaction_date' => '2026-11-02', 'currency_code' => 'IDR',
            'debit_amount' => '300000', 'credit_amount' => '0', 'reference' => 'REF1',
            'description' => 'TRSF E-BANKING DB 0211/FTSCY/WS 300000.00 KLAIM '.$name,
        ]);
    }

    public function test_known_bank_narrative_accepts_only_bounded_final_name_truncation(): void
    {
        $service = app(BankInvoicePayee::class);
        $line = ['date' => '2026-11-02', 'invoice_payee' => $this->proof()];
        $this->assertSame('sap_invoice_payee', $service->method($this->transaction('NADIA PUTRI PERMATASI'), $line, null));
        foreach (['NADIA PUTRI PERMATAS', 'NADIA PUTRI PERMATA'] as $name) {
            $this->assertSame('sap_invoice_payee_truncated', $service->method($this->transaction($name), $line, null));
        }
        foreach (['NADIA PUTRI PERMAT', 'NADIA PUTRA PERMATA', 'NADIA PERMATA', 'NADIA PUTRI PERMATO'] as $name) {
            $this->assertFalse($service->matches($this->transaction($name), $line, null));
        }
        $other = $this->transaction();
        $other->description = 'TRANSFER NADIA PUTRI PERMATA';
        $this->assertFalse($service->matches($other, $line, null));
        $this->assertFalse($service->matches($this->transaction(), $line, ['status' => 'ambiguous']));
        $this->assertFalse($service->matches($this->transaction(), array_replace($line, ['date' => '2026-11-01']), null));
        $this->assertStringNotContainsString('Nadia', json_encode($line));
        $this->assertStringNotContainsString('000000123', json_encode($line));
    }

    public function test_truncation_preserves_all_financial_gates_and_legacy_exact_proofs(): void
    {
        $tx = $this->transaction();
        $candidate = [
            'date' => '2026-11-02', 'currency' => 'IDR', 'signed' => '-300000',
            'references' => ['REF1'], 'relationship_proven' => true,
            'relationship_reasons' => ['PAYMENT_JOURNAL_ACCOUNT_AMOUNT_VERIFIED'],
            'invoice_payee' => $this->proof(),
        ];
        $graph = app(BankCandidateGraph::class);
        $result = $graph->evaluate($tx, $candidate, '300000', '300000', '2026-11-02', true);
        $this->assertTrue($result['eligible']);
        $this->assertSame(100, $result['confidence']['score']);
        $this->assertSame('sap_invoice_payee_truncated', $result['business_partner_verification']['method']);
        $this->assertFalse($graph->evaluate($tx, $candidate, '300000', '400000', '2026-11-02', true)['eligible']);
        $this->assertFalse($graph->evaluate($tx, $candidate, '300000', '300000', '2026-11-02', false)['eligible']);
        $this->assertFalse($graph->evaluate($tx, array_replace($candidate, ['relationship_proven' => false]), '300000', '300000', '2026-11-02', true)['eligible']);
        $legacy = $candidate;
        unset($legacy['invoice_payee']['truncated_name_hashes']);
        $this->assertSame('sap_invoice_payee', app(BankInvoicePayee::class)->method($this->transaction('NADIA PUTRI PERMATASI'), $legacy, null));
        $this->assertNull(app(BankInvoicePayee::class)->method($tx, $legacy, null));
    }
}
