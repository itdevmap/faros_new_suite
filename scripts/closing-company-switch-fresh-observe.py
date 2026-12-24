from pathlib import Path
import json,subprocess,time,datetime
ROOT=Path(__file__).resolve().parent.parent; OUT=ROOT/'docs/evidence/closing/2026-12-23/company-switch-01'; result=OUT/'fresh-observer.json'
assert not result.exists()
history=[];start=time.perf_counter()
for i in range(80):
 r=json.loads(subprocess.check_output(['php',str(ROOT/'scripts/closing-company-switch-warm.php'),'4','global',f'fresh-process-{i:03d}'],cwd=ROOT))
 history.append(r);complete=all(t['status']=='READY' and t.get('report',{}).get('cfReady') for t in r['tasks'])
 result.write_text(json.dumps({'complete':complete,'elapsed_seconds':round(time.perf_counter()-start,3),'history':history},indent=2))
 if complete:print(json.dumps(r));break
 time.sleep(15)
else:raise RuntimeError('Existing worker still preparing; evidence retained')
