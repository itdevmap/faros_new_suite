"""Task-owned baseline and AP-specific orchestration, reusing shared financial algorithms."""
from pathlib import Path
import hashlib,json,zipfile,re
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/ap-parity/2026-11-22'
OUT.mkdir(parents=True,exist_ok=True)
if (OUT/'before-manifest.json').exists():raise SystemExit('Baseline already exists; preserve newer work')
files=[]
for folder in ['faros-app/app','faros-app/config','faros-app/routes','faros-app/resources','faros-app/tests','faros-app/database/migrations']:
 files.extend(p for p in (ROOT/folder).rglob('*') if p.is_file())
files.extend(ROOT/p for p in ['00_START_HERE/README.md','docs/CODEX_READ_FIRST.md','docs/CURRENT_PHASE.md','docs/DECISION_LOG.md','docs/HANDOVER_LOG.md','docs/testing/FAROS_UAT_CHECKLIST.json'])
manifest={str(p.relative_to(ROOT)).replace('\\','/'):hashlib.sha256(p.read_bytes()).hexdigest() for p in files}
(OUT/'before-manifest.json').write_text(json.dumps(manifest,indent=2),encoding='utf8')
with zipfile.ZipFile(OUT/'source-before.zip','w',zipfile.ZIP_DEFLATED) as z:
 for p in files:z.write(p,p.relative_to(ROOT))
def write(path,text):
 p=ROOT/path
 if p.exists():raise RuntimeError('New file collision: '+path)
 p.parent.mkdir(parents=True,exist_ok=True);p.write_text(text,encoding='utf8',newline='\n')
def ap(text):
 # Preserve shared mathematical implementations; only source orchestration is AP-specific.
 for src,dst in [('ArAnalysis','ApAnalysis'),('ArDocument','ApDocument'),('ArAllocation','ApAllocation'),('ArException','ApException'),('ArWorkspace','ApWorkspace'),('ArAutomation','ApAutomation'),('ArSourceGraph','ApSourceGraph'),('ArReadiness','ApReadiness'),('ArRecommendations','ApRecommendations'),('ArProposals','ApProposals'),('ArReportComparison','ApReportComparison'),('ArReceiptPlanning','ApPaymentPlanning'),('AnalyzeReceivables','AnalyzePayables'),('ArReconciliation','ApSourceSettlement')]:text=text.replace(src,dst)
 text=text.replace('ArAnalysisRun','ApAnalysisRun')
 text=text.replace('ar_analysis','ap_analysis').replace('ar_document','ap_document').replace('ar_allocation','ap_allocation').replace('ar_exception','ap_exception').replace('ar_claim','ap_claim').replace('ar_task','ap_task').replace('ar_run','ap_run').replace('ar_doc','ap_doc')
 text=text.replace("'ar'","'ap'").replace('ar.','ap.').replace('ar_','ap_').replace('AR_','AP_').replace('ar-','ap-').replace('/ar/','/ap/').replace('AR ','AP ').replace(' AR',' AP')
 text=text.replace('IncomingPayments','VendorPayments').replace('Incoming Payment','Outgoing Payment').replace('incoming payment','outgoing payment').replace('Incoming Payments','Outgoing Payments')
 text=text.replace("'Invoices'","'PurchaseInvoices'").replace("'CreditNotes'","'PurchaseCreditNotes'").replace("'DownPayments'","'PurchaseDownPayments'")
 text=text.replace("'13'","'18'").replace("'203'","'204'").replace('it_Invoice','it_PurchaseInvoice').replace('it_DownPayment','it_PurchaseDownPayment').replace('ttReceipt','ttVendorPayment')
 text=text.replace('ObjectType 13','ObjectType 18').replace('BaseType 13','BaseType 18').replace('SrcObjTyp 13','SrcObjTyp 18').replace('ObjectType 203','ObjectType 204')
 text=text.replace('rSupplier','__OTHER_BP__').replace('rCustomer','rSupplier').replace('__OTHER_BP__','rCustomer')
 text=text.replace('excludedSupplierPayments','excludedCustomerPayments').replace('excluded_supplier_payments','excluded_customer_payments')
 text=text.replace('customer','supplier').replace('Customer','Supplier').replace('Customers','Suppliers').replace('piutang','utang').replace('Piutang','Utang').replace('penerimaan','pembayaran').replace('Penerimaan','Pembayaran').replace('diterima','dibayarkan').replace('terima','bayar')
 # CSS, JS and established DOM hooks intentionally share the current AR component system.
 text=text.replace('class="ap-', 'class="ar-')
 return text
for name in ['Analysis','Workspace','Automation','SourceGraph','Readiness','Proposals','Exceptions','ReportComparison']:
 p=f'faros-app/app/Services/Reconciliation/Ar{name}.php';text=ap((ROOT/p).read_text(encoding='utf8'))
 if name=='Analysis':
  text=text.replace("$credit=D::sub($credit,app(ApSourceSettlement::class)->lineSigned", "$credit=D::add($credit,app(ApSourceSettlement::class)->lineSigned")
  # Reuse AR's native invoice-portfolio calculation; it has no AR debit/credit assumptions.
  text=text.replace("'ApPortfolio.php'","'ArPortfolio.php'").replace("'ApSourceSettlement.php'","'ApSourceSettlement.php'").replace("'ApApplicationDates.php'","'ArApplicationDates.php'")
  text=text.replace("'ApRecommendations.php'","'ApRecommendations.php'")
 if name=='Workspace':text=text.replace('app(ArPortfolioView::class)->join($base,$portfolioIndex)',"app(ArPortfolioView::class)->join($base,$portfolioIndex,'ap_document_results')")
 write(p.replace('/Ar','/Ap'),text)
