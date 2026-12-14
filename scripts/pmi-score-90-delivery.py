"""Verify owned deltas and scoped evidence; no business mutations."""
from pathlib import Path
import difflib,hashlib,json,subprocess,xml.etree.ElementTree as ET
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/evidence/pmi-score-90/2026-12-13'
owned=['faros-app/app/Services/Reconciliation/BankConfidenceSelection.php','faros-app/app/Services/Reconciliation/SmartBankMatching.php','faros-app/app/Services/Reconciliation/ReconciliationTasks.php','faros-app/app/Support/OperationMessage.php','faros-app/resources/views/workspace/pages/bank-workbench.blade.php','faros-app/resources/views/workspace/pages/bank-matching-v2.blade.php','faros-app/config/v2.php','faros-app/.env.example','faros-app/tests/Unit/BankConfidenceSelectionTest.php','faros-app/tests/Feature/SmartBankMatchingV2Test.php']
files={};patch=[]
for name in owned:
 current=ROOT/name;pre=OUT/'preimages'/name.replace('/','__')
 before=pre.read_text(encoding='utf8') if pre.exists() else ''
 files[name]={'before_sha256':hashlib.sha256(pre.read_bytes()).hexdigest() if pre.exists() else None,'after_sha256':hashlib.sha256(current.read_bytes()).hexdigest()}
 patch.extend(difflib.unified_diff(before.splitlines(keepends=True),current.read_text(encoding='utf8').splitlines(keepends=True),fromfile='a/'+name if pre.exists() else '/dev/null',tofile='b/'+name))
(OUT/'owned.patch').write_text(''.join(patch),encoding='utf8',newline='\n')
reverse=subprocess.run(['git','apply','--reverse','--check',str(OUT/'owned.patch')],cwd=ROOT,capture_output=True,text=True)
assert reverse.returncode==0,reverse.stderr
for name in ['BankMatchingAutomation.php','BankCandidateGraph.php']:
 assert (ROOT/'faros-app/app/Services/Reconciliation'/name).read_bytes()==(OUT/'preimages'/('faros-app__app__Services__Reconciliation__'+name)).read_bytes(),name+' independently changed; inspect before completing'
cases={}
for name in ['unit.xml','related.xml','feature-ui.xml']:
 for c in ET.parse(OUT/name).iter('testcase'):
  cases[(c.get('classname'),c.get('name'))]={'assertions':int(c.get('assertions','0')),'passed':not any(c.find(k) is not None for k in ['failure','error','skipped'])}
assert cases and all(c['passed'] for c in cases.values())
browser=json.loads((OUT/'browser-checks.json').read_text());assert len(browser['checks'])==14 and all(c['passed'] for c in browser['checks'])
runtime=json.loads((OUT/'runtime-status.json').read_text());assert len(runtime['runs'])==5
assert all(r['status']=='completed' and r['error_code'] is None and r['processed']==r['total'] and r['confidence_threshold']==90 for r in runtime['runs'])
after=json.loads((OUT/'after.json').read_text());before=json.loads((OUT/'inspect.json').read_text())
baseline=json.loads((OUT/'preserve-matching-baseline.json').read_text())['tables'];preserved=json.loads((OUT/'preserve-after.json').read_text())['tables']
assert baseline==preserved,'Finance/source/security history changed during candidate-only refresh; investigate'
summary={'tests':len(cases),'assertions':sum(c['assertions'] for c in cases.values()),'browser_checks':len(browser['checks']),'all_passed':True,'reverse_patch_checked':True,'files':files,'before_states':before['states'],'after_states':after['states'],'new_ranked_results':sum((r['reasons'] if isinstance(r['reasons'],dict) else {}).get('CONFIDENCE_SCORE_PROVISIONAL',0) for r in runtime['runs']),'preserved_finance_source_security_tables':list(preserved),'migrations':after['migrations'],'scope':'PMI company3/source3/Production/CompanyDB PMI only; candidate matching, no new financial approval directive; prior job434 approvals completed before matching baseline','limitations':'Synthetic Testing tests/browser are technical evidence, not business UAT. Historical baseline includes independent prior exact-only approval job434.'}
(OUT/'delivery-manifest.json').write_text(json.dumps(summary,indent=2),encoding='utf8')
print(json.dumps({k:v for k,v in summary.items() if k not in ['files','preserved_finance_source_security_tables']}))
