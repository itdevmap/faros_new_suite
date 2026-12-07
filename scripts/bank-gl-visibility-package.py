import difflib,hashlib,json,xml.etree.ElementTree as ET
from pathlib import Path
R=Path(__file__).resolve().parent.parent;O=R/'docs/evidence/bank-gl-visibility/2026-11-23';latest={};history=[]
for name in ['tests.xml','tests-corrected.xml','tests-final.xml','tests-final2.xml']:
 cases=[]
 for c in ET.parse(O/name).getroot().iter('testcase'):
  key=c.attrib['classname']+'::'+c.attrib['name'];row={'id':key,'status':'FAIL' if c.find('failure') is not None or c.find('error') is not None else 'SKIP' if c.find('skipped') is not None else 'PASS','assertions':int(c.attrib.get('assertions',0)),'source':name};latest[key]=row;cases.append(row)
 history.append({'file':name,'cases':len(cases),'failed':sum(x['status']=='FAIL' for x in cases)})
result={'unique_tests':len(latest),'assertions':sum(x['assertions'] for x in latest.values()),'unresolved':[x for x in latest.values() if x['status']!='PASS'],'runs':history,'cases':list(latest.values())}
(O/'test-results.json').write_text(json.dumps(result,indent=2),encoding='utf8')
paths=['faros-app/app/Services/Reconciliation/DashboardBankDifference.php','faros-app/app/Support/OperationalDashboard.php','faros-app/app/Support/DashboardPage.php','faros-app/app/Http/Controllers/ManagementReportController.php','faros-app/resources/views/workspace/pages/dashboard.blade.php','faros-app/tests/Feature/DashboardBankDifferenceTest.php','docs/reviews/BANK_GL_VISIBILITY_SCOPE_20261123.md','docs/reviews/BANK_GL_VISIBILITY_DELIVERY_20261123.md','docs/guides/BANK_DIFFERENCE_DASHBOARD.md','scripts/bank-gl-visibility-browser.py','scripts/bank-gl-visibility-browser-checks.py','scripts/bank-gl-visibility-runtime.php','scripts/bank-gl-visibility-package.py','scripts/bank-gl-visibility-audit.php']
manifest=[];patch=[]
for name in paths:
 p=R/name;old=O/'preimages'/p.name;entry={'path':name,'sha256':hashlib.sha256(p.read_bytes()).hexdigest(),'new':not old.exists()}
 if old.exists():entry['before_sha256']=hashlib.sha256(old.read_bytes()).hexdigest();patch.extend(difflib.unified_diff(old.read_text(encoding='utf8').splitlines(True),p.read_text(encoding='utf8').splitlines(True),fromfile='before/'+name,tofile='after/'+name))
 manifest.append(entry)
(O/'manifest.json').write_text(json.dumps(manifest,indent=2),encoding='utf8');(O/'runtime.patch').write_text(''.join(patch),encoding='utf8')
print(json.dumps({'tests':result['unique_tests'],'assertions':result['assertions'],'unresolved':len(result['unresolved']),'files':len(manifest)}));raise SystemExit(1 if result['unresolved'] else 0)
