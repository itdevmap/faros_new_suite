"""Task-owned source hashes, contextual rollback patch and focused evidence summary."""
from pathlib import Path
import difflib, hashlib, json, shutil, subprocess, xml.etree.ElementTree as ET

ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/dashboard-performance/2026-12-13'
PRE=OUT/'preimages'
existing={
 'faros-app/app/Http/Controllers/ManagementReportController.php':'ManagementReportController.php',
 'faros-app/app/Services/Reporting/ManagementReports.php':'ManagementReports.php',
 'faros-app/app/Support/OperationalDashboard.php':'OperationalDashboard.php',
 'faros-app/app/Services/ManagedJobLease.php':'ManagedJobLease.php',
 'faros-app/app/Services/Reconciliation/DashboardDocumentPortfolio.php':'DashboardDocumentPortfolio.php',
 'faros-app/app/Services/Reconciliation/DashboardBankDifference.php':'DashboardBankDifference.php',
 'faros-app/app/Services/Reconciliation/BankBalanceOverview.php':'BankBalanceOverview.php',
 'faros-app/public/js/operations-v3.js':'operations-v3.js',
 'faros-app/resources/views/workspace/pages/dashboard.blade.php':'dashboard.blade.php',
 'faros-app/resources/views/workspace/pages/dashboard-document-portfolio.blade.php':'dashboard-document-portfolio.blade.php',
 'faros-app/config/v2.php':'v2.php.derived-before-owned',
}
new=[
 'faros-app/app/Services/Reporting/DashboardDisplayVersion.php',
 'faros-app/app/Services/Reporting/DashboardDisplayProjection.php',
 'faros-app/app/Jobs/WarmDashboardDisplay.php',
 'faros-app/public/js/dashboard-display.js',
 'faros-app/resources/views/workspace/pages/dashboard-display-status.blade.php',
 'faros-app/tests/Feature/DashboardDisplayPerformanceTest.php',
]
after=(PRE/'v2.php.after-initial-edit').read_bytes()
flag=b"'dashboard_async_display' => env('FAROS_DASHBOARD_ASYNC_DISPLAY', env('APP_ENV') === 'local'),"
assert sum(line.strip()==flag for line in after.splitlines())==1
(PRE/'v2.php.derived-before-owned').write_bytes(b''.join(line for line in after.splitlines(keepends=True) if line.strip()!=flag))
manifest=[];patch=[];checks=[]
for name in list(existing)+new:
    path=ROOT/name;raw=path.read_bytes();old=(PRE/existing[name]).read_bytes() if name in existing else b''
    entry={'path':name,'sha256':hashlib.sha256(raw).hexdigest(),'bytes':len(raw),'new':name in new}
    if name in existing:
        entry.update(preimage=str((PRE/existing[name]).relative_to(ROOT)).replace('\\','/'),preimage_sha256=hashlib.sha256(old).hexdigest(),preimage_kind='derived inverse of exact owned flag' if name.endswith('/v2.php') else 'captured before owned edit')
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
for filename in ['final-focused.xml','final-display-tests.xml']:
    file=OUT/filename
    if not file.exists() or not file.stat().st_size: continue
    for case in ET.parse(file).getroot().iter('testcase'):
        latest[(case.get('classname') or case.get('class'),case.get('name'))]={'assertions':int(case.get('assertions',0)),'passed':not any(case.find(tag) is not None for tag in ['failure','error','skipped']),'evidence':filename}
summary={'unique_tests':len(latest),'assertions':sum(t['assertions'] for t in latest.values()),'tests_passed':all(t['passed'] for t in latest.values()),'static_checks':len(checks),'static_passed':all(t['passed'] for t in checks)}
browser=OUT/'browser/results.json'
if browser.exists():
    b=json.loads(browser.read_text());summary['browser']={'checks':len(b['checks']),'passed':all(t['passed'] for t in b['checks']),'failure':b['failure'],'qa_retired':b.get('qa_retired'),'processes_stopped':b.get('processes_stopped')}
for kind in ['monitoring','financial']:
    candidates=[OUT/(label+'-'+kind+'.json') for label in ['sealed-'+kind,'final-ready-'+kind,'stable-'+kind]]
    file=next((f for f in candidates if f.exists()),None)
    if file:
        p=json.loads(file.read_text());summary[kind]={'file':file.name,'samples':len(p['samples']),'ready':sum(not s.get('pending',False) for s in p['samples']),'p95_seconds':p['p95_seconds'],'min_seconds':min(s['seconds'] for s in p['samples']),'max_seconds':max(s['seconds'] for s in p['samples']),'evidence_hashes':sorted(set(s['evidence_hash'] for s in p['samples']))}
comparison=OUT/'canonical-comparison.json'
if comparison.exists():summary['canonical_comparison']=json.loads(comparison.read_text())
(OUT/'verification-summary.json').write_text(json.dumps(summary,indent=2),encoding='utf8')
print(json.dumps(summary,indent=2))
