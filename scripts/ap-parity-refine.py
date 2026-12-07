from pathlib import Path
R=Path(__file__).resolve().parent.parent
for folder in ['faros-app/app/Services/Reconciliation','faros-app/resources/views/workspace/pages']:
 for p in (R/folder).glob('Ap*.php' if '/app/' in folder else 'ap-*.blade.php'):
  s=p.read_text(encoding='utf8').replace('WRONG_CUSTOMER','WRONG_SUPPLIER').replace('sidebap','sidebar').replace('dibayap.','dibayar.').replace('invoice/bank belum','invoice/bank belum')
  p.write_text(s,encoding='utf8',newline='\n')
p=R/'faros-app/tests/Feature/ApSourceCoverageTest.php';s=p.read_text(encoding='utf8').replace("database_path('migrations/2026_11_22_000001_add_ap_source_coverage_mode.php')","database_path('migrations/2026_11_22_000002_create_ap_workspace_tables.php')").replace('catch(\\DomainException $e)', 'catch(\\RuntimeException $e)').replace("'AP_COVERAGE_HISTORY_MUST_BE_RETAINED'","'AP source history retained; forward repair only.'")
p.write_text(s,encoding='utf8',newline='\n')
# Source IR fixtures retain exact AP object identities, not AR invoice13/payment24.
p=R/'faros-app/tests/Support/ApParityFixture.php';s=p.read_text(encoding='utf8');s=s.replace(" protected function apParityObjects()", " protected function apParityIr(int $id,string $amount='100000',string $type='46',int $source=20,int $journal=2,int $line=1):array{\n  $ir=$this->arIr($id,$amount,$type,$source,$journal,$line);foreach($ir['InternalReconciliationRows'] as &$r){if($r['SrcObjTyp']==='13'){$r['SrcObjTyp']='18';$r['CreditOrDebit']='codCredit';}else{$r['CreditOrDebit']='codDebit';}$r['ShortName']='TEST_VENDOR';}unset($r);return $ir;\n }\n protected function apParityObjects()")
p.write_text(s,encoding='utf8',newline='\n')
p=R/'faros-app/tests/Feature/ApSourceAutomationTest.php';s=p.read_text(encoding='utf8').replace('->arIr(', '->apParityIr(').replace("'14',30", "'19',30").replace("'TEST_CUSTOMER'","'TEST_VENDOR'")
p.write_text(s,encoding='utf8',newline='\n')
print('AP refinements completed')
