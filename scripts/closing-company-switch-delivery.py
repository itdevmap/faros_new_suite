from pathlib import Path
import json,hashlib,difflib,re,subprocess,xml.etree.ElementTree as ET,datetime
ROOT=Path(__file__).resolve().parent.parent; OUT=ROOT/'docs/evidence/closing/2026-12-23/company-switch-01'
assert not (OUT/'completion.json').exists()
release=json.loads((OUT/'release-global.json').read_text());assert all(t['status']=='READY' and t['report']['cfReady'] and t['report']['cashReconciled'] for t in release['tasks'])
r=ET.parse(OUT/'regression-final.xml').getroot();cases=list(r.iter('testcase'));assert not list(r.iter('failure')) and not list(r.iter('error'))
backend=len(cases);assertions=sum(int(c.get('assertions',0)) for c in cases)
audit=json.loads((OUT/'access-audit-complete.json').read_text());assert audit['all_authenticated']
stable=json.loads((OUT/'browser-stable.json').read_text());related=json.loads((OUT/'browser-related-final.json').read_text());assert all(x['passed'] for d in [stable,related] for x in d['checks'])
control=json.loads((OUT/'actor-lock-http.json').read_text());assert control['passed']
checks={c['name'] for d in [stable,related] for c in d['checks']}
companies=[]
for t in release['tasks']:
 name=t['company'];g=[x['ready_render_seconds'] for x in stable['timings'] if x['company']==name];s=[x['seconds'] for x in related['timings'] if x['company']==name and x['action'].startswith('source-') and x['action']!='source-operating-detail'];detail=next(x['seconds'] for x in related['timings'] if x['company']==name and x['action']=='source-operating-detail')
 companies.append({'company':name,'company_id':t['scope']['ids'][0],'global_switch_seconds':g,'exact_source_switch_seconds':s,'detail_seconds':detail,'report':t['report']})
