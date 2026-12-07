from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
def edit(path,old,new):
 p=ROOT/path;s=p.read_text(encoding='utf8')
 if old not in s:raise RuntimeError('Expected source changed: '+path+' '+old[:60])
 p.write_text(s.replace(old,new),encoding='utf8',newline='\n')
# Correct source enums independently of presentation vocabulary.
p='faros-app/app/Services/Reconciliation/ApAnalysis.php'
edit(p,"($p['DocType']??null)==='rSupplier'","($p['DocType']??null)==='rCustomer'")
edit(p,'excludedSupplierPayments','excludedCustomerPayments');edit(p,'excluded_supplier_payments','excluded_customer_payments')
edit(p,"'ApRecommendations.php'","'ApRecommendations.php','ArRecommendations.php','ApReconciliation.php'")
for p in (ROOT/'faros-app/resources/views/workspace/pages').glob('ap-*.blade.php'):
 s=p.read_text(encoding='utf8').replace('sidebap-','sidebar-').replace('dibayap.','dibayar.').replace('data-canonical-page="ar"','data-canonical-page="ap"').replace('pembayaran masuk','pembayaran keluar')
 s=s.replace('excluded_supplier_payments','excluded_customer_payments').replace('pembayaran bertipe supplier dikeluarkan','pembayaran bertipe customer dikeluarkan')
 p.write_text(s,encoding='utf8',newline='\n')
edit('faros-app/app/Http/Controllers/ApWorkspaceController.php',"'apEnhanced'=>true","'apEnhanced'=>true,'arEnhanced'=>true")
edit('faros-app/app/Services/Reconciliation/ApRecommendations.php',"foreach($rows as &$row){", "foreach($rows as &$row){foreach(['components','gates'] as $group){if(array_key_exists('customer',$row[$group])){$row[$group]['supplier']=$row[$group]['customer'];unset($row[$group]['customer']);}}")
edit('faros-app/app/Services/Reconciliation/ArPortfolioView.php','public function join($query,array $index):void',"public function join($query,array $index,string $documentTable='ar_document_results'):void")
edit('faros-app/app/Services/Reconciliation/ArPortfolioView.php',"$rows=[];foreach($index", "if(!in_array($documentTable,['ar_document_results','ap_document_results'],true))throw new \\DomainException('DOCUMENT_PORTFOLIO_TABLE');\n        $rows=[];foreach($index")
edit('faros-app/app/Services/Reconciliation/ArPortfolioView.php',"'ar_document_results.id'","$documentTable.'.id'")
edit('faros-app/config/v2.php',"return [", "return [\n    'ap_workspace' => env('FAROS_AP_WORKSPACE', env('APP_ENV') === 'local'),")
edit('faros-app/app/Services/Reconciliation/ApWorkspace.php',"'Laporan AP'];","'Laporan AP','Pembayaran Holding'];")
edit('faros-app/app/Services/Reconciliation/ApWorkspace.php',"public const ALIASES=[","public const ALIASES=['Outgoing'=>'Outgoing Payments','Pembayaran'=>'Outgoing Payments',")
p='faros-app/app/Http/Controllers/WorkspaceController.php'
needle="        if ($module === 'administration' && is_string($tab)) {"
edit(p,needle,"        if($module==='ap'&&config('v2.ap_workspace')&&($request->query('mode')==='operational'||app()->environment('production'))){\n            $definition['tabs']=\\App\\Services\\Reconciliation\\ApWorkspace::TABS;\n            $tab=\\App\\Services\\Reconciliation\\ApWorkspace::ALIASES[$request->query('tab','Dashboard AP')]??$request->query('tab','Dashboard AP');\n        }\n"+needle)
needle="        if (in_array($module, ['ar', 'ap'], true) && ($mode === 'operational' || app()->environment('production'))) {"
edit(p,needle,"        if($module==='ap'&&config('v2.ap_workspace')&&($mode==='operational'||app()->environment('production'))&&$tab!=='Pembayaran Holding'&&!$request->filled('holding_case_id')){return app(ApWorkspaceController::class)->page($request,$definition,$tab);}\n"+needle)
# All endpoints retain normal auth/CSRF/global source-revision middleware.
p='faros-app/routes/web.php';s=(ROOT/p).read_text(encoding='utf8');lines=[line for line in s.splitlines() if 'ArWorkspaceController::class' in line]
aplines='\n'.join(line.replace('/ar/','/ap/').replace('ArWorkspaceController','ApWorkspaceController').replace("'ar.","'ap.") for line in lines)
edit(p,lines[-1],lines[-1]+'\n'+aplines)
# AP claims follow original approval and final snapshot flow; no SAP settlement creation.
p='faros-app/app/Services/Reconciliation/ReconciliationWorkflow.php';s=(ROOT/p).read_text(encoding='utf8')
for line in list(s.splitlines()):
 if "if(($c->payload['kind']??null)==='ar_allocation')" in line:
  s=s.replace(line,line+'\n'+line.replace("'ar_allocation'","'ap_allocation'").replace('ArProposals','ApProposals'))
