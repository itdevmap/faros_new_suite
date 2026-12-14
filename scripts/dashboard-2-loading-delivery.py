"""Seal only this maintenance task's deltas; retain concurrent uncommitted work."""
from pathlib import Path
import difflib, hashlib, json, subprocess, xml.etree.ElementTree as ET
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/dashboard-2-loading/2026-12-13'
owned=['faros-app/app/Http/Controllers/BankConsolidationController.php','faros-app/public/js/bank-consolidation.js','faros-app/resources/views/workspace/pages/bank-consolidation.blade.php','faros-app/tests/Feature/BankBalanceConsolidationTest.php']
manifest={};patch=[]
for name in owned:
 current=ROOT/name;pre=OUT/'preimages'/name.replace('/','__')
 manifest[name]={'before_sha256':hashlib.sha256(pre.read_bytes()).hexdigest(),'after_sha256':hashlib.sha256(current.read_bytes()).hexdigest()}
 patch.extend(difflib.unified_diff(pre.read_text(encoding='utf8').splitlines(keepends=True),current.read_text(encoding='utf8').splitlines(keepends=True),fromfile='a/'+name,tofile='b/'+name))
(OUT/'owned.patch').write_text(''.join(patch),encoding='utf8',newline='\n')
reverse=subprocess.run(['git','apply','--reverse','--check',str(OUT/'owned.patch')],cwd=ROOT,capture_output=True,text=True)
if reverse.returncode:raise RuntimeError('Owned reverse patch check failed: '+reverse.stderr)
cases={}
for name in ['tests.xml','tests-cold-final.xml']:
 for case in ET.parse(OUT/name).iter('testcase'):
  cases[(case.get('classname'),case.get('name'))]={'assertions':int(case.get('assertions','0')),'passed':not any(case.find(k) is not None for k in ['failure','error','skipped']),'evidence':name}
browser=json.loads((OUT/'browser-checks.json').read_text())
actual=json.loads((OUT/'state-render.json').read_text())
assert all(c['passed'] for c in cases.values())
assert all(c['passed'] for c in browser['checks']) and not browser['errors']
assert actual['display']['status']=='READY' and actual['display']['accounts']==9 and actual['render']['company_rows']==3 and actual['render']['non_audit_writes']==[]
summary={'tests':len(cases),'assertions':sum(c['assertions'] for c in cases.values()),'browser_checks':len(browser['checks']),'all_passed':True,'reverse_patch_checked':True,'migrations':actual['migrations'],'actual_http':actual['render']['http'],'actual_render_seconds':actual['render']['seconds'],'actual_status':actual['display']['status'],'actual_company_rows':3,'actual_accounts':9,'non_audit_writes':actual['render']['non_audit_writes'],'files':manifest}
(OUT/'delivery-manifest.json').write_text(json.dumps(summary,indent=2),encoding='utf8')
print(json.dumps({k:v for k,v in summary.items() if k!='files'}))
