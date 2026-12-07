"""Run each test file sequentially in a fresh PHP process; never parallelize the shared Testing DB."""
import json, subprocess, sys, time, xml.etree.ElementTree as ET
from datetime import datetime, timezone
from pathlib import Path

ROOT=Path(__file__).resolve().parent.parent
APP=ROOT/'faros-app'
OUT=ROOT/'docs/faros-v2/evidence/phase-b/regression'
if '--focused' in sys.argv: OUT=OUT.parent/'focused'
OUT.mkdir(parents=True,exist_ok=True)
result={'captured_at_utc':datetime.now(timezone.utc).isoformat(),'strategy':'Sequential fresh PHP per file, guarded Testing database, no reset','files':[]}
if '--resume' in sys.argv and (OUT/'results.json').exists():
    result=json.loads((OUT/'results.json').read_text(encoding='utf8'))
    result.setdefault('resumptions',[]).append(datetime.now(timezone.utc).isoformat())
completed={i['file'] for i in result['files']}
for path in sorted((APP/'tests').glob('*/*Test.php')):
    if '--focused' in sys.argv and path.stem not in {'SmartBankMatchingV2Test','ReconciliationBatchV2Test','BankCandidateGraphV2Test','IntakePhase04Test','ImportInventoryV2Test','ParseProgressAutoSubmitTest','ParsingHttpPhase05Test','SecurityPhase02Test'}: continue
    if str(path.relative_to(APP)).replace('\\','/') in completed: continue
    name=path.stem
    start=time.monotonic()
    target=OUT/(name+'.xml')
    with (OUT/(name+'.log')).open('w',encoding='utf8') as log:
        try:
            run=subprocess.run(['php','artisan','test',str(path.relative_to(APP)),'--compact','--no-ansi','--log-junit='+str(target)],cwd=APP,stdout=log,stderr=subprocess.STDOUT,timeout=600)
            code=run.returncode
        except subprocess.TimeoutExpired:
            code=124
    item={'file':str(path.relative_to(APP)).replace('\\','/'),'exit_code':code,'seconds':round(time.monotonic()-start,3),'junit':target.name}
    if target.exists() and target.stat().st_size:
        root=ET.parse(target).getroot()
        cases=root.findall('.//testcase')
        item.update(tests=len(cases),assertions=sum(int(c.get('assertions','0')) for c in cases),failures=sum(c.find('failure') is not None or c.find('error') is not None for c in cases),skipped=sum(c.find('skipped') is not None for c in cases))
        item['failed_cases']=[{'name':c.get('name'),'type':next(iter(c)).tag} for c in cases if c.find('failure') is not None or c.find('error') is not None]
    if not target.exists() or not target.stat().st_size:
        item['exit_code']=code or 125
        item['junit_missing']=True
    result['files'].append(item)
    (OUT/'results.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf8')
    print(json.dumps(item),flush=True)
result['totals']={k:sum(i.get(k,0) for i in result['files']) for k in ['tests','assertions','failures','skipped']}
result['nonzero_files']=sum(i['exit_code']!=0 for i in result['files'])
result['completed_at_utc']=datetime.now(timezone.utc).isoformat()
(OUT/'results.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf8')
if '--focused' in sys.argv:
    combined=ET.Element('testsuites')
    for item in result['files']:
        p=OUT/item['junit']
        if p.exists() and p.stat().st_size:
            for suite in ET.parse(p).getroot(): combined.append(suite)
    ET.ElementTree(combined).write(OUT.parent/'final-focused.xml',encoding='utf-8',xml_declaration=True)
print(json.dumps({'totals':result['totals'],'nonzero_files':result['nonzero_files']}),flush=True)
raise SystemExit(1 if result['nonzero_files'] else 0)
