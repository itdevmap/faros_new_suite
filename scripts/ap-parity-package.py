"""Reviewable owned change package; refuses unresolved focused tests or changed protected source."""
from pathlib import Path
import hashlib,json,zipfile,difflib,xml.etree.ElementTree as ET,subprocess
R=Path(__file__).resolve().parent.parent;O=R/'docs/evidence/ap-parity/2026-11-22'
sha=lambda b:hashlib.sha256(b).hexdigest()
testfiles=['tests-first.xml','tests-corrections.xml','tests-ap-final.xml','tests-related.xml','tests-source-context.xml']
latest={};provenance=[]
old='Tests.Feature.ApWorkspaceV2Test::test_all_nine_journeys_and_old_ap_aliases_render_without_changing_ap_route'
new='Tests.Feature.ApWorkspaceV2Test::test_all_ap_journeys_old_aliases_and_holding_render_without_changing_ar_route'
for name in testfiles:
 p=O/name
 if not p.exists():raise SystemExit('Evidence not complete: '+name)
 cases=[]
 for t in ET.parse(p).getroot().iter('testcase'):
  key=t.attrib.get('classname','')+'::'+t.attrib.get('name','');key=new if key==old else key
  status='FAIL' if t.find('failure') is not None or t.find('error') is not None else ('SKIP' if t.find('skipped') is not None else 'PASS')
  row={'id':key,'status':status,'assertions':int(t.attrib.get('assertions',0)),'evidence':name};latest[key]=row;cases.append(row)
 provenance.append({'file':name,'tests':len(cases),'failed':sum(x['status']=='FAIL' for x in cases),'skipped':sum(x['status']=='SKIP' for x in cases)})
failed=[x for x in latest.values() if x['status']!='PASS']
summary={'method':'Latest per-case merge of focused invocations; not one fictitious full run','provenance':provenance,'explicit_corrected_test_id':{'old':old,'replacement':new,'reason':'Initial AP fixture generator copied the AR route-isolation assertion to the AP route itself; corrected to test AR preservation plus all AP aliases/Holding. Initial failure retained.'},'unique_cases':len(latest),'latest_assertions':sum(x['assertions'] for x in latest.values()),'unresolved':failed,'cases':list(latest.values())}
(O/'test-results.json').write_text(json.dumps(summary,indent=2),encoding='utf8')
if failed:raise SystemExit('Unresolved focused cases: '+str(len(failed)))
browser=json.loads((O/'browser-checks.json').read_text());preserve=json.loads((O/'preservation.json').read_text())
if browser['status']!='PASS' or preserve['status']!='PASS':raise SystemExit('Browser/preservation evidence not passed')
before=json.loads((O/'before-manifest.json').read_text());extra=json.loads((O/'additional-baseline.json').read_text());before[extra['file']]=extra['before_sha256']
protected={p:h for p,h in before.items() if p.startswith('faros-app/database/migrations/') or '/Reconciliation/Ar' in p and not p.endswith('/ArPortfolioView.php') or '/Models/Ar' in p or '/pages/ar-' in p or p.endswith('/AccessControl.php') or p.endswith('/SecurityAdministration.php') or p.endswith('/ApReconciliation.php') or p.endswith('/DocumentSettlement.php') or p.endswith('/FAROS_UAT_CHECKLIST.json')}
previous=json.loads((R/'docs/evidence/ar-completeness/2026-11-22/manifest.json').read_text())
for row in previous:
 if row.get('path')=='faros-app/public/css/ar-workspace.css':protected[row['path']]=row['after_sha256']
phaseb=json.loads((R/'docs/faros-v2/ar-reconciliation/evidence/phase-b/changed-files.json').read_text())
for row in phaseb['changed']:
 if row['path']=='faros-app/public/js/ar-workspace.js':protected[row['path']]=row['after']
mismatch=[p for p,h in protected.items() if not (R/p).exists() or sha((R/p).read_bytes())!=h]
(O/'protected-files.json').write_text(json.dumps({'hashes':protected,'mismatches':mismatch},indent=2),encoding='utf8')
if mismatch:raise SystemExit('Protected source changed: '+str(mismatch))
paths={p for p,h in before.items() if (R/p).is_file() and sha((R/p).read_bytes())!=h}
for pattern in ['faros-app/app/**/Ap*.php','faros-app/app/Jobs/AnalyzePayables.php','faros-app/resources/views/workspace/pages/ap-*.blade.php','faros-app/tests/**/Ap*.php','faros-app/database/migrations/2026_11_22_000002_create_ap_workspace_tables.php','scripts/ap-*.py','scripts/ap-*.php','scripts/migrate-ap-workspace.php','docs/reviews/AP_PARITY_*.md','docs/guides/AP_RECONCILIATION_PARITY.md']:
 paths.update(p.relative_to(R).as_posix() for p in R.glob(pattern) if p.is_file() and p.relative_to(R).as_posix() not in before)
manifest=[];patch=[]
with zipfile.ZipFile(O/'source-before.zip') as z,zipfile.ZipFile(O/'source-after.zip','w',zipfile.ZIP_DEFLATED) as after:
 for p in sorted(paths):
  b=(R/p).read_bytes();manifest.append({'path':p,'action':'MODIFIED' if p in before else 'NEW','before_sha256':before.get(p),'after_sha256':sha(b)})
  after.writestr(p,b)
  oldbytes=(z.read(p) if p in z.namelist() else (R/extra['preimage']).read_bytes() if p==extra['file'] else b'')
  try:patch.extend(difflib.unified_diff(oldbytes.decode('utf8-sig').splitlines(keepends=True),b.decode('utf8-sig').splitlines(keepends=True),fromfile='before/'+p,tofile='after/'+p))
  except UnicodeDecodeError:pass
(O/'manifest.json').write_text(json.dumps(manifest,indent=2),encoding='utf8');(O/'owned-source.patch').write_text(''.join(patch),encoding='utf8')
lint=[]
for row in manifest:
 p=R/row['path']
 if p.suffix!='.php' or p.name.endswith('.blade.php'):continue
 result=subprocess.run(['php','-l',str(p)],capture_output=True,text=True)
 if result.returncode:lint.append({'path':row['path'],'error':result.stdout+result.stderr})
(O/'lint.json').write_text(json.dumps({'files':sum(x['path'].endswith('.php') and not x['path'].endswith('.blade.php') for x in manifest),'errors':lint},indent=2),encoding='utf8')
if lint:raise SystemExit('Syntax errors present')
print(json.dumps({'owned_files':len(manifest),'protected_files':len(protected),'protected_mismatches':mismatch,'unique_test_cases':summary['unique_cases'],'latest_assertions':summary['latest_assertions'],'manifest_sha256':sha((O/'manifest.json').read_bytes())}))
