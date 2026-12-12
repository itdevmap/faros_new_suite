<?php
namespace Tests\Support;
/** Mirror the synthetic AR economic fixture, including both journal sides, into the AP policy. */
trait ApParityFixture {
 use ArFixture;
 private function mirrorAp(array $o):array {
  $pairs=['Invoices'=>'PurchaseInvoices','IncomingPayments'=>'VendorPayments','CreditNotes'=>'PurchaseCreditNotes','DownPayments'=>'PurchaseDownPayments','it_Invoice'=>'it_PurchaseInvoice','it_DownPayment'=>'it_PurchaseDownPayment','ttARInvoice'=>'ttAPInvoice','ttReceipt'=>'ttVendorPayment','ttARCredItnote'=>'ttAPCreditNote','ttDownPayment'=>'ttPurchaseDownPayment','AR_GL'=>'AP_GL','TEST_CUSTOMER'=>'TEST_VENDOR','rCustomer'=>'rSupplier'];
  $map=[];foreach($pairs as $a=>$b){$map['"'.$a.'"']='"'.$b.'"';$map['"'.$b.'"']='"'.$a.'"';}
  $o=json_decode(strtr(json_encode($o,JSON_THROW_ON_ERROR),$map),true,512,JSON_THROW_ON_ERROR);
  foreach(['Invoices','PurchaseInvoices','CreditNotes','PurchaseCreditNotes','DownPayments','PurchaseDownPayments'] as $family){if(!isset($o[$family]))continue;foreach($o[$family] as &$document){if(!isset($document['DocumentLines']))continue;foreach($document['DocumentLines'] as &$row){$type=(string)($row['BaseType']??'');if(in_array($type,['13','18','203','204'],true))$row['BaseType']=['13'=>18,'18'=>13,'203'=>204,'204'=>203][$type];}unset($row);}unset($document);}
  foreach($o['JournalEntries'] as &$j)foreach($j['JournalEntryLines'] as &$line){foreach([['Debit','Credit'],['FCDebit','FCCredit']] as [$d,$c]){if(array_key_exists($d,$line)||array_key_exists($c,$line)){[$line[$d],$line[$c]]=[$line[$c]??'0',$line[$d]??'0'];}}}unset($line,$j);
  return $o;
 }
 protected function apParityIr(int $id,string $amount='100000',string $type='46',int $source=20,int $journal=2,int $line=1):array{
  $ir=$this->arIr($id,$amount,$type,$source,$journal,$line);foreach($ir['InternalReconciliationRows'] as &$r){if($r['SrcObjTyp']==='13'){$r['SrcObjTyp']='18';$r['CreditOrDebit']='codCredit';}else{$r['CreditOrDebit']='codDebit';}$r['ShortName']='TEST_VENDOR';}unset($r);return $ir;
 }
 protected function apParityObjects():array{return $this->mirrorAp($this->arObjects());}
 protected function apParityPartial(array $o,string $amount='100000'):array{return $this->mirrorAp($this->partialAr($this->mirrorAp($o),$amount));}
 protected function apParityUnresolved(array $o):array{return $this->mirrorAp($this->unresolvedAr($this->mirrorAp($o)));}
 protected function apParityCredit(array $o):array{return $this->mirrorAp($this->creditAr($this->mirrorAp($o)));}
}
