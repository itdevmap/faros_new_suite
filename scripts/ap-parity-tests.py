from pathlib import Path
import ast,json,subprocess
R=Path(__file__).resolve().parent.parent
tree=ast.parse((R/'scripts/ap-parity-prepare.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,ast.FunctionDef) and n.name=='ap'],type_ignores=[]),'<ap-source-profile>','exec'),globals())
fixture='''<?php
namespace Tests\\Support;
/** Mirror the synthetic AR economic fixture, including both journal sides, into the AP policy. */
trait ApParityFixture {
 use ArFixture;
 private function mirrorAp(array $o):array {
  $pairs=['Invoices'=>'PurchaseInvoices','IncomingPayments'=>'VendorPayments','CreditNotes'=>'PurchaseCreditNotes','DownPayments'=>'PurchaseDownPayments','it_Invoice'=>'it_PurchaseInvoice','it_DownPayment'=>'it_PurchaseDownPayment','ttARInvoice'=>'ttAPInvoice','ttReceipt'=>'ttVendorPayment','ttARCredItnote'=>'ttAPCreditNote','AR_GL'=>'AP_GL','TEST_CUSTOMER'=>'TEST_VENDOR','rCustomer'=>'rSupplier'];
  $map=[];foreach($pairs as $a=>$b){$map['"'.$a.'"']='"'.$b.'"';$map['"'.$b.'"']='"'.$a.'"';}
  $o=json_decode(strtr(json_encode($o,JSON_THROW_ON_ERROR),$map),true,512,JSON_THROW_ON_ERROR);
  foreach($o['JournalEntries']??[] as &$j)foreach($j['JournalEntryLines']??[] as &$line){foreach([['Debit','Credit'],['FCDebit','FCCredit']] as [$d,$c]){if(array_key_exists($d,$line)||array_key_exists($c,$line)){[$line[$d],$line[$c]]=[$line[$c]??'0',$line[$d]??'0'];}}}unset($line,$j);
  return $o;
 }
 protected function apParityObjects():array{return $this->mirrorAp($this->arObjects());}
 protected function apParityPartial(array $o,string $amount='100000'):array{return $this->mirrorAp($this->partialAr($this->mirrorAp($o),$amount));}
 protected function apParityUnresolved(array $o):array{return $this->mirrorAp($this->unresolvedAr($this->mirrorAp($o)));}
 protected function apParityCredit(array $o):array{return $this->mirrorAp($this->creditAr($this->mirrorAp($o)));}
}
'''
(R/'faros-app/tests/Support/ApParityFixture.php').write_text(fixture,encoding='utf8')
for name in ['WorkspaceV2','SourceAutomation','PortfolioWorkspace','UiParity','SourceCoverage']:
 src=R/f'faros-app/tests/Feature/Ar{name}Test.php'
 text=ap(src.read_text(encoding='utf8')).replace('Ar'+name+'Test','Ap'+name+'Test').replace('ArFixture','ApParityFixture').replace('arObjects','apParityObjects').replace('partialAr','apParityPartial').replace('unresolvedAr','apParityUnresolved').replace('creditAr','apParityCredit')
 text=text.replace('/workspace/ar','/workspace/ap').replace('SapArCollector','SapApCollector').replace('->arSelection','->apSelection')
 # This is the same bounded transport; error names are retained for backward compatibility.
 text=text.replace('SAP_AP_SELECTION','SAP_AR_SELECTION').replace('SAP_AP_COVERAGE_INVALID','SAP_AR_COVERAGE_INVALID')
 text=text.replace('ArReceiptPlanning','ApPaymentPlanning').replace('assertFutureReceipt','assertFuturePayment').replace('CASH_PLAN_AP_RECEIPT_ALREADY_RECEIVED','CASH_PLAN_AP_PAYMENT_ALREADY_PAID')
 text=text.replace("'ttARInvoice'","'ttAPInvoice'").replace("'ttARCredItnote'","'ttAPCreditNote'")
 text=text.replace('WRONG_CUSTOMER','WRONG_SUPPLIER').replace('arEnhanced','apEnhanced')
 text=text.replace("'rSupplier'","'__BP__'").replace("'rCustomer'","'rSupplier'").replace("'__BP__'","'rCustomer'")
 text=text.replace('excluded_supplier_payments','excluded_customer_payments')
 # Explicit synthetic journal edits must reverse debit/credit just like the fixture.
 text=text.replace("['Debit']","['__DEBIT__']").replace("['Credit']","['Debit']").replace("['__DEBIT__']","['Credit']")
 text=text.replace("'Debit'=>","'__DEBIT__'=>").replace("'Credit'=>","'Debit'=>").replace("'__DEBIT__'=>","'Credit'=>")
 (R/f'faros-app/tests/Feature/Ap{name}Test.php').write_text(text,encoding='utf8',newline='\n')
# Scope-limited PHP syntax check of all changed/new runtime and tests.
before=json.loads((R/'docs/evidence/ap-parity/2026-11-22/before-manifest.json').read_text(encoding='utf8'))
import hashlib
errors=[];count=0
for top in ['app','routes','config','database/migrations','tests']:
 for p in (R/'faros-app'/top).rglob('*.php'):
  rel=p.relative_to(R).as_posix()
  if before.get(rel)==hashlib.sha256(p.read_bytes()).hexdigest():continue
  count+=1;r=subprocess.run(['php','-l',str(p)],capture_output=True,text=True)
  if r.returncode:errors.append({'file':rel,'error':r.stdout+r.stderr})
print(json.dumps({'linted':count,'errors':errors}))