for name in ['AnalysisRun','DocumentResult','AllocationClaim','ExceptionTask']:
 p=f'faros-app/app/Models/Ar{name}.php';write(p.replace('/Ar','/Ap'),ap((ROOT/p).read_text(encoding='utf8')))
write('faros-app/app/Jobs/AnalyzePayables.php',ap((ROOT/'faros-app/app/Jobs/AnalyzeReceivables.php').read_text(encoding='utf8')))
text=ap((ROOT/'faros-app/app/Http/Controllers/ArWorkspaceController.php').read_text(encoding='utf8'))
text=text.replace('SapArCollector','SapApCollector').replace('arEnhanced','apEnhanced')
write('faros-app/app/Http/Controllers/ApWorkspaceController.php',text)
# New views share existing classes/IDs/data attributes verbatim, while content/routes/source families change.
for p in (ROOT/'faros-app/resources/views/workspace/pages').glob('ar-*.blade.php'):
 text=ap(p.read_text(encoding='utf8'))
 # Restore ALL shared presentation selectors: CSS and JS are reused, not copied.
 text=re.sub(r'\bap-([a-z][a-z0-9-]*)',r'ar-\1',text)
 # Restore only include/view paths to new AP files after selector restoration.
 text=text.replace('workspace.pages.ar-','workspace.pages.ap-')
 text=text.replace('data-ap-','data-ar-')
 write(str(p.relative_to(ROOT)).replace('/ar-','/ap-').replace('\\ar-','\\ap-'),text)
schema=ap((ROOT/'faros-app/database/migrations/2026_11_19_000026_create_ar_workspace_tables.php').read_text(encoding='utf8'))
schema=schema.replace("$t->index(['ap_analysis_run_id','posting_date'],'ap_doc_date');", "$t->index(['ap_analysis_run_id','posting_date'],'ap_doc_date');$t->index(['ap_analysis_run_id','id'],'ap_doc_run_scan');")
write('faros-app/database/migrations/2026_11_22_000002_create_ap_workspace_tables.php',schema)
# Monetary algorithms remain shared and are explicitly included in AP code provenance.
write('faros-app/app/Services/Reconciliation/ApRecommendations.php', '''<?php
namespace App\\Services\\Reconciliation;
/** Shared validated ranking with AP vocabulary; scores are rule points, never probability. */
class ApRecommendations extends ArRecommendations {
 public function candidates(array $invoice,array $payments,string $cutoff):array {
  $rows=parent::candidates($invoice,$payments,$cutoff);
  foreach($rows as &$row){foreach(['type','reason'] as $field)$row[$field]=strtr($row[$field],['Incoming'=>'Outgoing','incoming'=>'outgoing','customer'=>'supplier','dana belum dialokasikan'=>'pembayaran belum dialokasikan']);}unset($row);return $rows;
 }
}
''')
write('faros-app/app/Services/Reconciliation/ApSourceSettlement.php','''<?php
namespace App\\Services\\Reconciliation;
/** AP uses the existing debit/credit policy, with standard native payment-date and global capacity checks. */
class ApSourceSettlement extends ApReconciliation {
 protected function paymentLinkDate(array $line,array $payment,?array $invoice=null):string{return app(ArApplicationDates::class)->date($line,$payment,$invoice);}
 protected function paymentCapacityInScope(array $line,array $invoices):bool{return isset($invoices[(string)($line['DocEntry']??'')]);}
 protected function validatePaymentTotal(array $payment,string $sum,string $currency,string $lc):void {
  if(in_array($payment['DocType']??null,['rAccount','rCustomer'],true)&&!empty($payment['PaymentInvoices']))throw new \\DomainException('PAYMENT_DOC_TYPE_CONFLICT');
  if(($payment['Cancelled']??null)!=='tNO')return;
  $total=app(PaymentInstruments::class)->total($payment,$currency,$lc);
  if($total!==null&&\\App\\Support\\Decimal::cmp($sum,$total)>0)throw new \\DomainException('SETTLEMENT_PAYMENT_CAPACITY');
 }
}
''')
text=ap((ROOT/'faros-app/app/Services/Reconciliation/ArReceiptPlanning.php').read_text(encoding='utf8')).replace('assertFutureReceipt','assertFuturePayment').replace('CASH_PLAN_AP_RECEIPT_ALREADY_RECEIVED','CASH_PLAN_AP_PAYMENT_ALREADY_PAID')
write('faros-app/app/Services/Reconciliation/ApPaymentPlanning.php',text)
print(json.dumps({'baseline_files':len(manifest),'new_ap_files':len(list((ROOT/'faros-app/resources/views/workspace/pages').glob('ap-*.blade.php')))}))
