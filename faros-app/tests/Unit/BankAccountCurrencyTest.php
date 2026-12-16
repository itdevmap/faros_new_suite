<?php

namespace Tests\Unit;

use App\Models\{BankAccount, SapDataSource, SapSnapshot};
use App\Services\Reconciliation\BankReconciliation;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BankAccountCurrencyTest extends TestCase
{
    private function scenario(array $change): array
    {
        config(['sap.local_currencies' => []]);
        $account = (new BankAccount)->forceFill(['id'=>7,'company_id'=>2,'sap_data_source_id'=>9,'environment'=>'Testing','currency_code'=>$change['bank']??'IDR','gl_account'=>'BANK']);
        if (array_key_exists('local', $change)) config(['sap.local_currencies.9'=>$change['local']]);
        $coa = $change['coa'] ?? ['Code'=>'BANK','AcctCurrency'=>'IDR'];
        $line = array_replace(['Line_ID'=>0,'AccountCode'=>'BANK','Debit'=>'100','Credit'=>'0'], $change['line']??[]);
        $e = ['snapshot'=>new SapSnapshot(['period_start'=>'2026-10-01','period_end'=>'2026-10-31']), 'source'=>(new SapDataSource)->forceFill(['id'=>9]),
            'objects'=>['ChartOfAccounts'=>[$coa], 'JournalEntries'=>[['JdtNum'=>30,'ReferenceDate'=>'2026-10-08','JournalEntryLines'=>[$line]]]]];
        return [$account,$e];
    }

    public static function validBasis(): array
    {
        return [
            'fixed registered IDR without env entry'=>[[], '100.0000'],
            'fixed registered IDR null FC'=>[['line'=>['FCCurrency'=>null]], '100.0000'],
            'fixed registered IDR empty FC and zero FC values'=>[['line'=>['FCCurrency'=>'','FCDebit'=>'0','FCCredit'=>'0']], '100.0000'],
            'fixed registered non-IDR without env entry'=>[['bank'=>'USD','coa'=>['Code'=>'BANK','AcctCurrency'=>'USD']], '100.0000'],
            'legacy fixed currency alias'=>[['coa'=>['Code'=>'BANK','Currency'=>'IDR']], '100.0000'],
            'matching configured local basis'=>[['local'=>'IDR'], '100.0000'],
            'multicurrency known local basis'=>[['local'=>'IDR','coa'=>['Code'=>'BANK','AcctCurrency'=>'##']], '100.0000'],
            'foreign uses FC amounts instead of LC'=>[['bank'=>'USD','local'=>'IDR','coa'=>['Code'=>'BANK','AcctCurrency'=>'USD'],'line'=>['FCCurrency'=>'USD','FCDebit'=>'7.25','FCCredit'=>'0']], '7.2500'],
            'multicurrency explicit matching FC'=>[['coa'=>['Code'=>'BANK','AcctCurrency'=>'##'],'line'=>['FCCurrency'=>'IDR','FCDebit'=>'8.5','FCCredit'=>'0']], '8.5000'],
        ];
    }

    #[DataProvider('validBasis')]
    public function test_registered_currency_selects_an_explicit_safe_amount_basis(array $change, string $amount): void
    {
        [$account,$e]=$this->scenario($change);
        $lines=app(BankReconciliation::class)->lines($e,$account,'2026-10-31');
        $this->assertSame($amount,$lines['30:0']['amount']);
        $this->assertSame($account->currency_code,$lines['30:0']['currency']);
    }

    public static function invalidBasis(): array
    {
        return [
            'multi without LC or FC'=>[['coa'=>['Code'=>'BANK','AcctCurrency'=>'##']]],
            'missing mapped GL'=>[['coa'=>['Code'=>'OTHER','AcctCurrency'=>'IDR']]],
            'missing GL currency'=>[['coa'=>['Code'=>'BANK']]],
            'wrong GL currency'=>[['coa'=>['Code'=>'BANK','AcctCurrency'=>'USD']]],
            'conflicting GL aliases'=>[['coa'=>['Code'=>'BANK','AcctCurrency'=>'IDR','Currency'=>'USD']]],
            'explicit different FC'=>[['line'=>['FCCurrency'=>'USD','FCDebit'=>'100','FCCredit'=>'0']]],
            'malformed FC'=>[['line'=>['FCCurrency'=>false]]],
            'whitespace FC'=>[['line'=>['FCCurrency'=>' ']]],
            'known contradictory LC'=>[['local'=>'USD']],
            'invalid empty LC config'=>[['local'=>'']],
            'multicurrency contradictory LC'=>[['local'=>'USD','coa'=>['Code'=>'BANK','AcctCurrency'=>'##']]],
            'missing FC label with nonzero debit'=>[['line'=>['FCDebit'=>'2','FCCredit'=>'0']]],
            'missing FC label with nonzero credit'=>[['line'=>['FCDebit'=>'0','FCCredit'=>'2']]],
            'known LC does not hide unlabeled foreign amount'=>[['local'=>'IDR','line'=>['FCDebit'=>'2']]],
        ];
    }

    #[DataProvider('invalidBasis')]
    public function test_conflicting_or_ambiguous_evidence_cannot_override_account_identity(array $change): void
    {
        [$account,$e]=$this->scenario($change);
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('BANK_GL_CURRENCY_UNPROVEN');
        app(BankReconciliation::class)->lines($e,$account,'2026-10-31');
    }

    public function test_explicit_fc_never_falls_back_to_lc_when_fc_amounts_are_missing(): void
    {
        [$account,$e]=$this->scenario(['line'=>['FCCurrency'=>'IDR']]);
        $this->expectExceptionMessage('DECIMAL_EXACT_STRING_REQUIRED');
        app(BankReconciliation::class)->lines($e,$account,'2026-10-31');
    }
}
