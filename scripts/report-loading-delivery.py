"""Report loading delivery inventory and focused evidence summary."""
from pathlib import Path
import difflib, hashlib, json, shutil, subprocess, xml.etree.ElementTree as ET
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/report-loading/2026-12-13'
PRE=OUT/'preimages'
existing={str(p.relative_to(PRE)).replace('\\','/'):str(p.relative_to(PRE)) for p in PRE.rglob('*') if p.is_file()}
new=['faros-app/app/Services/Reporting/ReportDisplayProjection.php','faros-app/app/Jobs/WarmReportDisplay.php','faros-app/public/js/report-display.js','faros-app/tests/Feature/ReportDisplayPerformanceTest.php']
manifest=[];patch=[];checks=[]
for name in list(existing)+new:
    path=ROOT/name;raw=path.read_bytes();old=(PRE/name).read_bytes() if name in existing else b''
    entry={'path':name,'sha256':hashlib.sha256(raw).hexdigest(),'bytes':len(raw),'new':name in new}
    if name in existing:
        entry.update(preimage=str((PRE/name).relative_to(ROOT)).replace('\\','/'),preimage_sha256=hashlib.sha256(old).hexdigest(),preimage_kind='captured before owned edit')
    manifest.append(entry)
    clean=lambda value:value.decode('utf8').replace('\r\n','\n').replace('\r','\n').splitlines(keepends=True)
    patch.extend(difflib.unified_diff(clean(old),clean(raw),fromfile='a/'+name if name in existing else '/dev/null',tofile='b/'+name))
    if name.endswith('.php') and '.blade.php' not in name:
        result=subprocess.run(['php','-l',str(path)],capture_output=True,text=True)
        checks.append({'path':name,'check':'php-lint','passed':result.returncode==0})
    if name.endswith('.js'):
        node=shutil.which('node')
        if node:
            result=subprocess.run([node,'--check',str(path)],capture_output=True,text=True)
            checks.append({'path':name,'check':'node-syntax','passed':result.returncode==0})
        else:
            proof=OUT/'browser/results.json';native=json.loads(proof.read_text()) if proof.exists() else {}
            checks.append({'path':name,'check':'native-browser-es-module-load','passed':not native.get('javascript_errors',['unverified']) and any(c['name']=='no_runtime_javascript_errors' and c['passed'] for c in native.get('checks',[])) and path.stat().st_mtime<=proof.stat().st_mtime,'node_available':False})
(OUT/'owned-files.json').write_text(json.dumps(manifest,indent=2),encoding='utf8')
(OUT/'owned.patch').write_text(''.join(patch),encoding='utf8',newline='\n')
(OUT/'static-checks.json').write_text(json.dumps(checks,indent=2),encoding='utf8')
latest={}
for filename in ['related-tests.xml','final-display-tests.xml']:
    file=OUT/filename
    if not file.exists() or not file.stat().st_size: continue
    for case in ET.parse(file).getroot().iter('testcase'):
        latest[(case.get('classname') or case.get('class'),case.get('name'))]={'assertions':int(case.get('assertions',0)),'passed':not any(case.find(tag) is not None for tag in ['failure','error','skipped']),'evidence':filename}
summary={'unique_tests':len(latest),'assertions':sum(t['assertions'] for t in latest.values()),'tests_passed':all(t['passed'] for t in latest.values()),'static_checks':len(checks),'static_passed':all(t['passed'] for t in checks)}
browser=OUT/'browser/results.json'
if browser.exists():
    b=json.loads(browser.read_text());summary['browser']={'checks':len(b['checks']),'passed':all(t['passed'] for t in b['checks']),'failure':b['failure'],'qa_retired':b.get('qa_retired'),'processes_stopped':b.get('processes_stopped')}
for scope in ['final-sma','final-pmi']:
 p=json.loads((OUT/(scope+'-bank.json')).read_text());summary[scope]={'samples':len(p['samples']),'ready':sum(not s['pending'] for s in p['samples']),'p95_seconds':p['p95_seconds'],'min_seconds':min(s['seconds'] for s in p['samples']),'max_seconds':max(s['seconds'] for s in p['samples']),'peak_bytes':p['peak_bytes']}
p=json.loads((OUT/'stable-ready-sma-bank.json').read_text());summary['completed_source2']={'samples':len(p['samples']),'ready':sum(not s['pending'] for s in p['samples']),'p95_seconds':p['p95_seconds'],'min_seconds':min(s['seconds'] for s in p['samples']),'max_seconds':max(s['seconds'] for s in p['samples']),'evidence_hashes':sorted(set(s['evidence_hash'] for s in p['samples']))}
pmi=OUT/'stable-ready-pmi-bank.json'
if pmi.exists():
 p=json.loads(pmi.read_text());summary['completed_source3']={'samples':len(p['samples']),'ready':sum(not s['pending'] for s in p['samples']),'p95_seconds':p['p95_seconds'],'min_seconds':min(s['seconds'] for s in p['samples']),'max_seconds':max(s['seconds'] for s in p['samples']),'evidence_hashes':sorted(set(s['evidence_hash'] for s in p['samples']))}
comparison=OUT/'verify-source2.json'
if comparison.exists():summary['canonical_comparison']=json.loads(comparison.read_text())
before=json.loads((OUT/'before-preservation.json').read_text());after=json.loads((OUT/'after-preservation.json').read_text());summary['preservation']={'tables':len(before['tables']),'unchanged':sum(before['tables'][t]==after['tables'][t] for t in before['tables']),'migrations_before':before['migrations'],'migrations_after':after['migrations']}
(OUT/'verification-summary.json').write_text(json.dumps(summary,indent=2),encoding='utf8')
print(json.dumps(summary,indent=2))
