from pathlib import Path
import difflib,hashlib,json,subprocess,xml.etree.ElementTree as ET
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/evidence/parsing-recurrence/2026-12-14'
pre=OUT/'preimages'
files=[p.relative_to(pre).as_posix() for p in pre.rglob('*') if p.is_file()]
files += ['faros-app/app/Services/Parsing/CimbExcelLayout.php','faros-app/app/Services/Parsing/StatementUploadPeriod.php','faros-app/resources/views/workspace/operations/upload-period.blade.php','faros-app/tests/Feature/CimbExcelParsingTest.php','faros-app/tests/Feature/StatementUploadPeriodTest.php']
files += [p.relative_to(ROOT).as_posix() for p in (ROOT/'scripts').glob('parsing-recurrence-*') if p.suffix in ['.php','.py']]
files += ['scripts/update-intake-signatures.ps1','scripts/install-intake-signature-schedule.ps1']
entries={};patch=[]
for name in dict.fromkeys(files):
    p=ROOT/name;before=pre/name
    entries[name]={'before_sha256':hashlib.sha256(before.read_bytes()).hexdigest() if before.exists() else None,'after_sha256':hashlib.sha256(p.read_bytes()).hexdigest()}
    patch.extend(difflib.unified_diff((before.read_text(encoding='utf8') if before.exists() else '').splitlines(keepends=True),p.read_text(encoding='utf8').splitlines(keepends=True),fromfile='a/'+name if before.exists() else '/dev/null',tofile='b/'+name))
    if p.suffix=='.php':
        r=subprocess.run(['php','-l',str(p)],capture_output=True,text=True);assert r.returncode==0,(name,r.stdout,r.stderr)
(OUT/'owned.patch').write_text(''.join(patch),encoding='utf8',newline='\n')
r=subprocess.run(['git','apply','--reverse','--check',str(OUT/'owned.patch')],cwd=ROOT,capture_output=True,text=True);assert r.returncode==0,r.stderr
r=subprocess.run(['git','diff','--check','--',*entries],cwd=ROOT,capture_output=True,text=True);assert r.returncode==0,r.stdout
cases=list(ET.parse(OUT/'tests-delivery.xml').iter('testcase'))
passed=[c for c in cases if all(c.find(t) is None for t in ['failure','error','skipped'])]
failed=[c for c in cases if any(c.find(t) is not None for t in ['failure','error'])]
assert not failed
b=json.loads((OUT/'browser-checks.json').read_text());assert len(b['checks'])==72 and all(c['passed'] for c in b['checks'])
a=json.loads((OUT/'actual-results.json').read_text());assert len(a['items'])==4
assert all(i['status']=='completed' and i['source_unchanged'] and len(i['checks'])==13 and all(i['checks'].values()) for i in a['items'])
assert all(i['approved_at'] is None for i in a['items'])
renders=json.loads((OUT/'actual-renders.json').read_text());assert all(r['validation']==100 and r['parsing']==100 and r['error'] is None for r in renders if r['import']!='upload')
health=json.loads((OUT/'health.json').read_text(encoding='utf-8-sig'));assert health['worker']['running'] and health['worker']['supervised'] and health['scanner']['ready']
schedule=json.loads((OUT/'scanner-schedule.json').read_text(encoding='utf-8-sig'));assert schedule['state']=='Ready' and not schedule['worker_activation']
summary={'tests_passed':len(passed),'tests_failed':len(failed),'tests_skipped':len(cases)-len(passed)-len(failed),'assertions':sum(int(c.get('assertions','0')) for c in cases),'browser_checks':len(b['checks']),'reverse_patch_checked':True,'all_actual_sources_passed':True,'migrations':a['migrations'],'finance_bank_transaction_rows_before':json.loads((OUT/'queued.json').read_text())['bank_transactions'],'finance_bank_transaction_rows_after':a['bank_transactions'],'files':entries,
    'scope':'Statement upload, scan/parsing/validation/review read flows and fixed local antivirus updater. No full application sweep, financial approval, source-file overwrite, schema or SAP write.',
    'skipped_tests':[c.get('classname')+'::'+c.get('name') for c in cases if c.find('skipped') is not None]}
(OUT/'delivery-manifest.json').write_text(json.dumps(summary,indent=2),encoding='utf8')
print(json.dumps({k:v for k,v in summary.items() if k not in ['files','scope','skipped_tests']}))
