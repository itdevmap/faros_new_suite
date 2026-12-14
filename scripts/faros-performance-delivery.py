"""Assemble this task's evidence and documentation. No database/service mutation."""
from pathlib import Path
import datetime, difflib, hashlib, json, math, statistics, xml.etree.ElementTree as ET

ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/faros-v2-performance/2026-12-12/implementation'
DOC=ROOT/'docs/faros-v2/performance'
def read(path): return json.loads(path.read_text(encoding='utf-8-sig'))
def latest(pattern): return max(OUT.glob(pattern),key=lambda p:p.stat().st_mtime)
def sha(path): return hashlib.sha256(path.read_bytes()).hexdigest()
def stats(values):
    ordered=sorted(values)
    return dict(n=len(values),minimum=min(values),median=statistics.median(values),p95=ordered[math.ceil(.95*len(values))-1],maximum=max(values))

bench_path=next(p for p in sorted(OUT.glob('benchmark-*.json'),key=lambda p:p.stat().st_mtime,reverse=True) if read(p)['sample_count']==30)
bench=read(bench_path); browser=read(OUT/'browser/results.json'); scale=read(OUT/'scale/results.json'); matching=read(OUT/'scale/matching-results.json')
before=read(OUT/'state-160506.json'); after_path=latest('state-*.json'); after=read(after_path)
preservation={k:before['preservation'][k]==v for k,v in after['preservation'].items()}
assert all(preservation.values()),'Financial/security delta needs explicit investigation'
assert browser['failure'] is None and browser['qa_retired'] and all(x['passed'] for x in browser['checks'])
assert matching['passed'] and matching['qa_retired'] and scale['qa_retired'] and all(x['passed'] for x in scale['checks'])
cases={}; suites=[]
for path in sorted((OUT/'regression-final').glob('*.xml')):
    tree=ET.parse(path); suites.append(path.relative_to(OUT).as_posix())
    for case in tree.iter('testcase'):cases[(case.attrib.get('classname'),case.attrib['name'])]=case
failed=[key for key,c in cases.items() if c.find('failure') is not None or c.find('error') is not None]
skipped=[key for key,c in cases.items() if c.find('skipped') is not None]
assert not failed and not skipped,'Unresolved regression result'
assert len(suites)==31,'Focused regression run incomplete'
assert len(bench['samples'])==30 and all(s['ready'] and not s['error'] and s['full_metadata_scans']==1 and s['raw_payload_queries']==0 for s in bench['samples'])
assert {s['financial_analysis_hash'] for s in bench['samples']}=={'a41be96dbd0b1bae23a4ecb76a25a4f9a3b6c9c44fe6e02ad461ba8011bb3a09'}
assert {s['overview_hash'] for s in bench['samples']}=={'8e16da2cfcef36f12279a71782b51c44cb5801d400b4057384b0ec0010714a9d'}
assert all(not w['metadata']['busy_until'] and w['health']['running'] and w['supervisor']['running'] for w in read(latest('maintenance-state-*.json'))['workers'].values())
index=read(latest('index-local-*.json')); rollback=read(latest('index-testing-*.json'))
assert rollback.get('owned_index_down_verified') and rollback.get('owned_index_up_verified') and rollback.get('migration_history_unchanged')
summary={'at_utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'benchmark_file':bench_path.name,'controller_seconds':stats([s['seconds'] for s in bench['samples']]),
    'browser_http_ms':stats([s['ms'] for s in browser['authenticated_http_samples']]),'browser_checks':len(browser['checks']),
    'regression':{'unique_tests':len(cases),'assertions':sum(int(c.attrib.get('assertions',0)) for c in cases.values()),'failed':len(failed),'skipped':len(skipped),'suites':suites,
    'classes':{name:sum(k[0]==name for k in cases) for name in sorted({k[0] for k in cases})}},
    'scale_checks':len(scale['checks']),'scale_p95_seconds':scale['p95_seconds'],'matching_rows_per_second':matching['rows_per_second'],
    'preservation':preservation,'final_state_file':after_path.name,'migrations':after['migrations'],
    'limitations':['Local Windows development server; no external Production deployment','Two concurrent independent browser sessions only; no 5/10-user capacity certificate','No Windows boot service/reboot or Unix PCNTL hard timeout certification','Normal SAP sync uses activity lease; no new durable checkpoint','No real SAP outage/load test or business UAT','No isolated before/after index write-throughput benchmark']}
actual_jobs=[]
for log in (ROOT/'faros-app/storage/logs').glob('performance-*.log'):
    for line in log.read_text(encoding='utf8').splitlines():
        if '] local.INFO: faros.performance ' not in line:continue
        try:entry=json.loads(line[line.index('{'):])
        except (ValueError,json.JSONDecodeError):continue
        if entry.get('event')=='job.completed' and entry.get('processing_type')=='App\\Jobs\\WarmBankWorkspaceProjection' and entry.get('account_id')==3 and entry.get('started_at','')>='2026-12-12T17:26:00':actual_jobs.append(entry)
