"""Package only this repair's files and completed test evidence."""
import difflib, hashlib, json, xml.etree.ElementTree as ET
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/dashboard-period-filter/2026-11-23'
latest={};history=[]
for name in ['tests-new.xml','tests-corrected.xml','tests-final.xml']:
 path=OUT/name
 if not path.exists():raise RuntimeError('Required completed test run missing: '+name)
 cases=[]
 for case in ET.parse(path).getroot().iter('testcase'):
  key=case.attrib['classname']+'::'+case.attrib['name']
  row={'id':key,'assertions':int(case.attrib.get('assertions',0)),'status':'FAIL' if any(case.find(t) is not None for t in ['failure','error']) else 'SKIP' if case.find('skipped') is not None else 'PASS','source':name}
  latest[key]=row;cases.append(row)
 history.append({'file':name,'cases':len(cases),'failed':sum(c['status']=='FAIL' for c in cases)})
summary={'unique_tests':len(latest),'assertions':sum(x['assertions'] for x in latest.values()),'unresolved':[x for x in latest.values() if x['status']!='PASS'],'runs':history,'cases':list(latest.values())}
(OUT/'test-results.json').write_text(json.dumps(summary,indent=2),encoding='utf8')
paths=[
 'faros-app/app/Services/WorkingCapital/CashEvidence.php',
 'faros-app/app/Services/Reporting/ManagementReports.php',
 'faros-app/tests/Feature/DashboardPeriodEvidenceTest.php',
 'docs/reviews/DASHBOARD_PERIOD_FILTER_SCOPE_20261123.md',
 'docs/reviews/DASHBOARD_PERIOD_FILTER_DELIVERY_20261123.md',
 'docs/guides/DASHBOARD_PERIOD_FILTER.md',
 'scripts/dashboard-period-filter-runtime.php',
 'scripts/dashboard-period-filter-profile.php',
 'scripts/dashboard-period-filter-browser.py',
 'scripts/dashboard-period-filter-browser-checks.py',
 'scripts/dashboard-period-filter-package.py',
 'scripts/dashboard-period-filter-audit.php',
]
manifest=[];patch=[]
for relative in paths:
 path=ROOT/relative;before=OUT/'preimages'/path.name
 row={'path':relative,'after_sha256':hashlib.sha256(path.read_bytes()).hexdigest(),'kind':'new'}
 if before.exists():
  row.update(kind='modified',before_sha256=hashlib.sha256(before.read_bytes()).hexdigest())
  patch.extend(difflib.unified_diff(before.read_text(encoding='utf8').splitlines(True),path.read_text(encoding='utf8').splitlines(True),fromfile='before/'+relative,tofile='after/'+relative))
 manifest.append(row)
(OUT/'manifest.json').write_text(json.dumps(manifest,indent=2),encoding='utf8')
(OUT/'runtime.patch').write_text(''.join(patch),encoding='utf8')
print(json.dumps({'tests':summary['unique_tests'],'assertions':summary['assertions'],'unresolved':len(summary['unresolved']),'owned_files':len(manifest)}))
raise SystemExit(1 if summary['unresolved'] else 0)
