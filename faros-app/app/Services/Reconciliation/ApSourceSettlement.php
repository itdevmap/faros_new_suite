<?php
namespace App\Services\Reconciliation;
/** AP uses the existing debit/credit policy, with standard native payment-date and global capacity checks. */
class ApSourceSettlement extends ApReconciliation {
 protected function paymentLinkDate(array $line,array $payment,?array $invoice=null):string{return app(ArApplicationDates::class)->date($line,$payment,$invoice);}
 protected function paymentCapacityInScope(array $line,array $invoices):bool{return isset($invoices[(string)($line['DocEntry']??'')]);}
 protected function validatePaymentTotal(array $payment,string $sum,string $currency,string $lc):void {
  if(in_array($payment['DocType']??null,['rAccount','rCustomer'],true)&&!empty($payment['PaymentInvoices']))throw new \DomainException('PAYMENT_DOC_TYPE_CONFLICT');
  if(($payment['Cancelled']??null)!=='tNO')return;
  $total=app(PaymentInstruments::class)->total($payment,$currency,$lc);
  if($total!==null&&\App\Support\Decimal::cmp($sum,$total)>0)throw new \DomainException('SETTLEMENT_PAYMENT_CAPACITY');
 }
}
