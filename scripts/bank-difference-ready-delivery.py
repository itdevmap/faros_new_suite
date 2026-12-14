"""Bind maintenance deltas to focused technical evidence without replacing other work."""
from pathlib import Path
import difflib,hashlib,json,subprocess,xml.etree.ElementTree as ET
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/evidence/bank-difference-ready/2026-12-13'
owned=['faros-app/app/Http/Controllers/ManagementReportController.php','faros-app/public/js/dashboard-display.js','faros-app/resources/views/workspace/pages/dashboard-display-status.blade.php','faros-app/tests/Feature/DashboardDisplayPerformanceTest.php']
manifest={};patch=[]
for name in owned:
 current=ROOT/name;pre=OUT/'preimages'/name.replace('/','__')
 manifest[name]={'before_sha256':hashlib.sha256(pre.read_bytes()).hexdigest(),'after_sha256':hashlib.sha256(current.read_bytes()).hexdigest()}
 patch.extend(difflib.unified_diff(pre.read_text(encoding='utf8').splitlines(keepends=True),current.read_text(encoding='utf8').splitlines(keepends=True),fromfile='a/'+name,tofile='b/'+name))
(OUT/'owned.patch').write_text(''.join(patch),encoding='utf8',newline='\n')
reverse=subprocess.run(['git','apply','--reverse','--check',str(OUT/'owned.patch')],cwd=ROOT,capture_output=True,text=True)
assert reverse.returncode==0,reverse.stderr
cases={}
for name in ['tests-bank-final.xml']:
 for c in ET.parse(OUT/name).iter('testcase'):
  cases[(c.get('classname'),c.get('name'))]={'assertions':int(c.get('assertions','0')),'passed':not any(c.find(k) is not None for k in ['failure','error','skipped'])}
assert cases and all(c['passed'] for c in cases.values())
browser=json.loads((OUT/'browser-checks.json').read_text());assert browser['checks'] and all(c['passed'] for c in browser['checks']) and not browser['errors']
actual=json.loads((OUT/'controller.json').read_text());bank=actual['page']['bank']
assert bank['complete'] and bank['paired']==4 and bank['value']=='-5000.0000' and bank['date']=='2026-12-10' and bank['requested_date']=='2026-12-12'
assert actual['page']['non_audit_writes']==[] and actual['status_response']['status'] in ['READY','PREPARING'] and not actual['status_response']['bank_pending']
summary={'tests':len(cases),'assertions':sum(c['assertions'] for c in cases.values()),'browser_checks':len(browser['checks']),'all_passed':True,'reverse_patch_checked':True,'actual_bank':bank,'page_seconds':actual['page']['seconds'],'status_seconds':actual['status_seconds'],'non_audit_writes':actual['page']['non_audit_writes'],'files':manifest}
(OUT/'delivery-manifest.json').write_text(json.dumps(summary,indent=2),encoding='utf8')
print(json.dumps({k:v for k,v in summary.items() if k not in ['files','actual_bank']}))