summary={'at':datetime.datetime.now(datetime.timezone.utc).isoformat(),'status':'CLOSING_COMPANY_SWITCH_VERIFIED_PREPARED_SCOPES','companies':companies,'missing':release['missing'],'backend_tests':backend,'assertions':assertions,'browser_checks':len(checks),'held_actor_post_seconds':control['elapsed_seconds'],'authenticated_access_audits':audit['expected'],'migrations_ran':42,'schema_change':False,'sap_business_or_configuration_writes':0,'official_sap_report_matched':False,'financial_approval':False,'cold_or_arbitrary_traffic_sla':False}
(OUT/'result-summary.json').write_text(json.dumps(summary,indent=2))
review='''# Closing company-switch performance — 23 December 2026

User-authorized maintenance of Closing company/global-source switching across every active company; no phase or UAT advancement. Final actual authenticated native HTTP/browser verification on prepared November2026 Production scopes: SMA/PMI/MAP global switches2.534–3.214seconds; exact-source switches2.400–3.333seconds; transaction detail1.730–2.126seconds. Timers start before actual Apply Global submit and stop when the verified report is rendered. A fast302/202 is not reported as a ready financial result. PTI, explicitly deferred by the user, has no active source; its unavailable state renders1.219seconds without an infinite preparation indicator. All-company selection preserves PTI and correctly refuses an invented all-scope total.

## Causes and implemented repair

The loopback /up endpoint repeatedly returned0bytes/timeouts of5–8seconds independently of Closing. Legacy artisan serve restarted its web child immediately after .env changes at14:57:47 and15:39:09WIB; old socket ownership remained under an absent web process. Cooperative dashboard/display/SAP worker drain released the socket and restored HTTP. Recurrence after the second configuration change confirms the reload connection failure; the exact inherited handle origin was not traced. After all three workers/supervisors drained normally, the precisely verified legacy web parent26504 and child28904 were replaced with detached PHP web27220 using the established FAROS launcher approach, on the same8871URL, without the automatic reload wrapper. No worker tree kill, queue/cache purge, financial mutation or memory/pool increase occurred. Original sessions/database/source state remain.

Closing's original-integrity cache previously scanned every raw storage row even when an authenticated original was unchanged. ClosingPublicationIntegrity now binds its first full canonical authentication to fresh snapshot/run/source/audit/key/reader/runtime metadata and the existing parent-derived append-only generation fence, including MAX+COUNT and storage mutations. A generation alone never proves content. Every noncash row participates; unsigned appends, malformed child namespaces, storage transitions and source changes invalidate reuse. A missing generation contract keeps raw identity scans; missing immutable/audit guards keeps canonical full reading. New publications still receive full original authentication. No source evidence or validation check is bypassed.

ClosingDisplay READY report retention changes900 to14400seconds, matching the existing CF projection lifetime. Fresh authorization and exact dependency versions still precede every cache read, so relevant publications/configuration/source/row/permission changes invalidate immediately. Nonreport900seconds and failure60seconds remain. This reduces repeated history preparation when returning to companies after15minutes.

A further native source-repeat observation took7.027seconds: context.update alone4.701seconds/4.600seconds SQL, followed by report1.524seconds. Its synchronous positive workspace audit waited for the actor lock used during publication. Only operational changes returning to Closing now persist an encrypted durable RecordClosingSourceAudit receipt on the existing database/display queue before session application/redirect. The original workspace/source_context.changed action, actor/company/request ID, observed time and context checksum are retained in the canonical signed stream. Authenticated idempotent replay and normal retry/failed-job retention prevent silent loss or duplication; later revocation cannot erase an earlier event. Other menus and all rejections retain synchronous auditing. A controlled unchanged actor row lock now allows the real POST to return302 in0.394seconds while the lock remains held, with its eventual audit authenticated.

```mermaid
flowchart LR
 Apply[Global company apply] --> Scope[Fresh source and company authorization]
 Scope --> Receipt[Durable encrypted existing-queue audit receipt]
 Receipt --> Redirect[Session and redirect]
 Redirect --> Version[Fresh exact report version]
 Version --> Ready[Encrypted verified prepared report]
 Version -->|missing or changed| Worker[Existing bounded display worker]
 Worker --> Original[Full original proof or exact unchanged proof fence]
 Original --> Ready
 Receipt --> Audit[Canonical signed workspace event]
```

## Evidence and focused impact

'''+f'{backend} current backend cases/{assertions} assertions pass; {len(checks)} unique final native browser checks pass, plus the controlled held-actor HTTP proof. All {audit["expected"]} selected real read/context events authenticate. Tests cover source/permission/currency/cutoff isolation, raw-vs-fenced proof fallback, parent namespace, storage mutation and late-commit COUNT, complete original verification, CF/P&L/Trend arithmetic and detail parity, report expiry, encrypted durable receipts/replay, invalid actions/fields, revocation and synchronous other-menu/rejection behavior. Final source identities remain unchanged and42 local/testing migrations are retained; no schema/ERD migration is owned. Screenshots browser-stable.png and browser-missing-source-final.png were visually reviewed with the Green Premium design retained. No owned CSS/JS/Blade change.\n\n'+'''The initial measurements are retained: global first preparations510.691seconds(SMA),408.520seconds(PMI) and21.172seconds(MAP); an early SMA repeat38.444seconds followed a new publication. Initial exact-source first preparations39.429/62.768/46.094seconds and the7.027second synchronous-audit repeat are not hidden. The initial related browser's PTI check mistakenly waited for an invisible JSON script to become visible; the corrected attached-state check passes without changing the product. Preparation of new/changed/expired data, arbitrary traffic and host scheduling are outside the measured prepared-scope five-second result. Cached output is never relabelled as an official SAP report match.

A concurrent P&L task changed closing.php/ClosingPnlNamePolicy at15:34:10 and private deployment settings at15:39:09. Its changes are preserved. An owned long-lived diagnostic observer with pre-change config produced obsolete versions and was stopped after exact PID/command verification; fresh-process observations replace it, while original observations remain. Workers were cooperatively refreshed to current code/config. The final regression includes the concurrent policy's newly added cases. During regression the host's existing memory guard temporarily paused read-worker starts; ten access receipts remained durable in jobs. Once test memory was released, all34 audits authenticated. No memory guard was disabled or enlarged.

## Manual, ownership and rollback

Open http://127.0.0.1:8871/closing, choose an available company and operational source, then Apply Global. Prepared company scopes now render in the timings above. A source/config/publication change still requires legitimate verification; PTI and other missing/ambiguous sources show explicit blockers. Do not include PTI silently, invent balances, classify unknown CF or claim intercompany elimination. Finance/official report acceptance remains separate.

Owned runtime hunks: ClosingPublicationIntegrity.php, ClosingDisplay.php and Closing-only positive-audit block in GlobalSourceController.php; new RecordClosingSourceAudit.php; focused ClosingReportTest/ClosingDisplayTest additions; own marked guide/architecture block, review and diagnostics. All other dirty changes, concurrent P&L defaults/name policy, prior source/controller/view logic and sealed evidence are preserved. See protected-work/foreign-current/prior-evidence artifacts and owned.patch. Prior sealed evidence569 artifact hashes remain identical.

Rollback only owned.patch in reverse with whitespace tolerance; never restore full preimages over shared work. Keep RecordClosingSourceAudit available until every previously persisted receipt/retry has been processed, and retain its signed events, all source/generation history and existing schema. No down migration, source reset or audit deletion. Keep the stable detached web launcher behavior; do not restore the legacy automatic reload wrapper. Handover is appended as bytes with its prior prefix verified. Evidence here is engineering verification, not Finance approval or official SAP reconciliation.
'''
scope_copy=OUT/'scope-before-delivery.md'
if not scope_copy.exists():scope_copy.write_bytes((ROOT/'docs/reviews/CLOSING_COMPANY_SWITCH_20261223.md').read_bytes())
(ROOT/'docs/reviews/CLOSING_COMPANY_SWITCH_20261223.md').write_text(review,encoding='utf8')
# Build rollback bases only from the task's actual source hunks and marked docs.
paths=['faros-app/app/Services/Closing/ClosingPublicationIntegrity.php','faros-app/app/Services/Closing/ClosingDisplay.php','faros-app/app/Http/Controllers/GlobalSourceController.php','faros-app/tests/Feature/ClosingReportTest.php','faros-app/tests/Unit/ClosingDisplayTest.php','docs/guides/CLOSING.md','docs/architecture/CLOSING_REPORTS.md']
patch=''
for name in paths:
 current=(ROOT/name).read_text()
 if name.startswith('docs/'):
  base=re.sub(r'\n*<!-- CLOSING_COMPANY_SWITCH_20261223 -->.*?<!-- /CLOSING_COMPANY_SWITCH_20261223 -->\n*','\n',current,flags=re.S)
 else:base=(OUT/'preimages'/name).read_text()
 patch+=''.join(difflib.unified_diff(base.splitlines(True),current.splitlines(True),fromfile='a/'+name,tofile='b/'+name))