needle="        if($c->module==='ar'&&($p['kind']??null)==='ar_allocation'){"
start=s.index(needle);end=s.index('\n        }',start)+len('\n        }');block=s[start:end]
s=s[:end]+'\n'+block.replace("'ar'","'ap'").replace("'ar_allocation'","'ap_allocation'").replace('ArProposals','ApProposals')+s[end:]
(ROOT/p).write_text(s,encoding='utf8',newline='\n')
edit('faros-app/app/Services/WorkingCapital/CashEvidence.php',"if($line['module']==='ar'&&$a->sap_data_source_id!==null){app(\\App\\Services\\Reconciliation\\ArReceiptPlanning::class)->assertFutureReceipt($a->sap_data_source_id,$line['invoice_key'],$a->currency_code);}","if($line['module']==='ar'&&$a->sap_data_source_id!==null){app(\\App\\Services\\Reconciliation\\ArReceiptPlanning::class)->assertFutureReceipt($a->sap_data_source_id,$line['invoice_key'],$a->currency_code);}\n        if($line['module']==='ap'&&$a->sap_data_source_id!==null){app(\\App\\Services\\Reconciliation\\ApPaymentPlanning::class)->assertFuturePayment($a->sap_data_source_id,$line['invoice_key'],$a->currency_code);}")
# Bounded native selection shares the original transport/validation with an explicit AP whitelist.
p='faros-app/app/Services/Sap/SapClient.php'
needle="        $map = config('sap.objects')[$object] ?? throw new DomainException('SAP_OBJECT_NOT_ALLOWED');\n        if (!in_array($object,['Invoices','CreditNotes','DownPayments','JournalEntries'],true)) throw new DomainException('SAP_AR_SELECTION_INVALID');"
replacement="        yield from $this->documentSelection($source,$object,$end,$selection,$ids,['Invoices','CreditNotes','DownPayments','JournalEntries']);\n    }\n\n    public function apSelection(SapDataSource $source,string $object,string $end,string $selection,array $ids=[]): \\Generator\n    {\n        yield from $this->documentSelection($source,$object,$end,$selection,$ids,['PurchaseInvoices','PurchaseCreditNotes','PurchaseDownPayments','JournalEntries']);\n    }\n\n    private function documentSelection(SapDataSource $source,string $object,string $end,string $selection,array $ids,array $allowed): \\Generator\n    {\n        $map = config('sap.objects')[$object] ?? throw new DomainException('SAP_OBJECT_NOT_ALLOWED');\n        if (!in_array($object,$allowed,true)) throw new DomainException('SAP_AR_SELECTION_INVALID');"
edit(p,needle,replacement)
# AP source refresh also preserves the existing AR extended population in the shared source picker.
s=(ROOT/'faros-app/app/Services/Sap/SapArCollector.php').read_text(encoding='utf8').replace('SapArCollector','SapApCollector').replace('ar_open_items','ap_open_items')
s=s.replace("'PurchaseCreditNotes','PurchaseInvoices'","'PurchaseCreditNotes','PurchaseDownPayments','PurchaseInvoices'")
s=s.replace("$targets=['Invoices'=>[],'DownPayments'=>[],'JournalEntries'=>[]]","$targets=['Invoices'=>[],'DownPayments'=>[],'PurchaseInvoices'=>[],'PurchaseDownPayments'=>[],'JournalEntries'=>[]]")
s=s.replace("['Invoices','CreditNotes','DownPayments'],true)","['Invoices','CreditNotes','DownPayments','PurchaseInvoices','PurchaseCreditNotes','PurchaseDownPayments','IncomingPayments','VendorPayments'],true)")
needle="            if($object==='CreditNotes')"
index=s.index(needle)
s=s[:index]+"            if($object==='VendorPayments')foreach($row['PaymentInvoices']??[] as $line){$type=(string)($line['InvoiceType']??'');$family=in_array($type,['18','it_PurchaseInvoice'],true)?'PurchaseInvoices':(in_array($type,['204','it_PurchaseDownPayment'],true)?'PurchaseDownPayments':null);if($family&&isset($line['DocEntry']))$targets[$family][(string)$line['DocEntry']]=true;}\n            if($object==='PurchaseCreditNotes')foreach($row['DocumentLines']??[] as $line)if((string)($line['BaseType']??'')==='18'&&isset($line['BaseEntry']))$targets['PurchaseInvoices'][(string)$line['BaseEntry']]=true;\n            if($object==='PurchaseInvoices')foreach($row['DownPaymentsToDraw']??[] as $line)if(isset($line['DocEntry']))$targets['PurchaseDownPayments'][(string)$line['DocEntry']]=true;\n"+s[index:]
s=s.replace("foreach(['Invoices','CreditNotes','DownPayments'] as $object)$consume($object,$client->arSelection($source,$object,$run->period_end,'open'));", "foreach(['Invoices','CreditNotes','DownPayments','PurchaseInvoices','PurchaseCreditNotes','PurchaseDownPayments'] as $object){$method=str_starts_with($object,'Purchase')?'apSelection':'arSelection';$consume($object,$client->$method($source,$object,$run->period_end,'open'));}")
s=s.replace("foreach(['Invoices','DownPayments','JournalEntries'] as $object)","foreach(['Invoices','DownPayments','PurchaseInvoices','PurchaseDownPayments','JournalEntries'] as $object)")
s=s.replace("foreach(array_chunk($ids,20) as $chunk)$consume($object,$client->arSelection($source,$object,$run->period_end,'identity',$chunk));", "foreach(array_chunk($ids,20) as $chunk){$method=str_starts_with($object,'Purchase')?'apSelection':'arSelection';$consume($object,$client->$method($source,$object,$run->period_end,'identity',$chunk));}")
s=s.replace("'open_collections_complete'=>['Invoices','CreditNotes','DownPayments']","'open_collections_complete'=>['Invoices','CreditNotes','DownPayments','PurchaseInvoices','PurchaseCreditNotes','PurchaseDownPayments']").replace('customer-ledger','customer/supplier-ledger')
(ROOT/'faros-app/app/Services/Sap/SapApCollector.php').write_text(s,encoding='utf8',newline='\n')
p='faros-app/app/Services/Sap/SapSync.php'
edit(p,"['period','ar_open_items']","['period','ar_open_items','ap_open_items']")
needle="        $data['reconciliation_ids'] = array_map('intval', $data['reconciliation_ids'] ?? []);"
edit(p,needle,"        if($mode==='ap_open_items'){\n            app(AccessControl::class)->authorize($actor,'ap.reconcile',$s->company_id);\n            if(!config('v2.ap_workspace'))throw new DomainException('SAP_AP_COVERAGE_INVALID');\n            $data['objects']=SapApCollector::OBJECTS;$data['requested_start']=$data['period_start'];$data['period_start']='1900-01-01';\n        }\n"+needle)
needle="            if($data['coverage_mode']==='ar_open_items')app(AccessControl::class)->lockForMutation($actor,'ar.reconcile',$companyId);"
edit(p,needle,needle+"\n            if($data['coverage_mode']==='ap_open_items')app(AccessControl::class)->lockForMutation($actor,'ap.reconcile',$companyId);")
needle="                if($run->coverage_mode==='ar_open_items')return app(SapArCollector::class)->collect($client,$s,$run,$buffer);"
edit(p,needle,needle+"\n                if($run->coverage_mode==='ap_open_items')return app(SapApCollector::class)->collect($client,$s,$run,$buffer);")
needle="                    try { app(\\App\\Services\\Reconciliation\\ArAutomation::class)->afterSync($actor, $snapshot); }"
edit(p,needle,"                    try { app(\\App\\Services\\Reconciliation\\ApAutomation::class)->afterSync($actor, $snapshot); }\n                    catch (\\Throwable) { app(AuditTrailService::class)->append('ap','ap.automation_deferred','sap_snapshot',$snapshot->id,$actor->id,$snapshot->company_id,after:['reason_code'=>'AP_AUTOMATION_DEFERRED']); }\n"+needle)
edit(p,"if($run->coverage_mode!=='ar_open_items')throw new DomainException('SAP_AR_COVERAGE_INVALID');\n        app(AccessControl::class)->authorize($actor,'ar.reconcile',$run->company_id);", "if(!in_array($run->coverage_mode,['ar_open_items','ap_open_items'],true))throw new DomainException('SAP_AR_COVERAGE_INVALID');\n        app(AccessControl::class)->authorize($actor,$run->coverage_mode==='ap_open_items'?'ap.reconcile':'ar.reconcile',$run->company_id);")
edit('faros-app/app/Services/Reconciliation/SapActivityWindow.php',"($e['coverage']['mode']??null)!=='ar_open_items'", "!in_array($e['coverage']['mode']??null,['ar_open_items','ap_open_items'],true)")
print('AP integration completed')