(OUT/'actual-display-job-telemetry.json').write_text(json.dumps({'scope':'Observed local account3 warm preparation after core fix; older event has null producer scope fields before final enrichment','events':actual_jobs},indent=2),encoding='utf8')
summary['actual_display_job_events']=len(actual_jobs)
phase_a=read(OUT.parent/'runtime-155400.json')
summary['historical_failed_jobs_retained']={r['uuid'] for r in phase_a['failed_jobs']}=={r['uuid'] for r in after['failed_jobs']}
assert summary['historical_failed_jobs_retained']
(OUT/'verification-summary.json').write_text(json.dumps(summary,indent=2),encoding='utf8')

ev='../../evidence/faros-v2-performance/2026-12-12/implementation/'
common=f"""**Status terbaru — 13 Desember 2026: Phase A/B/C selesai untuk perbaikan lokal yang diotorisasi melalui ‘jalankan semua phase’.** Deployment server Production tetap terpisah. Bagian Phase A di bawah dipertahankan sebagai catatan historis, bukan status pekerjaan terkini.

Hasil final: {len(cases)} automated tests / {summary['regression']['assertions']} assertions, {len(browser['checks'])} native browser checks dan {len(scale['checks'])} scale checks PASS. Bukti utama: [ringkasan mesin]({ev}verification-summary.json), [hasil performa](10-performance-test-results.md), [regresi](11-regression-test-results.md), [manual](../../guides/FAROS_PERFORMANCE_AND_WORKERS.md), [arsitektur/ERD](../../architecture/FAROS_PERFORMANCE_RUNTIME.md). Technical Testing bukan business UAT/live SAP certification.
"""
sections={
'01':"""Akar lambat yang terbukti ialah tujuh full ordered metadata scans atas 34.268 row snapshot dalam satu request, ditambah validasi publikasi/proof berulang. Index sebelumnya membutuhkan payload/table lookup dan filesort. Worker aktif dan antrean awal kosong; tidak ada bukti SAP dipanggil saat render. Fatal historis 30/60 detik tetap tidak dapat seluruhnya diatribusikan ke URL tertentu karena tidak memiliki correlation ID.

Perbaikan: covering index, full digest sekali dalam consistent display scope, reuse publication/opening-proof hanya selama scope, serta penguatan job display existing. Semua source/permission/cutoff/hash/finance checks tetap; next request menghitung full digest lagi. Cold web read tidak membangun raw source; job existing menyiapkan cache terverifikasi. Tidak menaikkan PHP/web/proxy timeout. Risiko lifecycle Windows ditangani terpisah dengan penjaga dan owner-bound lease, dengan batas hard-timeout/reboot yang masih menjadi gate Production.
""",
'02':f"""| Endpoint / flow | Hasil sesudah perbaikan | Batas bukti |
| --- | --- | --- |
| Exact account3/source2/snapshot3841020c/cutoff12Dec controller+Blade | 30 ready reads; p95 {bench['p95_seconds']:.3f}s; 298SQL/read; 1full metadata scan; 0raw payload queries | Local actual retained data, bukan authenticated HTTP server Production |
| Authenticated Bank-to-GL GET | 30 HTTP200 ready; p95 {browser['authenticated_http_p95_ms']:.1f}ms | Synthetic Testing native Chrome / satu pengguna |
| GET refresh / filters / pagination | Native pending→ready, failure/retry, duplicate GET guard, old revision discard PASS; scale 30 repeated paging reads PASS | Bukan latency certificate untuk setiap endpoint summary/opening |
| GET /sap/worker/status | Authorized admin200, unauthorized403; infrastructure allowlist PASS | Panel read-only; tidak memicu SAP atau matching |
| SAP sync/business endpoints | Focused fake transport/namespace/atomicity regression PASS | Tidak mengirim actual SAP sync dari diagnostic/benchmark task |

Shared summary/company movement changes dari pekerjaan paralel dipertahankan. Angka Phase A di bawah adalah baseline sebelum perbaikan, bukan hasil terbaru.
""",
'03':"""Worker database existing tetap satu SAP dan satu rekonsiliasi. Antrean `sap` dan `bank_matching,reconciliation_batches`; retry_after900s tidak dinaikkan. Existing display job timeout480s/tries1/unique900s/build lock600s. Worker process512MiB, recycle384MiB/3600s, nominal worker timeout600s. Intake supervisor existing dipertahankan.

Penjaga detached memakai exclusive lock per runtime/database/kind; menunggu worker existing, restart setelah recycle/crash, bounded backoff dan circuit5failures/600s; stop kooperatif. Aktivitas DB/SAP memperbarui reservation setiap minimal15s lewat koneksi independen transaksi finance, dengan compare id+old reserved_at+attempt. Owner lama tidak boleh ack/release reservation penerus. Queued/fresh SAP delivery dilindungi dari stale-recovery. Actual browser worker mengonsumsi job, gagal saat izin dicabut dan sukses setelah retry hanya UUID fixture miliknya. Native child recycle/crash/circuit/duplicate-lock tests dan idle local cooperative reload PASS.

Windows tanpa PCNTL belum memiliki preemptive hard timeout. Normal SAP sync panjang menggunakan renewed activity lease dan bounded transport/page/record/spool existing; tidak ditambahkan durable resume checkpoint. Tidak memasang boot service/menjalankan reboot/scheduler test. Startup FAROS memastikan penjaga saat aplikasi dijalankan; deployment owner tetap harus menguji boot service dan timeout target OS. Tidak retry-all, membuang failed jobs historis atau membunuh worker aktif.
""",
'04':f"""Alur final: GET → izin/source terkini → consistent display transaction → full ordered metadata digest sekali → current publication/finance/proof validation → existing encrypted projection. Bila valid, render hasil+freshness; bila cold, render pending dan dispatch existing unique display job setelah commit → worker full-verifies/builds/audits → bounded visible GET mengganti display/header. Tidak menjalankan matching ulang, sync SAP, approval atau financial allocation dari page read.

Prepared result mempunyai `prepared_at` tambahan; UI memisahkan waktu persiapan, waktu snapshot SAP dan jumlah baris. Unknown tidak menjadi nol. Hasil scope/versi lama tidak dijadikan current. Native selectors/pagination dan mint-green UI retained; [diagram final](../../architecture/FAROS_PERFORMANCE_RUNTIME.md), [desktop]({ev}browser/ready-desktop.png), [mobile]({ev}browser/ready-mobile.png).
""",
'05':f"""Migration additive `2026_12_12_000002_index_bank_display_row_identity`: non-unique BTREE `(sap_snapshot_id,id,object_type,company_id,sap_data_source_id,environment,company_db,version_hash)`. Applied only exact loopback local/Testing schemas; 34→35 migrations, no old migration removed. EXPLAIN selects `sap_rows_display_identity`, `Using index`, no filesort. Original metadata digest preserved exactly; 34.268row scan 2.370s→0.198s. Ready request7→1full metadata scans. Query estimates are not actual row counts.

Local index allocation stats: {next(s['stat_value'] for s in index['index_size_stats'] if s['stat_name']=='size')} pages × {index['innodb_page_size']}bytes (approx {next(s['stat_value'] for s in index['index_size_stats'] if s['stat_name']=='size')*index['innodb_page_size']/1048576:.2f}MiB), across the existing table. Testing seed15.002canonical bank rows/60accounts completed with index present; this does not establish isolated before/after SAP-row write throughput. Target-server storage/write/DDL lock impact remains deployment gate. Testing owned-index down/up verified; migration history unchanged; no source/finance rows removed.

Rejected alternative: server-side SHA aggregation3.409s; session limit restored, no use in runtime. No count/max trust shortcut, trigger/grant relaxation, long-lived publication trust, slowlog enable or global DB timeout change. Immutable UPDATE/DELETE triggers and no-DDL runtime grants retained. Full hash/new-row/source/rollback/signature/revocation negatives PASS. [Dictionary/relationship](../../architecture/FAROS_PERFORMANCE_RUNTIME.md).
""",
'06':"""Bank display still consumes local authenticated snapshots; no SAP business HTTP during render/benchmarks. SapClient gains duration/activity instrumentation around existing bounded transport; endpoint policy, GET-only business reads, Login/Logout exception, TLS/source binding, adaptive pagination/size/page/record/spool limits and atomic publication remain. No full-period sync-on-open, provider write or concurrency increase.

Focused tests verify transient503 retry, source change discarding results, invalid/oversized/duplicate/cutoff payload rejection, complete publication and prior snapshot preservation. SAP delay/outage tests use fake transport; no live outage/actual SAP latency claim. Windows owner lease mitigates re-reservation of active long sync but is not a new durable checkpoint or Linux600s timeout guarantee.
""",
'07':"""| Scope | Final implementation | Relevant ownership |
| --- | --- | --- |
| B1 | Transaction-limited full digest and publication/proof reuse; additive covering index | BankDisplayReadScope,SnapshotEvidence,provider,Projection,Controller,migration |
| B2 | Existing unique display job scope across actors+source/code/version;480s budget/600s build/900s unique;freshness metadata | WarmBankWorkspaceProjection,Projection,BankGlAnalysis,Blade |
| B3 | Fixed-command exclusive detached supervisors, bounded restarts/cooperative stop, owner/attempt activity lease, safe stale recovery | ManagedWorkerSupervisor/Launcher/JobLease,console/runtime routes,SapClient,START |
| B4 | Shared GET poll lifecycle; hidden/detached/source/pagehide abort; bounded attempts/timeout/manual retry | display-poller,bank-gl-analysis,bank-summary-refresh,bank-gl-opening,sap-v3 |
| B5 | Request/fatal/job allowlist timing, bounded private metrics, authorized existing admin panel | RequestIdentifier,OperationalTelemetry,provider,SapWorkerControl,sap-worker Blade |

No new matching engine or financial arithmetic. B2 retains full next-request metadata verification rather than a cheap count/max trust stamp. B3 uses activity reservation renewal rather than aborting legitimate long SAP sync; durable checkpoint/OS hard timeout/reboot remain explicitly unverified. Exact changed files/hashes/contextual patch: implementation/owned-files.json and owned.patch in evidence. Rollback only owned contextual hunks, cooperative idle reload and owned-index down when safe; preserve all parallel work/history.
""",
'08':"""Focused implementation/regression covers Bank-to-GL/header/company overview; shared Matching/manual/partial/capacity/approval; SAP sync/opening/workers; AR/AP source readers; intake/scan/parse integrity; Working Capital bank/source/cutoff; session/global source; admin authorization and snapshot read budget. [Final ledger](11-regression-test-results.md) and machine summary enumerate executed classes. No unrelated full application sweep and no canonical UAT edits.

Shared SnapshotEvidence/provider/telemetry affect cross-module reads and queues; therefore the dependency suites were actually run, not inferred from UI. Financial state and security grants on local actual data have full-row fingerprints identical across 12 tracked tables. Synthetic Testing fixture history is retained but identities retired; it is not actual SAP/business UAT. External Production, boot service and larger concurrent load remain separate.
""",
'09':"""User approval ‘jalankan semua phase’ authorized sequential B/C within existing business phase. B1–B5 are implemented and C verification completed locally. Added index was selected from measured EXPLAIN/scan evidence after rejecting slower aggregation; only loopback local/Testing applied. One new additive migration; no table/column/FK change, no runtime grant change.

Runtime ownership is recorded by fresh preimages and owned.patch/owned-files.json; planned files whose bytes did not change are excluded. Parallel Controller/WorkspaceSummary/company movement changes retained. No reset/checkout of dirty tree, queue/cache cleanup, approval mutation or real SAP call. User manual, ERD/data dictionary, screenshots, audit coverage, benchmark/test evidence and final handover provided. Deployment checklist remains open for target server.

Rollback: review current hashes and merge contextual owned hunks from evidence, preserve intervening work; stop/reload managed processes only when idle and exact identity verified; Testing index down/up tested, drop only new index when safe. Do not delete old migration records, source rows, audits, failed-job history or financial decisions.
""",
'10':f"""| Workload | Before | Final actual | Evidence / scope |
| --- | --- | --- | --- |
| Exact account3/source2 read |29.040s and28.716s, two samples |30ready reads p95 **{bench['p95_seconds']:.3f}s**, median {summary['controller_seconds']['median']:.3f}s, min {summary['controller_seconds']['minimum']:.3f}s, max {summary['controller_seconds']['maximum']:.3f}s | [{bench_path.name}]({ev}{bench_path.name}); local controller+Blade, not HTTP |
| Metadata |7×34268row visits/request; scan2.370s |1full scan/ready read; isolated0.198s; exact digest preserved | [EXPLAIN/digest]({ev}metadata-probe-160742.json) |
| SQL / raw / memory |407/515SQL,0raw,42MiB baseline |298SQL/read,0raw,46MiB peak in30-read process | Same scope; no query/bind payload in evidence |
| Cold actual read |Not measured separately before |0.864s,pending,0raw queries | [cold]({ev}benchmark-170047.json); cache build measured separately |
| Native authenticated ready GET |No before HTTP benchmark |30×HTTP200;p95 **{browser['authenticated_http_p95_ms']:.1f}ms**, no timeout | [browser/results]({ev}browser/results.json), synthetic Testing |
| Two independent concurrent sessions |Not measured before |{', '.join(str(round(s['ms'],1))+'ms' for s in browser['two_session_concurrent_reads'])};both200/ready | Two users only; single CLI web server can serialize requests |
| Actual database display job after selected retry |Not measured before |{browser['actual_worker']['seconds']:.3f}s;queue consumed,signed proof | Own Testing queue; worker failure/UUID retry preserved |
| Scale read |Actual local only4companies/15accounts |13companies/60accounts/{scale['canonical_rows']}canonical rows;all60readers verified;30paging reads p95 **{scale['p95_seconds']:.3f}s** | [scale/results]({ev}scale/results.json);synthetic/single CLI reader |
| Matching throughput sample |No comparable baseline |{matching['processed']}rows/{matching['matching']['seconds']:.3f}s = **{matching['rows_per_second']:.3f}rows/s** | [matching-results]({ev}scale/matching-results.json);one owned account/direct existing engine,no final allocation |

Nearest-rank p95=ceil(.95*n); all30 raw samples retained. Two pre-fix samples do not define a baseline p95. Full financial analysis hash matches `a41be96d…a09` after removing only additive prepared_at; company overview hash matches `8e16da2c…a9d`. Full-row hashes for12local source/finance/security tables unchanged. No actual SAP HTTP in diagnostic/load scripts.

Target <3s achieved for these measured local/synthetic ready workloads, not a Production SLA. Actual local preparation observed27.544s/3188GLlines,1squeuewait,0SAPms; [job telemetry]({ev}actual-display-job-telemetry.json). This heavy preparation stays in the worker. Older event has null producer scope fields; final native check proves enriched company/source/hash/period on the current job. Queue-wait precision is one second because database timestamps are integer epoch seconds. Windows PHP8.5.10/MySQL8.4.3 localhost; focused Testing suites were active on the same host during actual controller reads. No5/10-user capacity or live SAP outage benchmark; no isolated index write delta. Direct matching sample is not actual queue throughput. Initial native attempt failed on timestamp string formatting (fixed), intermediate reuse assertion failed on nested-commit invalidation (fixed), one overlapping own test process interrupted and CDP context invocation failed (fixed); failed artifacts retained, not counted as passes.
""",
'11':f"""Final automated result **{len(cases)}unique tests / {summary['regression']['assertions']}assertions PASS**,0failed/0skipped, from31focused suites run sequentially with direct PHP512MiB and per-suite JUnit/logs;31native browser checks and6scale checks PASS. Counts deduplicate classname+testname; repeated earlier runs are not added. [Suite evidence]({ev}regression-final/progress.json), [machine summary]({ev}verification-summary.json).

| Requested test | Result in tested scope | Evidence / qualification |
| --- | --- | --- |
| TEST01ready/no rematching |PASS |30actual reads,0raw/finance mutation; exact hashes; BankGlAnalysis negative |
| TEST02background usable |PASS |Native pending/controls/GET refresh; no blocking shell |
| TEST03actual queue consumption |PASS |Real database worker consumes unique job and writes signed display audit |
| TEST04failure/retry |PASS |Revoke own fixture grant→failedjob;restore→retry exactUUID→ready;finance unchanged |
| TEST05multiple users |PASS,2sessions |Independent browser contexts/concurrent200;not5/10-user capacity |
| TEST06 13companies/60accounts |PASS,synthetic |60real readers/source/statement/GL checks;identities retired |
| TEST07thousands bank rows |PASS,synthetic |15002canonical rows;250perbenchmarkaccount;not15000inoneaccount |
| TEST08unavailable SAP |PASS,fake transport |Transient503/source change and bounded adaptive/atomic failure tests;no liveoutage |
| TEST09large DB query |PASS |Existing245366snapshotrows/34268selected;coveringEXPLAIN,digest,30reads |
| TEST10repeatedfilter/paging |PASS |30scale paging reads;native duplicate/stale/hidden/detach/limit cases |
| TEST11partial/manual |PASS |BankPhase06/MultipleAllocation/ManualCandidate guards;capacity/hold/reject preserved |
| TEST12approved/finalized |PASS |12table full-row equality;approved retry/immutable snapshot negatives |
| TEST13crossmodule |PASS,focused |Executed classes listed in machine summary;nofullsweep/businessUAT |
| TEST14restart/recovery |PASS,local/isolated |Native childrecycle/crash/circuit/locks;lease>1200s/rollback/ownerloss;idleactualreload;rebootNOT_RUN |
| TEST15unique processing |PASS,tested scopes |Shared actor scope key/sourceversion distinction,actualonejob,duplicate lock and oldowner noack |

New negative coverage: foreign row insert cannot hide behind digest, immutable update refusal, failure clears scope, source mutation invalidates cloned publication memo, savepoint rollback cannot retain digest, permission revoked after caching denied, no synchronous raw build, tampered signatures/current source/cutoff fail closed, queue lease oldowner cannot release/delete successor. No runtime grants/security gates bypassed.

Earlier failures/partial runs retained as display-reuse.xml, interrupted-own-test.json/supervisor-display.xml, browser/attempt-01 andattempt-03, plus regression-interrupted.json/zero-byte partial JUnit. Wrapper process exit cause was not conclusively captured; the exact test passed direct PHP512MiB. Fatal-hook completed-request retention was independently fixed and WeakReference-tested; owner loss now fences business/failure SQL before execution. Per-suite evidence retains final complete results. Attempt02 passed earlier22checks; latest31supersedes it. Timestamp and nested-commit defects were corrected and affected tests rerun. Native desktop/mobile screenshots inspected; mint UI/nooverflow/noJSerrors. Canonical businessUAT unchanged. Production/reboot/Linuxharddeadline certification remains NOT_RUN.
""",
'12':"""Local implementation and C results are complete; this document is a **deployment review gate**, not authority to deploy. No external Production server change occurred. Applied only local/Testing additive index; source named Production in local URL does not change this boundary.

- [x] User-approved B/C scope implemented; focused functional/security/finance negatives and native UI checks passed with retained evidence.
- [x] Local ready-read target demonstrated; exact result hashes and12tracked table fingerprints unchanged.
- [x] Additive index EXPLAIN/size and Testing owned-index down/up verified; migration history retained.
- [x] Local worker supervision, real job retry, activity lease and cooperative reload verified; private allowlist monitoring/permissions verified.
- [ ] Explicit Production deployment authorization, target OS/web stack and owner/window.
- [ ] Target resource/storage/write-throughput/DDL-lock review and13company/60+account load at agreed concurrent user count.
- [ ] Boot service/reboot recovery and active scheduler installation/verification; current laptop startup script is not an OS boot service.
- [ ] Target OS hard timeout/preemption or durable checkpoint policy for legitimate long SAP sync; Windows activity lease alone is not hard timeout.
- [ ] Consistent encrypted DB/archive/key/audit backup and restore drill under existing controls.
- [ ] Staged rollout/stop criteria/rollback ownership; live SAP read-only performance and business UAT signed off separately.

Rollback only owned contextual patch after current revision review; cooperative idle process stop/reload; drop only this additive index when safe. Never reset DB/queue/cache/session, delete failed history or revert source/approval/snapshot data. Monitoring is evidence of operation, not financial approval. Remaining boxes intentionally open; no new approval requested for already-completed local B/C.
"""
}
for path in sorted(DOC.glob('*.md')):
    content=path.read_text(encoding='utf8')
    start='<!-- PERFORMANCE_BC_FINAL -->';end='<!-- /PERFORMANCE_BC_FINAL -->'
    if start in content:content=content[:content.index(start)]+content[content.index(end)+len(end):].lstrip('\n')
    first,rest=content.split('\n',1)
    first={'07':'# 07 — Implemented fixes and observability','09':'# 09 — Implementation, ownership and rollback','10':'# 10 — Performance test results','12':'# 12 — Production deployment gate'}.get(path.name[:2],first)
    archive='## Arsip Phase A — sebelum approval implementasi'
    rest=rest.lstrip('\n')
    if rest.startswith(archive):rest=rest[len(archive):].lstrip('\n')
    section=sections[path.name[:2]].replace('31native browser',str(len(browser['checks']))+'native browser').replace('latest31', 'latest'+str(len(browser['checks'])))
    path.write_text(first+'\n\n'+start+'\n'+common+'\n'+section+'\n'+end+'\n\n'+archive+'\n\n'+rest,encoding='utf8')

