"""Latest-per-case technical evidence; original failed attempts remain intact."""
import json,xml.etree.ElementTree as ET
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/weekly-installment-master/2026-12-17'
latest={};attempts=[]
for path in sorted(OUT.glob('*.xml'),key=lambda p:p.stat().st_mtime):
    cases=[]
    for case in ET.parse(path).iter('testcase'):
        key=case.get('class',case.get('classname',''))+'::'+case.get('name','')
        status='FAIL' if case.find('failure') is not None or case.find('error') is not None else 'SKIP' if case.find('skipped') is not None else 'PASS'
        row={'id':key,'status':status,'assertions':int(case.get('assertions','0')),'evidence':path.name}
        latest[key]=row;cases.append(row)
    attempts.append({'file':path.name,'cases':len(cases),'failed':sum(c['status']=='FAIL' for c in cases)})
browser=json.loads((OUT/'browser.json').read_text(encoding='utf8'))['checks']
summary={'provenance':'Guarded Testing fixtures, latest per unique case; native Testing Blade interactions mock every financial POST. Not business UAT or live SAP/loan certification.','tests':len(latest),'passed':sum(c['status']=='PASS' for c in latest.values()),'failed':sum(c['status']=='FAIL' for c in latest.values()),'assertions':sum(c['assertions'] for c in latest.values()),'browser_checks':len(browser),'browser_failed':sum(not c['passed'] for c in browser),'cases':list(latest.values()),'attempts':attempts}
(OUT/'test-summary.json').write_text(json.dumps(summary,indent=2),encoding='utf8')
print(json.dumps({k:v for k,v in summary.items() if k not in ['cases','attempts']}))
if summary['failed'] or summary['browser_failed']:raise SystemExit(1)
