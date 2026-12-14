from pathlib import Path
import json,hashlib,difflib
root=Path.cwd();out=root/'docs/evidence/dashboard-empty/2026-12-13'
p=root/'docs/reviews/DASHBOARD_PENDING_RECOVERY_20261213.md';s=p.read_text();s+='''
## Delivered / evidence

Exact authorized SMA/company1/source2/Production/cut-off12December remains READY: Bank Difference−5000 (bank balance date10December), AR2533420577.6700, AP715351074.0000. Prepared13:25:52UTC; original polling last seen13:25:22UTC. Original immutable sources/finance state and queue worker retained. No worker restart or cache/proof TTL relaxation. Current worker24504 healthy/queue empty.

Added lightweight `GET /dashboard?...&display_status=1` returns only readiness/preparation time under original report permissions and global source guard. Original dashboard return type is retained with a normal JSON-content HTTP Response. Polling120attempts×5seconds now covers the480-second worker budget, and explicit error/manual retry remains bounded. Versioned independent pending recovery starts before chart/module initialization; portfolio HTML fallback remains supported. No stale financial data fallback or POST replay.

Focused final HTTP/regression results: **4 tests /29assertions PASS** (`tests-final.xml`). Original two new tests initially exposed typed wrapper incompatibility with JsonResponse; fixed without altering WorkspaceController or relaxing authorization. Original failure XML retained. Browser fixtures: **5/5 PASS**, including32requests (beyond old30-attempt limit) then READY/reload, GET-only status URL, explicit failure/retry, and source-change cancellation. Timers accelerated only in isolated browser fixtures. Actual full authorized Blade captures1366/390 show all three restored values and prepared state, no pending indicator/page overflow; static inspection, not logged-in business UAT. PHP lint and scoped diff check pass.

Files: ManagementReportController.php, public/js/dashboard-display.js, public/js/control-v3.js, resources/views/workspace/pages/dashboard-display-status.blade.php; new DashboardPendingRecoveryTest.php and dashboard-empty helpers. Existing calculations, cache version/freshness, source/permission/approval/SAP controls unchanged. Audit coverage includes canonical existing reports.viewed and signed delivery-manifest event. No schema/ERD relationship change or business UAT revision.
''';p.write_text(s)
entry='''## Dashboard 1 delayed preparation recovery — 13 December 2026

User-reported empty SMA Production Dashboard was a pending display, not deleted finance data. Browser30-attempt polling ended13:25:22UTC before exact-scope worker READY13:25:52UTC. Lightweight authorized status GET, bounded120attempt recovery, visible retry and versioned early bootstrap fix the stuck screen; original bank/AR/AP engines,900second proof/cache guard, source isolation and approvals retained. Actual READY bank−5000/AR2533420577.67/AP715351074;4focused tests29assertions +5browser fixtures pass, static actual1366/390 captures show values. Original initial typed-response test error retained/corrected. No SAP request/write, finance mutation, schema, queue purge/restart, phase or UAT change. Scope/rollback/evidence: docs/reviews/DASHBOARD_PENDING_RECOVERY_20261213.md and docs/evidence/dashboard-empty/2026-12-13/.

'''
for name in ['CURRENT_PHASE.md','DECISION_LOG.md','HANDOVER_LOG.md']:
 p=root/'docs'/name;s=p.read_text(encoding='utf-8');p.write_text(entry+s,encoding='utf-8')
p=root/'docs/guides/DASHBOARD_LOADING_AND_REFRESH.md';s=p.read_text(encoding='utf-8') if p.exists() else '# Dashboard loading\n';s+='''
## Pending recovery — 13 December 2026

Pada saat cache diperbarui, tunggu pemeriksaan status; ini tidak berarti data SAP terhapus. Pemantauan otomatis kini menunggu sampai120pemeriksaan dan memakai GET status ringan. Jika berhenti/gagal, tombol Coba periksa kembali tersedia. Sesudah pembaruan kode gunakan Ctrl+F5 sekali. Nilai Projected Cash tetap memerlukan bukti cut-off/budget approved; pemulihan tampilan tidak menciptakan bukti finansial. Detail/evidence: ../reviews/DASHBOARD_PENDING_RECOVERY_20261213.md.
''';p.write_text(s,encoding='utf-8')
files=['faros-app/app/Http/Controllers/ManagementReportController.php','faros-app/public/js/dashboard-display.js','faros-app/public/js/control-v3.js','faros-app/resources/views/workspace/pages/dashboard-display-status.blade.php','faros-app/tests/Feature/DashboardPendingRecoveryTest.php']
patch=[]
for name in files:
 pre=out/'preimages'/name.replace('/','__')
 if pre.exists():patch.extend(difflib.unified_diff(pre.read_text(encoding='utf-8').splitlines(True),(root/name).read_text(encoding='utf-8').splitlines(True),fromfile='baseline/'+name,tofile=name))
(out/'owned.patch').write_text(''.join(patch))
paths=[root/x for x in files]+list((root/'scripts').glob('dashboard-empty*'))+[p for p in out.iterdir() if p.is_file() and p.name!='manifest.json']+[root/'docs/reviews/DASHBOARD_PENDING_RECOVERY_20261213.md']
(out/'manifest.json').write_text(json.dumps([{'path':str(p.relative_to(root)).replace('\\','/'),'sha256':hashlib.sha256(p.read_bytes()).hexdigest()} for p in paths],indent=2))