# Existing dirty files are compared with task preimages, never with git HEAD.
runtime=[];patch=[]
for original in sorted((OUT/'preimages').rglob('*')):
    if not original.is_file():continue
    rel=original.relative_to(OUT/'preimages').as_posix();current=ROOT/rel
    if original.read_bytes()==current.read_bytes():continue
    runtime.append({'file':rel,'before_sha256':sha(original),'after_sha256':sha(current),'new':False})
    patch.extend(difflib.unified_diff(original.read_text(encoding='utf8').splitlines(keepends=True),current.read_text(encoding='utf8').splitlines(keepends=True),fromfile='a/'+rel,tofile='b/'+rel))
new_files=['faros-app/app/Services/Reconciliation/BankDisplayReadScope.php','faros-app/app/Services/ManagedWorkerSupervisor.php','faros-app/app/Services/ManagedWorkerLauncher.php','faros-app/app/Services/ManagedJobLease.php','faros-app/app/Services/OperationalTelemetry.php','faros-app/routes/managed-runtime.php','faros-app/public/js/display-poller.js','faros-app/database/migrations/2026_12_12_000002_index_bank_display_row_identity.php']
new_files += ['faros-app/tests/Feature/'+s+'.php' for s in ['BankDisplayReadScopeTest','ManagedJobLeaseTest','ManagedWorkerSupervisorTest','PerformanceTelemetryTest']]
# console.php has only two owned hunks; reconstruct their inverse explicitly and
# label provenance. This is not a claimed timestamped preimage or whole-file rollback.
rel='faros-app/routes/console.php';current=ROOT/rel;content=current.read_text(encoding='utf8')
new="""->pluck('id')->each(function ($id) {
        if(!app(\\App\\Services\\ManagedJobLease::class)->hasPendingSync($id))app(SapSync::class)->failed($id, 'SAP_WORKER_STALE');
    });"""
