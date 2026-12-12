<?php

namespace Tests\Unit;

use App\Models\Bank;
use App\Services\Sap\SapCoaAccount;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class SapCoaAccountTest extends TestCase
{
    public static function cases(): iterable
    {
        yield 'code and leading zero' => ['bNi 0123456789', 'bank', '0123456789', null];
        yield 'name normalization' => ['Bank CiMb--  NiAgA IDR (1234567890123)', 'bank', '1234567890123', null];
        yield 'hyphen grouping' => ['BNI IDR 012-345-6789', 'bank', '0123456789', null];
        yield 'account token after separator' => ['BNI - 0123456789', 'bank', '0123456789', null];
        yield 'multiple numbers' => ['BNI 0123456789 9876543210', 'bank', null, 'unproven_identity'];
        yield 'branch' => ['BNI cabang 0123456789', 'bank', null, 'unproven_identity'];
        yield 'date' => ['BNI 20261210', 'bank', null, 'unproven_identity'];
        yield 'masked bank' => ['BNI xx0123456789', 'bank', null, 'unproven_identity'];
        yield 'missing' => ['BNI Operasional', 'bank', null, 'unproven_identity'];
        yield 'placeholder' => ['BNI 0000000000', 'bank', null, 'unproven_identity'];
        yield 'substring false positive' => ['XBNI 0123456789', 'bank', null, 'unrelated'];
        yield 'two masters' => ['BNI CIMB 0123456789', 'bank', null, 'ambiguous_bank'];
        yield 'inactive term excluded at catalog boundary' => ['BANKLAIN 0123456789', 'bank', null, 'unrelated'];
        yield 'expense precedence' => ['Biaya Kartu Kredit BNI', 'card', null, 'excluded'];
        yield 'interest' => ['BNI bunga 0123456789', 'bank', null, 'excluded'];
        yield 'clearing' => ['BNI clearing 0123456789', 'bank', null, 'excluded'];
        yield 'loan' => ['BNI pinjaman 0123456789', 'bank', null, 'excluded'];
        yield 'explicit card liability' => ['Kartu Kredit BNI 4 digit terakhir 0073', 'card', '0073', null];
        yield 'English card keyword and masked suffix' => ['Credit Card BNI ****0073', 'card', '0073', null];
        yield 'unqualified digits' => ['Credit Card BNI 2026', 'card', null, 'unproven_identity'];
        yield 'ambiguous multiple suffixes' => ['Credit Card BNI ****0073 ****5523', 'card', null, 'unproven_identity'];
        yield 'full PAN' => ['Credit Card BNI 4111-1111-1111-1111', 'card', null, 'unproven_identity'];
        yield 'full PAN followed by label' => ['Credit Card BNI 4111111111111111 last four 1111', 'card', null, 'unproven_identity'];
    }

    #[DataProvider('cases')]
    public function test_classifier(string $name, string $kind, ?string $identity, ?string $reason): void
    {
        $service = app(SapCoaAccount::class);
        $terms = $service->bankTerms([
            (new Bank)->forceFill(['id' => 1, 'code' => 'BNI', 'name' => 'Bank BNI', 'is_active' => true]),
            (new Bank)->forceFill(['id' => 2, 'code' => 'CIMB', 'name' => 'CIMB Niaga', 'is_active' => true]),
        ]);
        $result = $service->classify([
            'Name' => $name, 'Code' => 'GL_FIXTURE', 'ActiveAccount' => 'tYES', 'FrozenFor' => 'tNO',
            'CashAccount' => $kind === 'card' ? 'tNO' : 'tYES', 'AcctCurrency' => 'IDR',
        ] + ($kind === 'card' ? ['AccountCategory' => 'Current Liabilities'] : []), $terms);

        $this->assertSame($kind, $result['kind']);
        $this->assertSame($identity, $result['identity']);
        $this->assertSame($reason, $result['reason']);
    }

    public function test_ineligible_and_ambiguous_metadata_remain_unproven(): void
    {
        $service = app(SapCoaAccount::class);
        $terms = ['bni' => [1]];
        $row = ['Name' => 'BNI 0123456789', 'Code' => 'GL_FIXTURE', 'ActiveAccount' => 'tYES', 'FrozenFor' => 'tNO', 'CashAccount' => 'tYES', 'AcctCurrency' => 'IDR'];
        foreach ([
            ['FormatCode' => '0123456789'],
            ['Code' => '0123456789'],
            ['AcctCurrency' => '##'],
            ['Currency' => 'USD'],
            ['ActiveAccount' => 'tNO'],
            ['FrozenFor' => 'tYES'],
            ['Postable' => 'tNO'],
            ['AccountType' => 'at_Expenses'],
            ['Name' => 'Kartu Kredit BNI ***0073', 'CashAccount' => 'tNO'],
        ] as $fields) {
            $this->assertNotNull($service->classify(array_replace($row, $fields), $terms)['reason']);
        }
    }
}
