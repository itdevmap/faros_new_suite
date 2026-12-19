<?php
namespace Tests\Unit;

use App\Models\BankAccount;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BankAccountSuffixTest extends TestCase
{
    public function test_suffix_preserves_leading_zeroes_without_changing_encrypted_identity_or_serialization(): void
    {
        $a=new BankAccount(['account_number'=>'998877000123','account_hash'=>'private-identity','last_four'=>'0123']);
        $before=$a->getAttributes();$queries=0;DB::listen(function()use(&$queries){$queries++;});
        $this->assertSame('000123',$a->last_six);
        $this->assertSame('0123',$a->last_four);
        $this->assertSame($before,$a->getAttributes());
        $this->assertNotSame('998877000123',$before['account_number']);
        $this->assertArrayNotHasKey('account_number',$a->toArray());
        $this->assertArrayNotHasKey('account_hash',$a->toArray());
        $this->assertStringNotContainsString('998877000123',$a->toJson());
        $this->assertSame(0,$queries);
    }

    public function test_two_accounts_with_same_last_four_get_distinct_six_character_labels(): void
    {
        $a=new BankAccount(['account_number'=>'1111222525']);$b=new BankAccount(['account_number'=>'9999332525']);
        $this->assertSame('222525',$a->last_six);$this->assertSame('332525',$b->last_six);
        $this->assertNotSame($a->last_six,$b->last_six);
    }

    public function test_missing_or_invalid_ciphertext_never_fabricates_digits_or_exposes_source(): void
    {
        $a=new BankAccount(['last_four'=>'1234']);$this->assertSame('••••••',$a->last_six);
        $a->setRawAttributes(['account_number'=>'invalid-ciphertext','last_four'=>'1234']);
        $this->assertSame('••••••',$a->last_six);
        $this->assertStringNotContainsString('invalid-ciphertext',$a->toJson());
    }

    public function test_short_legacy_account_is_not_padded_with_invented_digits(): void
    {
        $a=new BankAccount(['account_number'=>'01234']);$this->assertSame('01234',$a->last_six);
    }
}
