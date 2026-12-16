from pathlib import Path
import difflib,hashlib,json,shutil,subprocess,xml.etree.ElementTree as ET
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/dashboard-load-investigation/2026-12-14'
assert not (OUT/'delivery-manifest.json').exists()
xmls=['version-tests-second.xml','consolidation-tests.xml','monitoring-portfolio-tests.xml']
cases=[c for f in xmls for c in ET.parse(OUT/f).getroot().findall('.//testcase')]
assert len(cases)==55 and sum(int(c.get('assertions','0')) for c in cases)==477
assert all(c.find('failure') is None and c.find('error') is None and c.find('skipped') is None for c in cases)
checks=json.loads((OUT/'browser-checks.json').read_text())['checks'];assert len(checks)==28 and all(c['passed'] for c in checks)
shared=['docs/CURRENT_PHASE.md','docs/DECISION_LOG.md','docs/HANDOVER_LOG.md','docs/architecture/FAROS_PERFORMANCE_RUNTIME.md']
body='''14 December2026: authorized Dashboard1 latency repair / Dashboard2 diagnosis delivered locally. Default Monitoring warm3.432s before versus1.630-1.897s after; financial PREPARING12.923s before versus4.289s after, READY5.360s separately. Small controller/render samples, not browser TTFB/P95/Production load certification. Display version reuses existing parent-source immutable read generation, installed migration contracts, complete immutable signed identities, full mutable payload-byte hashes; original proof verification, source/cutoff/ACL/file/approval negatives retained. Runtime CRUD grants unchanged; no schema/new phase/SAP business write or financial approval.38 migrations retained.

Dashboard2 originally PREPARING/model null; signed preparation repeatedly SUPERSEDED. Data exists:10December cut-off,13IDR bank-statement balances,4VALID/9REVIEW,GL9/13 known;MAP4GLpending at observation. Values displayed21.44/21.45, temporarily absent again21.49, displayed again21.56. Intermittent version/cache availability is NOT repaired in this analysis-only scope. Controlled web/worker keys sometimes differed but stable repeats agreed; exact changing dependency remains unisolated, no permanent namespace fault asserted. Do not claim Dashboard2 stability or substitute zero. Proposed follow-up: isolate bank-statement readiness from GL progress and narrow dependency contract with all integrity/security negatives retained.

Impact only Dashboard1 monitoring/financial/native AR/AP and directly shared Dashboard2 reader regression.55unique tests/477assertions and28native Chrome checks passed; four masked actual captures, desktop Monitoring/mobile Dashboard2 inspected. Initial PHPUnit helper naming fatal retained and corrected before passing runs. Canonical business UAT unchanged. Runtime ownership DashboardDisplayVersion + new DashboardVersionGuards, focused new test, diagnostics and append-only docs. Preserve concurrent parsing/upload/Bank worker/security work. Review docs/reviews/DASHBOARD_LOAD_REPAIR_20261214.md; guide docs/guides/DASHBOARD_LOADING_AND_VALUES.md; evidence/preimages/manifest/owned.patch docs/evidence/dashboard-load-investigation/2026-12-14. Rollback owned hunks only; retain sources/queues/financial/audit/permissions, do not flush global cache or stop healthy workers. Existing authorized maintenance, no repeated phase approval gate.'''
block=('\n\n<!-- DASHBOARD_LOAD_REPAIR_20261214 -->\n'+body+'\n<!-- /DASHBOARD_LOAD_REPAIR_20261214 -->\n').encode()
for name in shared:
    p=ROOT/name;old=p.read_bytes();assert b'<!-- DASHBOARD_LOAD_REPAIR_20261214 -->' not in old
    shutil.copyfile(p,OUT/'preimages'/name.replace('/','__'))
    with p.open('ab') as f:f.write(block)
files=['faros-app/app/Services/Reporting/DashboardDisplayVersion.php','faros-app/app/Services/Reporting/DashboardVersionGuards.php','faros-app/tests/Feature/DashboardVersionEfficiencyTest.php',
'scripts/dashboard-load-investigate.php','scripts/dashboard-display-diagnose.php','scripts/dashboard-guard-diagnose.php','scripts/dashboard-scope-compare.php','scripts/dashboard-load-browser.py','scripts/dashboard-load-completion.php','scripts/dashboard-load-delivery.py',
'docs/guides/DASHBOARD_LOADING_AND_VALUES.md','docs/reviews/DASHBOARD_LOAD_REPAIR_20261214.md']+shared
patch=b''
for name in files:
    pre=OUT/'preimages'/name.replace('/','__');old=pre.read_bytes() if pre.exists() else b'';new=(ROOT/name).read_bytes()
    oldtext=old.decode('utf8','surrogateescape').splitlines(keepends=True);newtext=new.decode('utf8','surrogateescape').splitlines(keepends=True)
    patch+=''.join(difflib.unified_diff(oldtext,newtext,fromfile='a/'+name if pre.exists() else '/dev/null',tofile='b/'+name)).encode('utf8','surrogateescape')
(OUT/'owned.patch').write_bytes(patch)
r=subprocess.run(['git','apply','--check','--reverse',str(OUT/'owned.patch')],cwd=ROOT,capture_output=True,text=True)
(OUT/'patch-check.txt').write_text(r.stdout+r.stderr);assert r.returncode==0,r.stderr
h=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
manifest={'at':'2026-12-14','scope':'Dashboard1 repair; Dashboard2 analysis only; stability not claimed','migrations':38,'tests':55,'assertions':477,'browser_checks':28,'files':[{'path':f,'sha256':h(ROOT/f),'preimage':str((OUT/'preimages'/f.replace('/','__')).relative_to(ROOT)).replace('\\','/') if (OUT/'preimages'/f.replace('/','__')).exists() else None} for f in files], 'evidence':[{'path':str(p.relative_to(ROOT)).replace('\\','/'),'sha256':h(p)} for p in sorted(OUT.iterdir()) if p.is_file() and p.name not in ['delivery-manifest.json','completion.json']]}
(OUT/'delivery-manifest.json').write_text(json.dumps(manifest,indent=2),encoding='utf8')
print(json.dumps({'owned_files':len(files),'reverse_patch_check':'PASS','tests':55,'assertions':477,'browser_checks':28}))
