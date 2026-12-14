<?php
namespace Tests\Unit;

use App\Services\Reconciliation\DocumentEvidenceScope;
use PHPUnit\Framework\TestCase;

class DocumentEvidenceScopeTest extends TestCase
{
    public function test_account_payments_do_not_turn_gl_codes_into_partners_or_controls():void
    {
        foreach(['ar'=>'IncomingPayments','ap'=>'VendorPayments'] as $m=>$family) {
            $s=new DocumentEvidenceScope($m);$s->identify(['DocEntry'=>1,'DocType'=>'rAccount','CardCode'=>'EXPENSE','ControlAccount'=>'BANK_GL','TransNum'=>99],$family);
            $this->assertFalse($s->keepJournal(['JdtNum'=>99,'OriginalJournal'=>$m==='ar'?'ttReceipt':'ttVendorPayment','Original'=>1,'JournalEntryLines'=>[['AccountCode'=>'BANK_GL','ShortName'=>'EXPENSE']]]));
        }
    }
    public function test_control_manual_partner_and_native_keys_are_preserved_but_unrelated_journals_are_dropped():void
    {
        $s=new DocumentEvidenceScope('ar');$s->identify(['DocEntry'=>1,'TransNum'=>9,'ControlAccount'=>'AR_GL','CardCode'=>'CUSTOMER'],'Invoices');$s->identify(['DocEntry'=>7,'DocType'=>'rCustomer','CardCode'=>'CUSTOMER'],'IncomingPayments');
        foreach([['JdtNum'=>9],['OriginalJournal'=>'ttReceipt','Original'=>7],['JournalEntryLines'=>[['AccountCode'=>'AR_GL']]],['JournalEntryLines'=>[['AccountCode'=>'OTHER','ShortName'=>'CUSTOMER']]]] as $journal) { $this->assertTrue($s->keepJournal($journal+['JournalEntryLines'=>[['AccountCode'=>'OTHER','ShortName'=>'OTHER']]])); }
        $this->assertFalse($s->keepJournal(['OriginalJournal'=>'ttReceipt','Original'=>999,'JournalEntryLines'=>[['AccountCode'=>'OTHER','ShortName'=>'OTHER']]]));
    }
    public function test_unknown_journal_shape_is_not_discarded_as_irrelevant():void
    {
        $s=new DocumentEvidenceScope('ap');foreach([[],['JournalEntryLines'=>[]],['JournalEntryLines'=>['bad']],['JournalEntryLines'=>[['Credit'=>'1']]]] as $j) { $this->assertTrue($s->keepJournal($j)); }
    }
    public function test_refund_role_is_not_inferred_from_payment_direction():void
    {
        $s=new DocumentEvidenceScope('ar');$s->identify(['DocEntry'=>1,'DocType'=>'rSupplier','CardCode'=>'VENDOR'],'IncomingPayments');$this->assertFalse($s->keepJournal(['OriginalJournal'=>'ttReceipt','Original'=>1,'JournalEntryLines'=>[['AccountCode'=>'OTHER','ShortName'=>'VENDOR']]]));
        $s=new DocumentEvidenceScope('ap');$s->identify(['DocEntry'=>1,'DocType'=>'rCustomer','CardCode'=>'CUSTOMER'],'VendorPayments');$this->assertFalse($s->keepJournal(['OriginalJournal'=>'ttVendorPayment','Original'=>1,'JournalEntryLines'=>[['AccountCode'=>'OTHER','ShortName'=>'CUSTOMER']]]));
    }
}