(OUT/'owned.patch').write_text(patch,encoding='utf8')
p=subprocess.run(['git','apply','--reverse','--check','--ignore-whitespace',str(OUT/'owned.patch')],cwd=ROOT,capture_output=True,text=True)
(OUT/'rollback-check.json').write_text(json.dumps({'exit_code':p.returncode,'stderr':p.stderr},indent=2));assert p.returncode==0,p.stderr
# Byte append only; preserve any concurrent appended handover material.
p=ROOT/'docs/HANDOVER_LOG.md';old=p.read_bytes();prefix=json.loads((OUT/'handover-prefix.json').read_text());assert hashlib.sha256(old[:prefix['length']]).hexdigest()==prefix['sha256']
marker=b'<!-- CLOSING_COMPANY_SWITCH_20261223 -->';assert marker not in old
block=f'''\n\n<!-- CLOSING_COMPANY_SWITCH_20261223 -->
23December2026 user-authorized Closing company-switch performance repair. Repeated loopback /up timeout tied to legacy artisan serve automatic reload after configuration changes: all managed workers drained normally, exact old web parent/child replaced by stable detached web on8871, then existing workers resumed. No forced worker kill, pool/memory increase, purge or source reset. Original-integrity full first verification now reused under fresh parent-bound append-only MAX+COUNT/storage fences and exact metadata; fallback/negative checks retained. READY report retention4h with fresh ACL/version each read; detail/failure lifetimes unchanged.

Closing-only operational Global Apply positive audit now commits encrypted durable source-context receipt before session/redirect, canonical signed/idempotent workspace event retained; other menus/rejections unchanged. Native repeat before fix7.027s included4.701s POST actor wait; controlled held-actor POST now0.394s and authenticated. Final prepared actual native HTTP: global company switch2.534–3.214s, exact source2.400–3.333s, detail1.730–2.126s across SMA/PMI/MAP; PTI missing1.219s/no infinite wait and all-company missing member preserved. First/changed-snapshot preparation remains separate; initial510.691/408.520s and first-context cold observations retained, no arbitrary/cold5s SLA.

{backend} current focused backend cases/{assertions} assertions, {len(checks)} final unique native browser checks plus lock proof PASS; all{audit['expected']} selected access/context events authenticated. Existing memory guard briefly deferred ten durable receipts during test memory use, then all processed. Schema unchanged42migrations; monetary results unchanged, no official SAP MATCHED/Finance approval/UAT/phase promotion. SAP remains read-only.

Concurrent P&L config/policy/private default changes preserved; old diagnostic observer alone stopped after PID/command proof and worker reload stayed cooperative. Owned hunks/job/tests/docs plus reverse-checked owned.patch and569 unchanged prior sealed artifact hashes recorded in docs/evidence/closing/2026-12-23/company-switch-01/. Review docs/reviews/CLOSING_COMPANY_SWITCH_20261223.md; manual docs/guides/CLOSING.md; relationship diagram in review/architecture. Rollback owned hunks only; retain receipt processor until queued retries finish and all source/generation/audit history. Handover appended as bytes with prior prefix verified. No new phase or implementation approval gate.
<!-- /CLOSING_COMPANY_SWITCH_20261223 -->
'''.encode()
with p.open('ab') as f:f.write(block)
assert p.read_bytes()[:len(old)]==old
# Last manifest is prepared after every mutable diagnostic has stopped.
files=paths+['faros-app/app/Jobs/RecordClosingSourceAudit.php','docs/reviews/CLOSING_COMPANY_SWITCH_20261223.md','docs/HANDOVER_LOG.md']+[str(p.relative_to(ROOT)).replace('\\','/') for p in (ROOT/'scripts').glob('closing-company-switch-*')]
files+=[str(p.relative_to(ROOT)).replace('\\','/') for p in OUT.rglob('*') if p.is_file() and p.name not in ['delivery-manifest.json','completion.json']]
manifest={'status':summary['status'],'files':{n:hashlib.sha256((ROOT/n).read_bytes()).hexdigest() for n in sorted(set(files))},'schema_change':False,'migrations_ran':42,'validation':{'tests':backend,'assertions':assertions,'browser_checks':len(checks),'authenticated_audits':audit['expected']},'financial_approval':False,'official_sap_report_matched':False,'sap_business_or_configuration_writes':0}
(OUT/'delivery-manifest.json').write_text(json.dumps(manifest,indent=2))
print(json.dumps({'tests':backend,'assertions':assertions,'browser_checks':len(checks),'manifest_files':len(manifest['files']),'rollback_check':0}))
