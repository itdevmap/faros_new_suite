"""Owned source package only; never rewrites phase/handover or historical delivery."""
from pathlib import Path
import json,hashlib,zipfile,difflib,subprocess
R=Path(__file__).resolve().parent.parent;O=R/'docs/evidence/bank-matching-latency/2026-11-22'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
before=json.loads((O/'before-sha.json').read_text())
paths=[p for p,h in before.items() if sha(R/p)!=h]
paths += ['faros-app/'+p for p in ['app/Jobs/WarmBankWorkspaceProjection.php','public/js/bank-summary-refresh.js','database/migrations/2026_11_22_120000_index_sap_snapshot_object_scan.php','tests/Feature/BankMatchingReadLatencyTest.php','tests/Feature/BankAsyncDisplayTest.php','tests/Feature/AuditAppendLockOrderTest.php']]
paths += ['scripts/'+p for p in ['bank-matching-latency-profile.php','bank-matching-latency-inspect.php','bank-matching-lock-diagnostics.php','bank-matching-snapshot-index.php','bank-matching-latency-reload.ps1','bank-matching-latency-browser.py','bank-matching-latency-delivery.py']]
manifest=[{'file':p,'before_sha256':before.get(p),'after_sha256':sha(R/p)} for p in paths]
diff=[]
with zipfile.ZipFile(O/'preimages.zip') as z:
 for p in paths:
  old=z.read(p).decode('utf-8-sig') if p in z.namelist() else ''
  diff.extend(difflib.unified_diff(old.splitlines(True),(R/p).read_text(encoding='utf-8-sig').splitlines(True),fromfile='before/'+p,tofile='after/'+p))
(O/'source-review.diff').write_text(''.join(diff),encoding='utf8')
(O/'source-after.json').write_text(json.dumps(manifest,indent=2),encoding='utf8')
with zipfile.ZipFile(O/'source-after.zip','w',zipfile.ZIP_DEFLATED) as z:
 for p in paths:z.write(R/p,p)
lints=[]
for p in paths:
 if p.endswith('.php') and '.blade.' not in p:
  x=subprocess.run(['php','-l',str(R/p)],capture_output=True,text=True);lints.append({'file':p,'pass':x.returncode==0})
code='<?php require "vendor/autoload.php";$app=require "bootstrap/app.php";$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();file_put_contents("../docs/evidence/bank-matching-latency/2026-11-22/summary-compiled.php",app("blade.compiler")->compileString(file_get_contents("resources/views/workspace/pages/bank-summary.blade.php")));'
x=subprocess.run(['php'],input=code,text=True,cwd=R/'faros-app',capture_output=True)
assert x.returncode==0,'Blade compilation failed; details withheld'
x=subprocess.run(['php','-l',str(O/'summary-compiled.php')],capture_output=True,text=True);lints.append({'file':'summary-compiled.php','pass':x.returncode==0})
(O/'lint.json').write_text(json.dumps(lints,indent=2),encoding='utf8');assert all(x['pass'] for x in lints)
protected=json.loads((O/'protected-before.json').read_text());m=[p for p,h in protected.items() if sha(R/p)!=h]
(O/'protected-after.json').write_text(json.dumps({'files':len(protected),'mismatches':m},indent=2));assert not m,m
print(json.dumps({'changed_source_test_helpers':len(paths),'lint_checks':len(lints),'lint_pass':True,'protected_unchanged':len(protected)}))
