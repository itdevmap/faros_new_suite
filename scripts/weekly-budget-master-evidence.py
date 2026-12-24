"""Merge latest per-case engineering evidence; retain every original failed attempt."""
import hashlib,json,xml.etree.ElementTree as ET
from pathlib import Path

ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/weekly-budget-master/2026-12-17'
latest={};attempts=[]
for path in sorted(OUT.glob('*.xml'),key=lambda p:p.stat().st_mtime):
    tree=ET.parse(path);cases=[]
    for case in tree.iter('testcase'):
        key=case.get('class',case.get('classname',''))+'::'+case.get('name','')
        status='FAIL' if case.find('failure') is not None or case.find('error') is not None else 'SKIP' if case.find('skipped') is not None else 'PASS'
        value={'id':key,'status':status,'assertions':int(case.get('assertions','0')),'seconds':float(case.get('time','0')),'evidence':path.name}
        latest[key]=value;cases.append(value)
    attempts.append({'file':path.name,'cases':len(cases),'failed':sum(c['status']=='FAIL' for c in cases)})
summary={'provenance':'Latest result per unique class/method. Earlier failures retained separately, not relabelled. Engineering fixtures in guarded Testing database; not business UAT or live SAP certification.','tests':len(latest),'passed':sum(c['status']=='PASS' for c in latest.values()),'failed':sum(c['status']=='FAIL' for c in latest.values()),'assertions':sum(c['assertions'] for c in latest.values()),'cases':list(latest.values()),'attempts':attempts}
for kind in ['actual','synthetic']:
    p=OUT/f'browser-{kind}.json'
    if p.exists():
        checks=json.loads(p.read_text(encoding='utf-8'))['checks'];summary['browser_'+kind]={'checks':len(checks),'passed':sum(bool(c['passed']) for c in checks)}
master=ROOT/'docs/ui-reference/FAROS Budget Mingguan Dashboard.png'
summary['master']={'path':str(master.relative_to(ROOT)),'sha256':hashlib.sha256(master.read_bytes()).hexdigest(),'webp_present':master.with_suffix('.webp').exists()}
(OUT/'test-summary.json').write_text(json.dumps(summary,indent=2),encoding='utf-8')
print(json.dumps({k:v for k,v in summary.items() if k not in ['cases','attempts']},indent=2))
if summary['failed']:raise SystemExit(1)
