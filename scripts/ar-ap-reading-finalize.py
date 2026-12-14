"""Seal focused maintenance evidence, preserving concurrent footer work in rollback."""
import datetime, difflib, hashlib, json, subprocess, xml.etree.ElementTree as ET
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/evidence/ar-ap-reading/2026-12-13'
cases={}
for name in ['focused-tests.xml','final-target-tests.xml']:
    for t in ET.parse(OUT/name).getroot().iter('testcase'):
        key=(t.attrib.get('class',t.attrib.get('classname')),t.attrib['name'])
        cases[key]={'class':key[0],'name':key[1],'assertions':int(t.attrib.get('assertions',0)),'passed':not any(t.find(x) is not None for x in ['failure','error','skipped']),'evidence':name}
browser=json.loads((OUT/'browser/results.json').read_text());source=json.loads((OUT/'final-source-summary.json').read_text());preserve=json.loads((OUT/'preservation-after.json').read_text());excluded=json.loads((OUT/'excluded-verification.json').read_text())
passed=all(c['passed'] for c in cases.values()) and browser['passed'] and len(browser['checks'])==29 and not preserve['changed'] and all(s['authenticated'] and s['current_code'] and s['native_unknown']==0 and s['native_unknown_due']==0 and not s['control_problems'] for s in source) and excluded['documents']==692 and excluded['all_have_no_applications_candidates_or_source_graph']
verification={'timestamp_utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'requested_date_jakarta':'2026-12-13','delivered_date_jakarta':'2026-12-14','passed':passed,'tests':len(cases),'assertions':sum(c['assertions'] for c in cases.values()),'browser_checks':len(browser['checks']),'native_source_scopes':4,'protected_tables_unchanged':len(preserve['tables']),'discrepancy_invoices_held':124,'unique_conflict_payments':61,'unmatched_unique_payments':1026,'excluded_documents':692,'schema_change_owned':False,'canonical_uat_changed':False,'initial_broad_run':{'tests':165,'assertions':1199,'errors':1,'failures':2},'limitations':['Retained Production-labelled snapshot dated12December2026, IDR, sources2/3; not a live SAP/official report or business UAT certification.','Remaining historical IR/withholding/gross advance/capacity evidence remains guarded; strict financial workflow resource limits remain unchanged.','Separate concurrent AR matched-approval work is not owned or enabled by this task; Testing browser explicitly disables it.']}
(OUT/'verification.json').write_text(json.dumps(verification,indent=2));(OUT/'latest-test-cases.json').write_text(json.dumps(list(cases.values()),indent=2))
if not passed:raise RuntimeError('Verification incomplete; do not seal delivery.')
before=json.loads((OUT/'owned-files.json').read_text());owned=[];patch='';checks=[]
for f in before:
    if f['before_sha256'] is None:continue
    name=f['path'];p=ROOT/name;digest=hashlib.sha256(p.read_bytes()).hexdigest()
    if digest==f['before_sha256']:continue
    base=(OUT/'preimages'/name).read_text(encoding='utf-8');current=p.read_text(encoding='utf-8')
    if name.endswith('/ar-detail-actions.blade.php'):
        base=current.replace("@if(($selectedData['matching_status']??null)==='EXCLUDED')<span class=\"ar-status\">Cancel · tidak diproses</span>@elseif($selectedData['matching_status']==='MATCHED')","@if($selectedData['matching_status']==='MATCHED')",1)
        base=base.replace("$selectedData['family']==='Invoices'&&!($selectedData['cancelled']??false)","$selectedData['family']==='Invoices'",1).replace("!$capabilities['reconcile']||$selectedData['matching_status']==='EXCLUDED'","!$capabilities['reconcile']",1)
        target=OUT/'rollback-bases'/name;target.parent.mkdir(parents=True,exist_ok=True);target.write_text(base,encoding='utf-8')
        f['ownership']='Three cancellation-only edits. Concurrent ArMatchedApproval footer remains in the rollback base.'
        f['rollback_base_sha256']=hashlib.sha256(base.encode()).hexdigest()
    patch+=''.join(difflib.unified_diff(base.splitlines(True),current.splitlines(True),fromfile='a/'+name,tofile='b/'+name))
    f['after_sha256']=digest;owned.append(f)
    if p.suffix=='.php' and '.blade.' not in p.name:
        result=subprocess.run(['php','-l',str(p)],capture_output=True,text=True);checks.append({'path':name,'passed':result.returncode==0})
new=['faros-app/app/Services/Reconciliation/DocumentSourceFacts.php','faros-app/resources/views/workspace/pages/document-reading-conflicts.blade.php','faros-app/tests/Feature/ArApReadingRepairTest.php','faros-app/tests/Unit/DocumentSourceFactsTest.php','scripts/qa-ar-ap-reading.php']+[p.relative_to(ROOT).as_posix() for p in sorted((ROOT/'scripts').glob('ar-ap-reading-*')) if p.is_file()]
for name in new:
    p=ROOT/name
    if name not in [f['path'] for f in owned]:owned.append({'path':name,'before_sha256':None,'after_sha256':hashlib.sha256(p.read_bytes()).hexdigest()})
    if p.suffix=='.php' and '.blade.' not in p.name:
        result=subprocess.run(['php','-l',str(p)],capture_output=True,text=True);checks.append({'path':name,'passed':result.returncode==0})
(OUT/'owned-files.json').write_text(json.dumps(owned,indent=2));(OUT/'owned-runtime.patch').write_text(patch,encoding='utf-8',newline='\n');(OUT/'syntax-checks.json').write_text(json.dumps(checks,indent=2))
assert all(c['passed'] for c in checks)
runtime=[f['path'] for f in owned if f['path'].startswith('faros-app/') and '/tests/' not in f['path']]
review=ROOT/'docs/reviews/AR_AP_READING_REPAIR_20261213.md';text=review.read_text(encoding='utf-8')
tail=f'''Delivered14December2026 WIB. No new business phase or deployment gate opened.

Findings and resulting behavior:
1. A payment capacity exception previously discarded an entire control-account result. SMA AR2754/AP1163invoices appeared discrepant and thousands lost their amount/due fields. Read-only analysis now quarantines invalid payment applications on related targets; unaffected invoices continue through the original exact decimal calculation. Default financial prepare remains strict. Conflicting/cancelled proposal targets are denied server-side; no arbitrary rounding tolerance or released capacity.
2. Matching read only Cancelled=tYES; csCancellation records often have no Cancelled boolean. Both cancellation forms now remain visible with native document status and EXCLUDED matching status, no candidate/application/source-graph processing, separate counts and active denominator. Earlier-cutoff cancellation effects remain unknown; native exclusion does not certify historical zero.
3. Native invoice header amount/due date was coupled to historical source settlement. New source_header separates them, labels drawn/net amounts, and preserves nullable historical balance/gross basis. Exact source capacity comparisons and native unknown reasons are visible in detail.
4. A closed exactly-paid drawn invoice was supported for AP but not AR; closed negative native totals and structurally verified open single-instalment drawn invoices were also unnecessarily unknown. Shared native contracts now recognize them without subtracting advances again or reconstructing historical gross settlement. Missing/conflicting/multiple-instalment contracts and open negative balances remain guarded.
5. PMI AR exceeded the16MiB retained projection and module-wide journal count limits. Unused invoice item base lines/journal narrative are omitted only after full raw authentication; complete monetary siblings remain. Relevant control/partner/native partitions preserve the original resource limits. Payment application lookup and same-partner candidate pools are indexed in memory; allocation/score rules unchanged.
6. AR KPI now exposes qualified known subtotals like AP. Current and historical bases remain explicit; missing historical due dates, day-zero/DueSoon boundaries and cancellation unknowns stay conservative. Cancel detail no longer claims a scan was performed.

Actual completed authenticated IDR analyses, snapshot/cutoff12December2026:

| Source | Module | Source Matched | Waiting evidence | Discrepancy held | Cancel excluded | Native outstanding |
|---|---|---:|---:|---:|---:|---:|
| SMA#2 | AR |2252|537|89|32|2533420577.6700|
| SMA#2 | AP |672|468|5|120|897825198.6200|
| PMI#3 | AR |2576|2791|6|142|10761242453.8800|
| PMI#3 | AP |723|849|24|230|8275089702.2200|

All four scopes: native unknown balances0, unknown aging balances0, control-wide failures0. Worker durations94.54/53.68/175.79/117.34seconds respectively, including full source authentication/publication. Normal AR projection11,953,614bytes(SMA)/15,506,336bytes(PMI), below16,777,216; recorded native CLI peaks245,366,784/320,864,256bytes. These are retained local measurements, not Production/multi-user p95 certification.

124 held invoices relate to61unique payments. Native instrument cash and control journal are checked separately; for example a payment may fit journal capacity yet exceed instrument cash. Minor differences may require native rounding/write-off/IR evidence and are not proof SAP books are wrong. No discrepancy grand total duplicates a multi-invoice payment.1026unmatched payments are active, source-verified positive unapplied balances; no invoice relationship is invented. Full technical DocEntry review: [discrepancy/unmatched report](AR_AP_DISCREPANCIES_20261213.md).

Validation: {verification['tests']}unique latest focused cases/{verification['assertions']}assertions PASS;29native authenticated Chromium checks PASS across AR/AP dashboards, native amount/due, partial/unknown KPI, discrepancy details, disabled invalid/cancel actions, matched/review separation, unmatched cash, outstanding, aging, desktop/mobile overflow, GET-only menu work and no finance case/claim mutation. Testing fixture identities retired. Current desktop conflict and mobile cancel captures visually reviewed. PHP syntax checks and12Blade compilations recorded. Reverse contextual runtime patch checked separately.

Failure provenance is retained: initial165case run had one shared Testing audit-stream lock timeout, a time-dependent fixture aging bucket, and an old narrative equality assertion loaded before its update. Both portfolio fixture clocks are now explicit; every monetary sibling and full calculation equivalence remain asserted. Final66case/468assertion follow-up passed. One later native browser login timed out during concurrent Testing work; final normal login uses the protected AR intended URL and all29checks passed. Earlier preflight/interrupted attempts remain documented; no fabricated pass or relaxed business negative.

Preservation:14source/finance/security table fingerprints unchanged through all four analysis refreshes; only new signed analysis/results/audit/queue lifecycle records intended. No SAP request introduced, SAP business write, financial approval, allocation, budget or permission mutation. All692excluded documents were checked to have no applications/candidates/source graph. Existing35migrations; no owned schema change or ERD relationship change. Canonical UAT untouched. Native source totals are invoice-snapshot scope, not a certified whole customer/vendor ledger or external SAP report.

Owned runtime files ({len(runtime)}):
'''+''.join('- `'+p+'`\n' for p in runtime)+'''
Support/test/script hashes are in the evidence manifest. Concurrent AR matched-approval config/service/tests are not owned. Shared ar-detail-actions rollback contains only three cancellation edits and retains that feature's added footer. Preserve all other dirty work. No claim is made that this task enabled automatic financial approval.

Guide: [AR/AP reading and review](../guides/AR_AP_READING_AND_REVIEW.md). Relationship diagram and signed payload dictionary: [architecture](../architecture/AR_AP_READING_AND_CANCELLATION.md). Evidence/preimages/patches/JUnit/browser captures: `docs/evidence/ar-ap-reading/2026-12-13/`. Request started13December; final local verification14December WIB. Source snapshots remain12December, not live today. Roll back owned hunks only and allow fresh signed analysis under the restored code; never delete or modify immutable source/results/finance/audit history.

Engineering audit: pending final seal.
'''
text=text.replace('Findings and validation pending.',tail);review.write_text(text,encoding='utf-8')
print(json.dumps({'passed':passed,'unique_tests':len(cases),'assertions':verification['assertions'],'browser_checks':verification['browser_checks'],'owned_files':len(owned),'runtime_files':len(runtime),'php_syntax_files':len(checks)}))