old="->pluck('id')->each(fn ($id) => app(SapSync::class)->failed($id, 'SAP_WORKER_STALE'));"
assert content.count(new)==1 and content.count("require __DIR__.'/managed-runtime.php';")==1
inverse=content.replace(new,old).replace("require __DIR__.'/managed-runtime.php';\n",'')
patch.extend(difflib.unified_diff(inverse.splitlines(keepends=True),content.splitlines(keepends=True),fromfile='a/'+rel,tofile='b/'+rel))
runtime.append({'file':rel,'after_sha256':sha(current),'new':False,'preimage_provenance':'Inverse of only two owned hunks, not a timestamped preimage; rollback contextual patch only'})
for rel in new_files:
    path=ROOT/rel;runtime.append({'file':rel,'after_sha256':sha(path),'new':True})
    patch.extend(difflib.unified_diff([],path.read_text(encoding='utf8').splitlines(keepends=True),fromfile='/dev/null',tofile='b/'+rel))
(OUT/'owned.patch').write_text(''.join(patch),encoding='utf8')
docs=[p.relative_to(ROOT).as_posix() for p in sorted(DOC.glob('*.md'))]+['docs/guides/FAROS_PERFORMANCE_AND_WORKERS.md','docs/architecture/FAROS_PERFORMANCE_RUNTIME.md']
helpers=[p.relative_to(ROOT).as_posix() for p in sorted((ROOT/'scripts').glob('faros-performance-*')) if p.is_file()]
manifest={'at_utc':summary['at_utc'],'runtime_and_new_tests':runtime,'docs_and_helpers':[{'file':r,'sha256':sha(ROOT/r)} for r in docs+helpers],
    'shared_doc_sections':['docs/architecture/ERD_AND_DATA_DICTIONARY.md','docs/architecture/BANK_MATCHING_DISPLAY_LOADING.md','docs/CURRENT_PHASE.md','docs/DECISION_LOG.md','docs/HANDOVER_LOG.md'],
    'rollback':'Contextual hunks against fresh task preimages; shared documentation only owned marked additions; never whole-file git reset. Retain financial/source/audit history.',
    'patch_sha256':sha(OUT/'owned.patch')}
