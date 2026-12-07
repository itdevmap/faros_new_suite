"""Finalize this scope only; preserve historical delivery evidence and canonical business UAT."""
from pathlib import Path
import datetime,difflib,hashlib,json,zipfile,xml.etree.ElementTree as ET

ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/ar-ui-parity/2026-11-19'
START=['00_START_HERE/README.md','docs/CODEX_READ_FIRST.md','docs/CURRENT_PHASE.md','docs/DECISION_LOG.md','docs/HANDOVER_LOG.md']
marker='AR_UI_PARITY_DELIVERED_20261119'
message='''19 November 2026: latest AR UI refinement delivered locally after user-authorized autonomous stages. Read docs/reviews/AR_UI_PARITY_DELIVERY.md and docs/guides/AR_UI_PARITY.md. At 1672x941 the manually defined reference panel rectangles coincide: KPI y124/h85, progress y217/h117, main y343/h398 with filter x262/w257, table x521/w755, detail x1285/w382; bottom y750/h177. Existing mint/sidebar/logo/lighthouse/skyline/fonts preserved; dynamic financial data/assets differ, no whole-image pixel identity claim. Nine journeys in compact menu; dashboard page size8, other journeys15; controls/three statuses remain protected. 30 unique focused backend tests/209 assertions PASS, final two render cases rerun PASS;53 native Chrome checks PASS at six viewports with synthetic Testing workflow. Actual supplied login succeeds but AR/SMA Testing returns403; actual-account AR visual verification BLOCKED, no role/grant/password change or bypass. Normal own browser session logged out; credentials never persisted. No schema/finance/SAP/policy/worker changes;29 migrations/68 tables, actual3cases/3snapshots/221Bank allocations/zero AR claims/settlements/tasks/cash plans retained;20 other delivered Phase B app business files and canonical UAT bytes unchanged. Local/Testing complete audit chains valid; owned QA identities/grants retired and processes stopped. No13-real-company/15k-load/business-UAT claim. Historical IR/DP/source coverage and Gmail pending remain as Phase B. Evidence docs/evidence/ar-ui-parity/2026-11-19, source-before/after ZIP/SHA and owned-source.patch. Do not rerun prior Phase B generators or restore stale archives over newer work. User approved execution; no repeated phase permission question.'''
before=json.loads((OUT/'source-before.json').read_text())
# These startup files are still untouched by this scope until this point.
with zipfile.ZipFile(OUT/'source-before.zip','a',zipfile.ZIP_DEFLATED) as archive:
    for name in START:
        path=ROOT/name
        if name not in before:
            archive.write(path,name);before[name]=hashlib.sha256(path.read_bytes()).hexdigest()
        content=path.read_text(encoding='utf8')
        opening='<!-- '+marker+' -->';closing='<!-- /'+marker+' -->'
        if opening in content:
            a=content.index(opening);b=content.index(closing,a)+len(closing)
            content=content[:a]+content[b:].lstrip('\n')
        path.write_text(opening+'\n'+message+'\n'+closing+'\n\n'+content,encoding='utf8')
(OUT/'source-before.json').write_text(json.dumps(before,indent=2)+'\n',encoding='utf8')
runtime=[n for n in before if n.startswith('faros-app/')]+[
 'faros-app/resources/views/workspace/pages/ar-invoice-table.blade.php',
 'faros-app/resources/views/workspace/pages/ar-detail-facts.blade.php',
 'faros-app/resources/views/workspace/pages/ar-detail-actions.blade.php',
 'faros-app/resources/views/workspace/pages/ar-pagination.blade.php',
 'faros-app/tests/Feature/ArUiParityTest.php']
helpers=['scripts/ar-ui-parity-'+n for n in ['browser.py','qa.py','audit.php','delivery.py']]
docs=['docs/reviews/AR_UI_PARITY_EXECUTION.md','docs/reviews/AR_UI_PARITY_DELIVERY.md','docs/guides/AR_UI_PARITY.md']
files=runtime+helpers+docs+START
after={name:hashlib.sha256((ROOT/name).read_bytes()).hexdigest() for name in files}
(OUT/'source-after.json').write_text(json.dumps(after,indent=2)+'\n',encoding='utf8')
with zipfile.ZipFile(OUT/'source-after.zip','w',zipfile.ZIP_DEFLATED) as archive:
    for name in files:archive.write(ROOT/name,name)
with zipfile.ZipFile(OUT/'source-before.zip') as archive:
    patch=[]
    for name in files:
        old=archive.read(name).decode('utf8').splitlines(keepends=True) if name in archive.namelist() else []
        patch.extend(difflib.unified_diff(old,(ROOT/name).read_text(encoding='utf8').splitlines(keepends=True),fromfile='before/'+name,tofile='after/'+name))
(OUT/'owned-source.patch').write_text(''.join(patch),encoding='utf8')
tests={}
for name in ['ar-workspace.xml','ar-ui-parity.xml','final-render.xml']:
    for t in ET.parse(OUT/name).iter('testcase'):tests[(t.get('classname'),t.get('name'))]=t
assert len(tests)==30 and all(not any(c.tag in ['failure','error','skipped'] for c in t) for t in tests.values())
browser=json.loads((OUT/'browser-final-04/results.json').read_text())
assert len(browser['checks'])==53 and all(c['passed'] for c in browser['checks']) and browser['qa_retired'] and browser['processes_stopped'] and not browser['failure']
audit=json.loads((OUT/'audit-testing-after.json').read_text());assert audit['audit']['valid'] and audit['active_qa_companies']==audit['active_qa_grants']==0
geometry=next(s['layout'] for s in browser['screenshots'] if s['file']=='ar-1672.png')
comparison={'method':'Reference rectangles manually read from supplied raster, final coordinates measured in Chrome; no automated pixel-identity test','reference':'docs/ui-reference/faros_ar_reconciliation_dashboard.png','reference_size':[1672,941],'final':geometry,'actual_account_visual':'BLOCKED_403','dynamic_data':'Synthetic source figures in screenshots, never represented as live SAP business acceptance'}
(OUT/'visual-comparison.json').write_text(json.dumps(comparison,indent=2)+'\n')
artifacts={str(p.relative_to(OUT)).replace('\\','/'):hashlib.sha256(p.read_bytes()).hexdigest() for p in OUT.rglob('*') if p.is_file() and p.name!='delivery-manifest.json'}
manifest={'at':datetime.datetime.now(datetime.timezone.utc).isoformat(),'runtime_files':runtime,'owned_files':after,'backend_unique_tests':len(tests),'backend_unique_assertions':sum(int(t.get('assertions','0')) for t in tests.values()),'native_browser_checks':53,'actual_account_visual':'BLOCKED_403','artifacts':artifacts}
(OUT/'delivery-manifest.json').write_text(json.dumps(manifest,indent=2)+'\n',encoding='utf8')
print(json.dumps({'owned_files':len(after),'backend_unique_tests':len(tests),'assertions':manifest['backend_unique_assertions'],'browser_checks':53,'artifacts':len(artifacts)}))
