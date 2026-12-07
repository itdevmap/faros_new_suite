"""Owned-file inventory, contextual diffs, PHP lint and deduplicated focused test evidence."""
from pathlib import Path
import difflib,hashlib,json,subprocess,xml.etree.ElementTree as ET

ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/wc-weekly-workspace/2026-11-22'
PRE=OUT/'preimages'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
shared={p.name.replace('__','/'):p for p in PRE.iterdir() if p.is_file()}
owned=[
 'faros-app/config/weekly_workspace.php',
 'faros-app/app/Http/Controllers/WeeklyWorkspaceController.php',
 *('faros-app/app/Services/WorkingCapital/'+n+'.php' for n in ['WeeklyPlanning','WeeklyInvoiceCatalog','WeeklyFunding','WeeklyActualLink','WeeklyActual','WeeklyOverview','WeeklyScopeReport']),
 'faros-app/public/css/weekly-workspace.css','faros-app/public/js/weekly-workspace.js',
 'faros-app/resources/views/workspace/pages/weekly-workspace.blade.php',
 *(str(p.relative_to(ROOT)).replace('\\','/') for p in (ROOT/'faros-app/resources/views/workspace/pages/weekly').glob('*.blade.php')),
 'faros-app/tests/Feature/WeeklyWorkspaceTest.php',
 'scripts/qa-weekly-workspace.php','scripts/weekly-workspace-browser.py','scripts/compare-weekly-ui.ps1','scripts/wc-weekly-runtime.php','scripts/wc-weekly-audit.py',
 'docs/working-capital/implementation-map.md','docs/working-capital/data-contract.md',
 'docs/working-capital/visual-verification.md','docs/working-capital/changed-files.md',
 'docs/guides/WORKING_CAPITAL_WEEKLY_WORKSPACE.md','docs/reviews/WC_WEEKLY_WORKSPACE_DELIVERY_20261123.md',
]
paths=sorted(set([*shared,*owned]))
inventory=[];patch=[];lint=[]
for name in paths:
 p=ROOT/name
 if not p.is_file():raise RuntimeError('Missing owned deliverable: '+name)
 before=shared.get(name);status='modified' if before else 'added'
 inventory.append({'path':name,'status':status,'sha256':sha(p),'before_sha256':sha(before) if before else None})
 if name!='docs/working-capital/changed-files.md':
  patch.extend(difflib.unified_diff(before.read_text(encoding='utf-8-sig').splitlines(True) if before else [],p.read_text(encoding='utf-8-sig').splitlines(True),fromfile='a/'+name if before else '/dev/null',tofile='b/'+name))
 if name.endswith('.php') and not name.endswith('.blade.php'):
  r=subprocess.run(['php','-l',str(p)],capture_output=True,text=True,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
  lint.append({'path':name,'passed':r.returncode==0})
  if r.returncode:raise RuntimeError('PHP lint failed: '+name)
(OUT/'source-files.json').write_text(json.dumps(inventory,indent=2),encoding='utf8')
(OUT/'owned-source.patch').write_text(''.join(patch),encoding='utf8')
(OUT/'lint.json').write_text(json.dumps(lint,indent=2),encoding='utf8')

latest={}
for file in ['related-regression.xml','weekly-final.xml','weekly-release.xml','weekly-comments-final.xml','scale-release.xml','native-funding-actual-release.xml']:
 for case in ET.parse(OUT/file).getroot().iter('testcase'):
  key=(case.attrib.get('class',case.attrib.get('classname','')),case.attrib['name'])
  latest[key]={'class':key[0],'name':key[1],'assertions':int(case.attrib.get('assertions','0')),'passed':case.find('failure') is None and case.find('error') is None and case.find('skipped') is None,'evidence':file}
summary={'unique_cases':len(latest),'passed':sum(t['passed'] for t in latest.values()),'assertions':sum(t['assertions'] for t in latest.values()),'cases':list(latest.values()),'note':'Latest result per exact class/method; earlier failed runs retained; technical synthetic Testing, not business UAT.'}
(OUT/'tests-summary.json').write_text(json.dumps(summary,indent=2),encoding='utf8')
browser=json.loads((OUT/'browser/results.json').read_text())
manifest={'source_files':len(inventory),'modified':sum(x['status']=='modified' for x in inventory),'added':sum(x['status']=='added' for x in inventory),'sources_sha256':sha(OUT/'source-files.json'),'patch_sha256':sha(OUT/'owned-source.patch'),'tests_sha256':sha(OUT/'tests-summary.json'),'browser_sha256':sha(OUT/'browser/results.json'),'php_lint_files':len(lint),'screenshots':[{'path':str(p.relative_to(ROOT)).replace('\\','/'),'sha256':sha(p)} for p in [ROOT/'docs/ui-reference/verification'/ (name+'-actual.png') for name in ['ringkasan','saldo-cutoff','budget-mingguan','rencana-ar','rencana-ap','forecast','funding-holding','budget-vs-actual','laporan','rencana-ar-mobile','funding-holding-tablet']]],'git_available':False,'migration_added':False,'business_uat_updated':False}
(OUT/'manifest.json').write_text(json.dumps(manifest,indent=2),encoding='utf8')
print(json.dumps({'files':len(inventory),'php_lint':len(lint),'tests':summary['unique_cases'],'passed':summary['passed'],'assertions':summary['assertions'],'browser_pass':sum(x['passed'] for x in browser['checks']),'browser_failure':browser['failure']}))
if summary['passed']!=summary['unique_cases'] or browser['failure'] or not browser.get('qa_retired'):raise SystemExit(1)