(OUT/'owned-files.json').write_text(json.dumps(manifest,indent=2),encoding='utf8')
marker='PERFORMANCE_BC_COMPLETE_20261213'
updates={
'docs/CURRENT_PHASE.md':f"""## 13 December 2026 — Performance repair A/B/C locally verified

User's written ‘jalankan semua phase’ authorized sequential performance B/C. Investigation, safe fixes and verification are complete locally in the existing business phase; the earlier Phase A waiting note is historical. Exact retained Bank-to-GL account3/source2 read:30samples,p95{bench['p95_seconds']:.3f}s versus29.040/28.716s baseline;one full metadata scan,no raw payload,exact analysis/overview hashes.284tests/2277assertions,32native browser checks and6synthetic scale checks PASS.13owned Testing companies/60accounts/15002canonical rows validated;identities retired.12tracked local source/finance/security table fingerprints identical;2historicalfailedjobs retained. One additive index applied only loopback local/Testing,35migrations;Testing owned-index down/up/history preservation PASS. No actual SAP HTTP,financial approval,businessUAT update or external Production deployment. Root SAP/reconciliation supervisors healthy,queues empty;intake retained. Target boot service/reboot/Windows hard preemption/larger concurrency remain deployment gates. Read docs/faros-v2/performance/10-performance-test-results.md,11-regression-test-results.md,12-production-deployment-checklist.md and docs/guides/FAROS_PERFORMANCE_AND_WORKERS.md.
""",
'docs/DECISION_LOG.md':"""## 13 December 2026 — Full read integrity within a bounded display scope

Choose one full ordered row-identity digest inside a consistent Bank display transaction, with next-request revalidation, rather than count/max or long-lived trusted publication cache. Keep current source/permissions/cutoff/financial signatures and arithmetic. Measured covering index solves filesort/table lookup; additive migration only local/Testing; rejected slower server SHA aggregation. Strengthen existing WarmBankWorkspaceProjection source/code scope and cross-actor uniqueness; no duplicate engine or financial cache trust. Use detached fixed-command exclusive supervisors, cooperative recycling/backoff/circuit, independent owner/attempt activity lease and pre-query fencing after ownership loss. Do not abort legitimate long normal SAP sync merely at600s on Windows; durable checkpoint/OS preemption/reboot service stay explicit target-deployment work. Bound GET polling/visibility/source abort and telemetry samples; one fatal hook per process releases completed request references. Private CompanyDB hash/allowlist, infrastructure-only admin metrics; no financial grants or business UAT claims. User approved local B/C; external Production deployment remains unapproved. Evidence, ownership and rollback are in docs/faros-v2/performance/ and the implementation manifest/patch.
""",
'docs/HANDOVER_LOG.md':f"""## 13 December 2026 — FAROS performance repair A/B/C delivered locally

Written approval ‘jalankan semua phase’ supersedes the previous repair Phase A gate; existing business phase is unchanged. Exact requested Bank-to-GL source2/account3/snapshot3841020c/cutoff12Dec baseline29.040s/407SQL and28.716s/515SQL; final30ready controller+Blade reads p95{bench['p95_seconds']:.3f}s,median{summary['controller_seconds']['median']:.3f}s,298SQL,1full metadata scan,0raw,46MiBpeak. Analysis hasha41be96d…a09 and overview8e16da2c…a9d match after removing only additive prepared_at. Actual cold read0.864s pending; observed actual3188GLline preparation27.544s/1squeuewait/0SAPms stays in existing background worker. No claim that these controller measurements are authenticated Production HTTP. Native synthetic HTTP30reads p95{browser['authenticated_http_p95_ms']:.1f}ms;2independent sessions200/ready;32browser checks PASS,desktop/mobile screenshots inspected. No larger concurrent-user SLA.

Implemented32runtime/new-test files listed in docs/evidence/faros-v2-performance/2026-12-12/implementation/owned-files.json; contextual owned.patch uses fresh runtime preimages, with console.php's two inverse hunks explicitly labelled derived (not timestamped). Seven planned unchanged files are excluded. Preserve pre-existing/concurrent Controller/WorkspaceSummary/company movement/intake/SAP changes; no whole-file reset. B1full digest/publication/opening proof reuse only in transaction; B2existing unique display job480s/unique900s/build600s/freshness; B3exclusive detached supervisors,normal recycle/backoff/circuit/cooperative stop,independent reservation renewal and oldowner pre-query fencing; B4bounded visible GET lifecycle; B5request/fatal/job timing,scope/period/hash allowlist and existing admin panel. Fatal hook registers once per process and releases completed requests, verified by WeakReference. No scoring/approval arithmetic rewrite.

One additive non-unique sap_rows_display_identity index on existing sap_snapshot_rows;local/Testing only34→35migrations,0new tables/columns/FKs. Covering EXPLAIN/full34268row digest equal,scan2.370→0.198s. Testing down/up verified,old migration history untouched. Local index approx44.91MiB;target write-throughput/DDL-lock review remains. ERD/dictionary:docs/architecture/FAROS_PERFORMANCE_RUNTIME.md and ERD_AND_DATA_DICTIONARY.md. Runtime grants and immutable source triggers unchanged.

Final31focused suites,284unique tests/2277assertions/0failed/0skipped,32native checks,6scale checks PASS. Scope:Bank-to-GL/header/company overview/shared Matching/manual/partial/capacity/approval;SAP/opening/worker/transport;AR/AP source coverage;intake/scan/parse integrity;WorkingCapital cash/source/cutoff;session/security/snapshot read budgets. No unrelated full sweep.13synthetic Testing companies/60accounts/15002canonical rows;all60real readers,30paging reads p951.025s;matching sample250/15.445s=16.186rows/s,250provisional READY_FOR_REVIEW,0finalallocations;identities retired,0actualSAPHTTP. Technical fixtures are not live SAP/business UAT;canonical UAT unchanged.

Full-row fingerprints identical across12tracked local source/finance/security tables:313allocations,7cases/7finalsnapshots,435bankrows/currentstates,2903results,12SAPsnapshots,4sources,15accounts,and grants/roles. Historical2failedSAPjobs retained. Actual root worker supervisors healthy/idle,queues0;SAP/reconciliation cooperatively reloaded after exact PID/emptyqueue checks,never killed active jobs;intake retained. Native own Testing job actually failed after grant revocation,exactUUID retried after restore,consumed and signed display proof produced with nofinance delta. Pre-query owner-loss fencing and>1200sclock reservation/rollback/circuit negatives passed.

Failures retained transparently:initial timestamp formatting500fixed;intermediate nested-commit memo invalidation assertionfixed;own overlapping test process interrupted;first broad wrapper exited prematurely with0byteJUnit,underlying fatalcause not definitively captured;direct failing test passed and final suites run sequential PHP512MiB with durable per-suite logs/JUnit. Completed-request retention independently fixed. CDP context call corrected. Latest complete runs supersede earlier evidence; no fabricated pass.33initialstatic checks plus latest PHP/Python checks and2owned Blade compiles passed;nativeJS noerrors/nooverflow.

Review twelve docs/faros-v2/performance/ files, docs/guides/FAROS_PERFORMANCE_AND_WORKERS.md, docs/architecture/FAROS_PERFORMANCE_RUNTIME.md, implementation/verification-summary.json, regression-final/, browser/, scale/, owned-files.json/owned.patch and delivery-audit.json (signed engineering delivery, not financeapproval). UserCtrl+F5 then open the same scoped URL;freshness/pending/GETretry and admin Kinerja & Antrean are explained in the manual. Rollback only owned contextual hunks/marked documentation after current hash review;idle cooperative reload;drop only owned index when safe;retain queue/cache/source/audit/approval/snapshot history and others' work. No queue:retry all/globalreset/SAPbusinesswrite. External Production deployment,Windows boot service/reboot,target hard timeout/durable checkpoint and5/10user load are not certified or performed;review checklist12 before separate explicit deployment approval. No repeated permission gate for completed local B/C.
"""}
for rel,body in updates.items():
    path=ROOT/rel
    if '<!-- '+marker+' -->' not in path.read_text(encoding='utf8'):
        with path.open('a',encoding='utf8') as stream:stream.write('\n\n<!-- '+marker+' -->\n'+body+'<!-- /'+marker+' -->\n')
print(json.dumps({'tests':summary['regression'],'runtime_files':len(runtime),'p95_seconds':bench['p95_seconds'],'browser_checks':len(browser['checks']),'preserved_tables':len(preservation)}))
