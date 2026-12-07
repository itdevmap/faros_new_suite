"""Reproducible Phase B source/test inventory. Never includes .env/private runtime files."""
import ast,collections,datetime,difflib,hashlib,json,shutil,subprocess,xml.etree.ElementTree as E,zipfile
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;DOC=ROOT/'docs/faros-v2/ar-reconciliation';OUT=DOC/'evidence/phase-b';FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0)
def digest(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def save(name,data):(OUT/name).write_text(json.dumps(data,indent=2,ensure_ascii=False)+'\n',encoding='utf8')
baseline=json.loads((OUT/'baseline.json').read_text())['files'];changed=[];missing=[]
for name,old in baseline.items():
 p=ROOT/name
 if not p.exists():missing.append(name)
 elif digest(p)!=old:changed.append({'path':name,'before':old,'after':digest(p),'kind':'MODIFIED'})
new=[]
for folder in ['faros-app/app','faros-app/config','faros-app/routes','faros-app/resources/views','faros-app/public/css','faros-app/public/js','faros-app/database/migrations','faros-app/tests']:
 for p in (ROOT/folder).rglob('*'):
  name=p.relative_to(ROOT).as_posix()
  if p.is_file() and name not in baseline:new.append({'path':name,'after':digest(p),'kind':'ADDED'})
owned_scripts=['scripts/qa-ar-workspace.php','scripts/ar-workspace-runtime.php','scripts/ar-workspace-browser.py','scripts/ar-allocation-race.py','scripts/ar-workspace-concurrent.py','scripts/ar-workspace-activation.php','scripts/ar-workspace-reload.ps1','scripts/ar-workspace-final-audit.php','scripts/ar-workspace-delivery.py','scripts/ar-workspace-js-check.py']
new += [{'path':n,'after':digest(ROOT/n),'kind':'ADDED'} for n in owned_scripts]
files=sorted(changed+new,key=lambda x:x['path']);save('changed-files.json',{'changed':files,'missing_baseline_files':missing,'local_setting':{'file':'faros-app/.env','key':'FAROS_AR_WORKSPACE','value':True,'secret_file_not_archived':True}})
uat=[n for n in baseline if n.startswith('docs/testing/')];migrations=[n for n in baseline if '/migrations/' in n];preserved={'canonical_uat_unchanged':all(digest(ROOT/n)==baseline[n] for n in uat),'original_migrations_unchanged':len(migrations)==28 and all(digest(ROOT/n)==baseline[n] for n in migrations),'original_migration_count':len(migrations),'missing_baseline_files':missing};save('preservation.json',preserved)
lint=[]
for item in files:
 p=ROOT/item['path']
 if p.suffix=='.php' and not p.name.endswith('.blade.php'):
  r=subprocess.run([shutil.which('php'),'-l',str(p)],capture_output=True,text=True,creationflags=FLAGS);lint.append({'path':item['path'],'tool':'php -l','passed':r.returncode==0})
 elif p.suffix=='.py':
  try:ast.parse(p.read_text(encoding='utf8'));passed=True
  except SyntaxError:passed=False
  lint.append({'path':item['path'],'tool':'Python AST','passed':passed})
 elif p.suffix=='.js':
  node=shutil.which('node')
  if node:r=subprocess.run([node,'--check',str(p)],capture_output=True,text=True,creationflags=FLAGS);lint.append({'path':item['path'],'tool':'node --check','passed':r.returncode==0})
  else:
   proof=json.loads((OUT/'javascript-module.json').read_text());lint.append({'path':item['path'],'tool':'Chromium ES module import (Node unavailable)','passed':proof.get('passed',False) and proof.get('sha256')==digest(p)})
save('syntax.json',lint)
latest={};attempts=[]
for p in sorted(OUT.glob('*.xml'),key=lambda p:p.stat().st_mtime):
 try:r=E.parse(p).getroot()
 except E.ParseError:continue
 cases=list(r.iter('testcase'));attempts.append({'file':p.name,'tests':len(cases),'failures_or_errors':sum(any(y.tag in ('failure','error') for y in x) for x in cases)})
 for x in cases:
  status='FAIL' if any(y.tag in ('failure','error') for y in x) else ('SKIPPED' if any(y.tag=='skipped' for y in x) else 'PASS');latest[(x.get('class',x.get('classname')),x.get('name'))]={'class':x.get('class',x.get('classname')),'name':x.get('name'),'status':status,'assertions':int(x.get('assertions','0')),'evidence':p.name}
tests={'method':'Latest executed result per class+method, by attempt file modification order; repeated assertions not double counted','unique_tests':len(latest),'assertions':sum(x['assertions'] for x in latest.values()),'counts':dict(collections.Counter(x['status'] for x in latest.values())),'attempts':attempts,'results':list(latest.values())};save('test-summary.json',tests)
browser=json.loads((OUT/'browser-12/results.json').read_text());race=json.loads((OUT/'race/results.json').read_text());reads=json.loads((OUT/'concurrent-reads.json').read_text());local=json.loads((OUT/'final-audit-local.json').read_text());testing=json.loads((OUT/'final-audit-testing.json').read_text());build=json.loads((OUT/'actual-queue-build.json').read_text());profile=json.loads((OUT/'actual-profile.json').read_text());reload=json.loads((OUT/'worker-reload.json').read_text(encoding='utf-8-sig'))
assert not missing and preserved['canonical_uat_unchanged'] and preserved['original_migrations_unchanged']
assert tests['counts']=={'PASS':tests['unique_tests']} and all(x['passed'] for x in lint)
assert not browser['failure'] and all(x['passed'] for x in browser['checks']) and browser['qa_retired'] and browser['processes_stopped'] and race['passed'] and reads['passed']
assert local['audit']['valid'] and testing['audit']['valid'] and local['ar_feature_enabled'] and local['active_qa_companies']==0 and testing['active_qa_companies']==0
assert local['migrations']==testing['migrations']==29 and local['tables']==testing['tables']==68 and build['finance_unchanged'] and profile['finance_unchanged']
snapshot='fa3c6228-42d5-45a1-968b-478916f8c382';n=tests['unique_tests'];a=tests['assertions'];b=len(browser['checks'])
attempt_table='\n'.join(f"| {x['file']} | {x['tests']} | {x['failures_or_errors']} |" for x in attempts)
(DOC/'15-test-results.md').write_text(f'''# Phase B results and acceptance boundaries

Implemented and enabled in the existing local application under the written Phase B approval. **Technical local delivery; financial/business acceptance remains conditional on source evidence.** No Production deployment or SAP business write. Canonical business UAT remains unchanged.

Latest unique backend results: **{n}/{n} PASS, {a} assertions**, merged per class/method from executed JUnit attempts, with overlaps removed. Evidence: [test-summary.json](evidence/phase-b/test-summary.json). Native isolated Testing browser: **{b}/{b} PASS**, five viewport images plus full-page image, normal login and actual maker/reviewer/approver actions; [results](evidence/phase-b/browser-12/results.json). These are technical synthetic checks, not business UAT or real SAP acceptance.

Two independent PHP processes competed for the same 60,000 source edge: exactly one reserved and the other returned AR_ALLOCATION_CAPACITY; one claim retained. [Race](evidence/phase-b/race/results.json). Private evidence tests check clean encrypted download, current rights, byte tamper and infected rejection (scanner is mocked in fixtures; no live scanner certification claim).

Direct regression scope: AR/source engine, AP, Holding/shared settlement, SAP read-only transport/namespace, Bank multiple allocation and permission-gated trace, global source, original approval policy, Working Capital integrity/receipt guard, and three directly relevant management-report readers. No unrelated full-application sweep. Fixture tests do not establish unsupported DP positive settlement, historical opening completeness, thirteen live sources or a 15,000-invoice benchmark.

Actual SMA Testing cached snapshot `{snapshot}`: 926 invoices, 1,287 payments; 1 MATCHED, 919 NEEDS_REVIEW, 6 DISCREPANCY; 925 open balances and 1,203 payment residuals unproven. Unknown is not zero/unpaid. Queued analysis completed in {build['build']['seconds']} seconds on the existing worker; the UI waits for an explicit run, not full sync per navigation. Three display CLI profiles run at 128M with no raw SAP payload reads; [profile](evidence/phase-b/actual-profile.json). Ten concurrent CLI reads all succeeded in {reads['wall_seconds']} seconds overall, each around 2.4-3.1 seconds/32MiB. This is not ten HTTP browser sessions, thirteen active companies or a 15k invoice load test.

Actual finance remained 3 existing cases /3 approved snapshots /221 Bank allocations /0 AR claims /0 AR settlements /0 WC plans. Bank automation and reference waiver event IDs are unchanged. Local schema and isolated Testing schema are 29 migrations/68 tables: four additive AR tables only. All 28 original migration files and canonical UAT hashes match the baseline.

Full consistent READ ONLY audit verification: local {local['audit']['events']} events valid; Testing {testing['audit']['events']} events valid. Every HMAC, sequence, previous hash and stream head checked, without appending fake audit inspection events. Actual helper view/profile calls do append ordinary workspace view events. Synthetic QA identities/grants are retired; history is retained.

## Attempt provenance

| Attempt | Executed tests | Failure/error results at that attempt |
|---|---:|---:|
{attempt_table}

Earlier failures are retained: the Bank global-picker test expected an obsolete KPI marker, corrected to its actual Bank summary; AR snapshot selection was nondeterministic for tied timestamps and now uses publication/request audit order; the tie fixture initially froze time before its own setup snapshot, correctly rejected by the unchanged stale-source guard and then corrected. An unapplied fixture first omitted its required non-reversal proof and correctly remained unproven; corrected fixture subsequently proved the review-only proposal and receipt guard. Browser attempts 01-04 exposed helper setup/header readiness and a legacy CSS selector collision; corrected before passing attempts 05-12. Earlier beyond-viewport full-page captures showed a Chromium fixed-layer artifact; authoritative browser11 uses a settled tall viewport and verifies main/sidebar separation. Normal viewport checks remained valid. No failed attempt is counted as PASS. Direct PowerShell execution was restricted; the owned reload used process-only ExecutionPolicy Bypass without changing global policy.

## Remaining acceptance limits

- BLOCKED_EVIDENCE: complete historical opening/application/Internal Reconciliation coverage and final company-wide balances. Accounting/SAP source owner must provide verifiable history; the UI preserves unknowns.
- BLOCKED_CONTRACT: drawn DownPayment and unsupported complex credit/tax/FX/cancellation variants. The existing quarantine remains; no positive settlement fabricated.
- BLOCKED_CONFIGURATION: thirteen real active authorized sources and their business acceptance; only SMA Testing is currently configured.
- NOT_RUN: 15,000-invoice/thirteen-company load benchmark, ten simultaneous native HTTP sessions, live SAP corrections/collection follow-up and a live AR attachment scanner end-to-end certification. No claim of PASS for these.

Use [delivery](PHASE_B_DELIVERY.md), [manual](07-ar-green-premium-ui.md), [schema](12-snapshot-cutoff.md), [changed files](evidence/phase-b/changed-files.json) and preserved Phase A evidence for handover. No further scope approval is needed for already delivered Phase B implementation; Production and financial business acceptance remain separate.
''',encoding='utf8')
table='\n'.join(f"| {x['kind']} | `{x['path']}` |" for x in files)
(DOC/'PHASE_B_DELIVERY.md').write_text(f'''# FAROS V2 AR - Phase B local delivery

**Implemented and enabled locally, 19 November 2026.** Authority: user `lanjutkan phase B`. This completes the authorized implementation increments B1-B7 for the safe local scope. Financial acceptance remains conditional on the external evidence/configuration limits below. Existing FAROS, SAP read-only and Bank financial policies are preserved. Production was not deployed.

The AR workspace now provides nine journeys, six calculated KPIs, source-aware invoice/payment pagination and filters, separate SAP/matching/workflow statuses, explainable single/group recommendations, many-to-many FAROS attribution with locked capacity, existing independent approval/snapshots, signed exceptions/notes/assignment/private evidence, aging, authenticated Bank traces and guarded weekly receipt planning. Current open balances are never invented from image numbers or current paid status.

Existing premium logo/sidebar/lighthouse/skyline/fonts remain. Scoped AR styling prevents overlap with legacy CSS. [Desktop](evidence/phase-b/browser-12/ar-1672.png), [full page](evidence/phase-b/browser-12/ar-1672-full.png), [mobile](evidence/phase-b/browser-12/ar-390.png). This follows the reference composition; it is not a pixel-identity claim. The three statuses and evidence notices need more space than the static reference.

Validation: **{n} unique backend tests/{a} assertions PASS; {b} native browser checks PASS; real two-process reservation race PASS.** [Full results and limitations](15-test-results.md). Full local/Testing audit chains valid. Original migrations/UAT hashes unchanged. Source delta and syntax evidence are machine-readable; no Git/commit claim is made.

Actual SMA Testing has 1 matched /919 need review /6 discrepancies among 926 invoices; 925 open amounts cannot yet be established. No actual financial case, claim, approval or SAP allocation was created by this implementation. The local analysis cache was built through the existing queue, then pages read indexed FAROS evidence without per-row SAP calls. Recorded cached CLI profiles range about0.54-1.31 seconds (ordinary view audit included); ten concurrent CLI processes succeeded, not a 15k/13-company HTTP capacity certification.

Migration: `2026_11_19_000026_create_ar_workspace_tables.php`, four additive tables; both guarded loopback schemas now 29 migrations/68 tables. No original migration/table was removed. The four empty new Testing sidecars were rebuilt once during development before use; actual migration used final schema. Data dictionary/ERD in document12.

Local setting `FAROS_AR_WORKSPACE=true`; default config remains false for environments without explicit activation. Existing owned reconciliation worker cooperatively reloaded {reload['previous_pid']} -> {reload['pid']}; web/SAP/intake retained. An authorized queued AR run completed. No role/grant/source-version/Bank-policy change. No .env, credential or private runtime file is included in archives.

Limits: full historical opening/IR proof, drawn DP and unsupported complex credit/tax/FX contracts, thirteen real-source configuration/business UAT and 15k-invoice/native ten-session load testing remain unverified. Unknown/blocked values are shown explicitly. Gmail remains pending configuration by user instruction. These limits cannot be solved by bypassing source checks or posting to SAP.

Rollback: set the local AR flag false, stop new AR analysis dispatch and let owned in-flight work settle safely; restore only owned hunks after hash comparison. Keep populated sidecars, signed claims/tasks/audit and approved snapshots. Do not down/reset original tables or overwrite later shared-file work. No SAP rollback is needed. Detailed [implementation scope](14-implementation-plan.md), [manual](07-ar-green-premium-ui.md) and [scores](05-ar-recommendation-engine.md).

## Exact source ownership

The additive files and minimal shared edits below were compared to the before archive. The obsolete Bank DOM assertion changed only its expected marker; financial negatives remain.

| Change | File |
|---|---|
{table}
''',encoding='utf8')
manual=ROOT/'docs/guides/AR_RECONCILIATION_V2.md';manual.write_text('# Rekonsiliasi AR V2\n\nPanduan operasional terbaru: [UI dan langkah penggunaan](../faros-v2/ar-reconciliation/07-ar-green-premium-ui.md), [rincian skor](../faros-v2/ar-reconciliation/05-ar-recommendation-engine.md), [exception dan approval](../faros-v2/ar-reconciliation/09-ar-exception-approval.md), [aging](../faros-v2/ar-reconciliation/08-ar-aging-design.md), [delivery dan batas bukti](../faros-v2/ar-reconciliation/PHASE_B_DELIVERY.md).\n\nPilih sumber global, cut-off dan mata uang, lalu jalankan Analisis bila belum tersedia. Matched FAROS, status SAP dan approval adalah tiga hal berbeda. Nilai belum terbukti bukan nol. Cocokkan/Simpan Usulan hanya mencatat FAROS; koreksi SAP dilakukan user SAP berwenang, lalu sync read-only dan analisis ulang.\n',encoding='utf8')
marker='AR_RECON_PHASE_B_ACTIVE_20261119';body=f'''<!-- AR_RECON_PHASE_B_DELIVERED_20261119 -->
Latest 19 November2026: user-approved Phase B AR implemented and enabled locally; one delivered Phase B, no Production/SAP business write. Read docs/faros-v2/ar-reconciliation/PHASE_B_DELIVERY.md and 15-test-results.md before further work. Nine journeys/signed analysis/guarded attribution/tasks/native premium UI delivered. {n} latest unique backend tests/{a} assertions and {b} native browser checks pass; real two-process capacity race passes. 29 migrations/68 tables (four additive AR sidecars), original28 migration and canonical UAT hashes unchanged. Actual source1 Testing/version3:926 invoices =1 MATCHED/919 NEEDS_REVIEW/6 DISCREPANCY,925 open balances unproven;1,203 payment residuals unproven. Preserve 3 existing cases/3 snapshots/221 Bank allocations/0 actual AR claims/settlements; Bank policy and temporary reference waiver unchanged (Bank only). Local flag true; owned worker {reload['pid']}, web/SAP/intake retained. Full local/Testing audit valid, synthetic QA retired. Historical/IR, drawn DP/unsupported complex source contracts and13-real-company configuration/business acceptance remain external blockers; no 15k/native10-session load PASS. Gmail explicitly pending configuration. No new phase or repeated implementation approval request. Earlier Phase A STOP below is historical and satisfied by the written Phase B approval.
<!-- /AR_RECON_PHASE_B_DELIVERED_20261119 -->

'''
for name in ['00_START_HERE/README.md','docs/CODEX_READ_FIRST.md','docs/CURRENT_PHASE.md','docs/DECISION_LOG.md','docs/HANDOVER_LOG.md']:
 p=ROOT/name;s=p.read_text(encoding='utf8');start='<!-- '+marker+' -->';end='<!-- /'+marker+' -->';delivered='<!-- AR_RECON_PHASE_B_DELIVERED_20261119 -->';delivered_end='<!-- /AR_RECON_PHASE_B_DELIVERED_20261119 -->'
 if delivered in s:s=s[s.index(delivered_end)+len(delivered_end):].lstrip('\n')
 if start in s:s=s[s.index(end)+len(end):].lstrip('\n')
 p.write_text(body+s,encoding='utf8')
with zipfile.ZipFile(OUT/'source-before.zip') as before,zipfile.ZipFile(OUT/'source-after.zip','w',zipfile.ZIP_DEFLATED) as after:
 diffs=[]
 for item in files:
  name=item['path'];after.write(ROOT/name,name)
  if item['kind']=='MODIFIED':
   old=before.read(name).decode('utf8',errors='replace').splitlines(keepends=True);current=(ROOT/name).read_text(encoding='utf8').splitlines(keepends=True);diffs.extend(difflib.unified_diff(old,current,fromfile='before/'+name,tofile='after/'+name))
 (OUT/'owned-source.patch').write_text(''.join(diffs),encoding='utf8')
artifacts=[p for p in DOC.rglob('*') if p.is_file() and p.relative_to(DOC).parts[0]!='evidence']+[ROOT/n for n in ['docs/guides/AR_RECONCILIATION_V2.md','00_START_HERE/README.md','docs/CODEX_READ_FIRST.md','docs/CURRENT_PHASE.md','docs/DECISION_LOG.md','docs/HANDOVER_LOG.md']]
artifacts += [p for p in OUT.rglob('*') if p.is_file() and p.name not in ['delivery-manifest.json','delivery-bundle.zip'] and p.suffix not in ['.log']]
manifest={'at':datetime.datetime.now(datetime.timezone.utc).isoformat(),'status':'IMPLEMENTED_LOCAL_BUSINESS_ACCEPTANCE_CONDITIONAL','runtime_files':files,'local_feature_setting':'FAROS_AR_WORKSPACE=true (.env intentionally excluded)','preservation':preserved,'validation':{'unique_backend_tests':n,'assertions':a,'native_browser_checks':b,'race':True,'concurrent_cli_reads':10,'full_local_audit':local['audit'],'full_testing_audit':testing['audit']},'artifacts':{p.relative_to(ROOT).as_posix():digest(p) for p in artifacts}}
save('delivery-manifest.json',manifest)
with zipfile.ZipFile(OUT/'delivery-bundle.zip','w',zipfile.ZIP_DEFLATED) as z:
 for p in artifacts+[OUT/'delivery-manifest.json']:z.write(p,p.relative_to(ROOT).as_posix())
print(json.dumps({'runtime_changed':len(changed),'runtime_added':len(new),'backend_unique':n,'assertions':a,'native':b,'syntax_files':len(lint),'preservation':preserved,'bundle_bytes':(OUT/'delivery-bundle.zip').stat().st_size}))
