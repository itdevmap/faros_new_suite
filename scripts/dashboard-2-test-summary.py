import json,xml.etree.ElementTree as E
from pathlib import Path
out=Path('docs/evidence/dashboard-2/2026-12-13'); latest={};runs=[]
for name in ['tests.xml','tests-final.xml','tests-scale-final.xml','tests-delivery.xml','tests-latest-model.xml','tests-final-contract.xml','tests-regression-final.xml','tests-async-final.xml']:
 path=out/name
 if not path.exists():continue
 cases=E.parse(path).getroot().findall('.//testcase')
 for c in cases:latest[(c.get('classname'),c.get('name'))]={'class':c.get('classname'),'name':c.get('name'),'assertions':int(c.get('assertions','0')),'passed':not any(c.find(x) is not None for x in ['error','failure','skipped']),'evidence':name}
 runs.append({'file':name,'cases':len(cases),'failures':sum(any(c.find(x) is not None for x in ['error','failure']) for c in cases)})
summary={'unique_cases':len(latest),'passed':sum(c['passed'] for c in latest.values()),'assertions':sum(c['assertions'] for c in latest.values()),'cases':list(latest.values()),'runs':runs,'provenance':'Latest outcome by unique test class/method; earlier fixture/stale positive-contract failures retained. Engineering tests, not business UAT.'}
(out/'test-summary.json').write_text(json.dumps(summary,indent=2))
print(json.dumps({k:summary[k] for k in ['unique_cases','passed','assertions']}))
