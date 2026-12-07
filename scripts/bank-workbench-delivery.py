"""Package this corrective scope only; refuse to claim completion without final evidence."""
from pathlib import Path
import datetime, difflib, hashlib, html, json, zipfile
import xml.etree.ElementTree as ET

ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/bank-workbench/2026-11-19'
def read(name):return json.loads((OUT/name).read_text(encoding='utf-8-sig'))
def write(path,text):
    target=ROOT/path;target.parent.mkdir(parents=True,exist_ok=True);target.write_text(text,encoding='utf8')
def digest(path):return hashlib.sha256(path.read_bytes()).hexdigest()

backend_runs=[ET.parse(OUT/name).getroot().find('testsuite') for name in ['focused-final.xml','approval-policy.xml','pagination-delta.xml']]
backend={k:sum(int(suite.attrib[k]) for suite in backend_runs) for k in ['tests','assertions','errors','failures','skipped']}
backend['executions']=backend['tests'];backend['execution_assertions']=backend['assertions']
unique_cases={(case.attrib['class'],case.attrib['name']):case for suite in backend_runs for case in suite.iter('testcase')}
backend['tests']=len(unique_cases);backend['assertions']=sum(int(case.attrib['assertions']) for case in unique_cases.values())
assert backend['tests']>=68 and not any(backend[k] for k in ['errors','failures','skipped'])
browser=read('browser/results.json')
assert not browser['failure'] and all(v['passed'] for v in browser['checks']) and all(browser[v] for v in ['automation_disabled','qa_retired','processes_stopped'])
local=read('final-local.json');testing=read('final-testing.json');runtime=read('runtime.json');render=read('actual-render.json')
assert all(local['checks'].values()) and all(testing['checks'].values())
assert runtime['policy']['authenticated'] and runtime['policy']['definition']['enabled'] and runtime['policy']['definition']['maximum_per_transaction'] is None
assert runtime['policy']['definition']['scope']=='all_companies_and_sources' and not runtime['jobs']
assert all(r['automation']['status']=='completed' for r in runtime['runs'] if r['automation']['status']!='not_requested')
assert all(v['error_present'] is False and v['selected_expected'] and v['workbench_visible'] for v in render['samples'])
baseline=read('baseline.json')
assert all(digest(ROOT/p)==h for p,h in baseline['hashes'].items() if p.startswith('docs/testing/'))
assert all(v['passed'] for v in read('lint.json'))
smoke=read('runtime-smoke.json')
assert all(v['running'] and v['expected_command'] for v in smoke['processes']) and all(v['status']==200 for v in smoke['http'])

summary={'captured_at_utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'scope':'Bank Matching workbench, original financial approval and directly related evidence/source/permission/audit dependencies; no unrelated module sweep','backend':backend,'browser':{'passed':len(browser['checks']),'failed':0,'screenshots':len(browser['screenshots']),'proof':browser['proof'],'scope':browser['scope']},'actual':{'states':local['states'],'financial_counts':local['actual_financial_counts'],'policy':runtime['policy'],'render':render,'audit':local['audit']},'testing_audit':testing['audit'],'migration_impact':'None; 28 applied migrations / 64 tables each schema','canonical_uat_unchanged':True,'earlier_attempts':['backend-attempt01.xml: endpoint fixture used stale source revision; corrected fixture and retested','focused-memory-attempt.json: premature 128MiB buffered audit cursor failure; verifier bounded without relaxing integrity, focused suite repeated','browser-attempt01/results.json:21 checks passed before final caption/accessibility/busy-context refinements; final browser rerun is canonical']}
write('docs/evidence/bank-workbench/2026-11-19/verification-summary.json',json.dumps(summary,indent=2)+'\n')

gallery=['<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>FAROS Bank Workbench — bukti teknis</title><style>body{font:15px system-ui;background:#effaf4;color:#153f2b;margin:24px}main{max-width:1500px;margin:auto}figure{margin:24px 0;padding:16px;background:white;border:1px solid #cee6d7;border-radius:12px}img{max-width:100%;height:auto}a{color:#146638}figcaption{margin:8px 0}</style><main><h1>Bank workbench — 19 November 2026</h1><p>Data uji sintetis pada schema Testing terisolasi. Bukan hasil transaksi SMA atau persetujuan UAT bisnis. Login normal dan worker riil membuktikan satu approval otomatis tanpa tombol keuangan pengguna; status lain tetap review/unmatched.</p><p><a href="verification-summary.json">Hasil dan batas pengujian</a> · <a href="browser/results.json">Bukti browser</a></p>']
for shot in browser['screenshots']:
    name=html.escape(shot['file']);gallery.append(f'<figure><figcaption>{name}</figcaption><a href="browser/{name}"><img loading="lazy" src="browser/{name}" alt="{name}; data sintetis Testing"></a></figure>')
gallery.append('</main></html>');write('docs/evidence/bank-workbench/2026-11-19/index.html','\n'.join(gallery))

times=[v['seconds'] for v in render['samples'][1:]];native=[t for row in browser['latency'] for t in row['click_to_settled_seconds']]
delivery=f'''# Bank workbench dan approval otomatis — hasil 19 November 2026

Sudah diterapkan pada aplikasi lokal. Rekonsiliasi Bank → Matching memakai daftar dan detail dua panel, status Matched/Unmatched/Perlu Review, rekomendasi SAP yang dapat dijelaskan, bukti asli, alokasi dan riwayat approval. Pasangan exact unik yang memenuhi seluruh syarat diproses sampai approval FAROS oleh worker tanpa klik keuangan pengguna. Tekan Ctrl+F5 sekali untuk mengambil aset terbaru.

Keputusan pengguna: **“Sekaligus ubah aturan approval keuangan”**, kemudian **“tanpa batas nominal, selama seluruh syarat terpenuhi, untuk seluruh sumber dan perusahaan tidak terbatas pada perusahaan tertentu”**. Direktif global aktif, tanpa allowlist perusahaan/sumber dan tanpa plafon nominal; event `{runtime['policy']['event_id']}` ditandatangani. Pelaksana tetap membutuhkan hak perusahaan dan setiap tahap workflow. Tidak ada grant role baru atau posting bisnis SAP. Runtime tersedia adalah lokal dengan sumber Testing; independensi Production tetap dipertahankan dan belum ada verifikasi/deployment Production.

| Bukti final | Hasil |
|---|---|
| Backend terfokus | {backend['tests']} tes unik / {backend['assertions']} assertions pada hasil terakhir per tes; {backend['executions']} eksekusi sukses / {backend['execution_assertions']} assertions, 0 failures/errors/skips |
| Browser native terisolasi | {len(browser['checks'])} checks PASS, {len(browser['screenshots'])} PNG pada1672/1440/1024/390px |
| Positive automatic approval | Data sintetis:1 case approved,1 final allocation,1 approved reconciliation snapshot; tidak ada POST tombol submit/review/approve pengguna |
| Data SMA existing |259 canonical source rows dan current states terautentikasi;252 Perlu Review,7 Unmatched |
| Dampak finansial aktual |{local['actual_financial_counts']['cases']} cases / {local['actual_financial_counts']['allocations']} allocations / {local['actual_financial_counts']['approved_snapshots']} reconciliation snapshots; tidak ada yang dipaksakan match |
| Schema |28 migrations /64 tables pada masing-masing schema, tanpa perubahan migrasi |
| Audit lengkap |Lokal {local['audit']['authenticated_events']} events valid; Testing {testing['audit']['authenticated_events']} events valid |

252 transaksi aktual memiliki kandidat tetapi gagal satu atau lebih hard constraints;7 belum memiliki kandidat andal. Skor nominal/tanggal bukan bukti referensi unik atau approval. Sistem memang mempertahankan status tersebut sampai bukti lengkap; kemampuan auto-approval positif dibuktikan terpisah menggunakan fixture yang lengkap. Dua matching run otomatis pada konteks statement Oktober dan snapshot UI terbaru masing-masing menyelesaikan259/259 transaksi; antrean terkait sudah kosong.

Perpindahan transaksi menghindari pembacaan ulang payload SAP besar. Pengukuran render controller+Blade aktual setelah aktivasi: first sample {render['samples'][0]['seconds']:.3f}s; lima pengulangan {min(times):.3f}–{max(times):.3f}s, peak{render['peak_bytes']/1048576:.0f}MiB,0 raw snapshot payload queries. Ini pengukuran CLI berwenang, bukan klaim latensi browser aktual. Browser sintetis native mencatat {min(native):.3f}–{max(native):.3f}s dari klik sampai selesai. Perbaikan antrian klik terbaru dari pekerjaan performa sebelumnya dipertahankan.

Scope dampak: Bank Matching/Manual, status/progres, approval individual/batch dan evidence alokasi; dependensi langsung statement approved, snapshot SAP, source/company/revision, permission, hold/reservasi/capacity/cut-off, audit. Tes lama yang relevan dijalankan bersama tes otomatis baru; tidak ada sweep modul tak terkait. Delta pagination memastikan transaksi detail di luar halaman daftar tetap menjadi target alokasi yang benar; backend dan browser native memeriksanya. Approval masih memakai ReconciliationWorkflow asli, snapshot final dan alokasi asli. Bank tidak otomatis melunasi AR/AP atau menghitung invoice/payment pendukung dua kali.

Negatif meliputi missing reference, kandidat ambigu, hold, returned/rejected case, konflik/double allocation, stale source/snapshot/revision, policy berubah/dinonaktifkan, revoke authority, company grant, cap konfigurasi, cutoff dan namespace. GET tidak membuat case/alokasi. Endpoint POST memakai auth/CSRF/source revision. Publication hooks berjalan setelah commit, finalizer bertahap100 hasil, idempotency dan original locks tetap berlaku.

Pengujian awal menemukan dua hal yang sudah dikoreksi: fixture endpoint memakai revision milik akun sebelumnya sehingga409 yang benar sempat dibandingkan403; fixture kini memilih konteks akun sendiri. Percobaan regresi berikutnya berhenti karena PDO cursor audit membuffer seluruh riwayat pada128MiB. Audit verifier kini memeriksa seluruh event dalam halaman1000 sambil mempertahankan lock/head/signature; boundary forgery, head tampering, trigger immutability dan dua-connection MVCC diuji. Percobaan tidak lengkap tidak diklaim PASS; bukti final adalah focused-final.xml, approval-policy.xml, pagination-delta.xml dan browser/results.json. Dua browser run sebelumnya21/21 tersimpan terpisah; final23/23 juga mencakup transaksi di luar halaman daftar.

Worker rekonsiliasi diganti secara kooperatif dari27396 ke9424; web17112, SAP21352 dan intake9760 dipertahankan. Testing browser/worker/server milik QA berhenti, direktif Testing QA dinonaktifkan, identitas QA dipensiunkan dan bukti finansial/auditnya dipertahankan. Direktif aktual lokal tetap aktif. Seluruh pemeriksaan lint dan Blade warm selesai.

Keterbatasan: hasil teknis bukan persetujuan UAT bisnis atau benchmark produksi15.000 transaksi/10pengguna. Sumber/perusahaan yang belum tersedia memerlukan bukti dan kewenangan sendiri; global policy tidak menambahnya. Gmail tetap menunggu konfigurasi sesuai keputusan pengguna. Data aktual yang belum memenuhi syarat tetap perlu kelengkapan bukti/review. Checklist UAT canonical tidak diubah.

[Panduan pengguna](../guides/BANK_WORKBENCH_AUTOMATION.md) · [Arsitektur, hubungan dan data dictionary](../architecture/BANK_WORKBENCH_AUTOMATION.md) · [File perubahan](BANK_WORKBENCH_CHANGED_FILES.md) · [Ringkasan bukti](../evidence/bank-workbench/2026-11-19/verification-summary.json) · [Screenshot](../evidence/bank-workbench/2026-11-19/index.html) · [Source ZIP](../evidence/bank-workbench/2026-11-19/review-source.zip).

Rollback: nonaktifkan direktif global terlebih dahulu melalui service berwenang; matikan flag workbench bila ingin tampilan sebelumnya. Pertahankan approval/snapshot/alokasi/audit yang sudah sah. Source baseline dan patch tersedia untuk membalik hanya delta milik tugas ini setelah membandingkan hash terbaru; jangan reset database atau mengubah keputusan manusia. User sudah memberi otorisasi implementasi dan approval otomatis secara eksplisit; pengiriman ini tidak meminta persetujuan per fase ulang.
'''
write('docs/reviews/BANK_WORKBENCH_DELIVERY.md',delivery)

marker='BANK_WORKBENCH_20261119'
headers={
'docs/CURRENT_PHASE.md':f'''# Bank workbench correction — 19 November 2026 (latest)

Implemented and activated locally under explicit user authority: global/unlimited strict exact matching AND financial approval, two-panel Bank UI/status/recommendations/evidence/allocation. Read [delivery](reviews/BANK_WORKBENCH_DELIVERY.md), [manual](guides/BANK_WORKBENCH_AUTOMATION.md), [architecture](architecture/BANK_WORKBENCH_AUTOMATION.md). {backend['tests']} backend tests/{backend['assertions']} assertions and {len(browser['checks'])} native browser checks pass. No migration; original financial workflow, namespace, rights/hold/capacity/cut-off/audit remain mandatory. Current actual SMA259 rows:252 review/7 unmatched,0 financial cases/allocations; both automatic runs completed. Global policy active (executor4), no company/source allowlist or nominal ceiling. Existing Testing stage authority retained; no Production independence bypass/deployment or SAP posting.

Worker9424 current; web17112/SAP21352/intake9760 retained. Read final evidence before further changes. UAT unchanged; Gmail pending by user choice. Older provisional-only/no-autoapproval language is superseded by latest explicit answers. Prior performance correction retained. Only this corrective scope is active; earlier phase entries remain historical.
''',
'docs/DECISION_LOG.md':'''# Decision — 19 November 2026: global strict matching and financial approval automation

User explicitly answered “Sekaligus ubah aturan approval keuangan” and “tanpa batas nominal, selama seluruh syarat terpenuhi, untuk seluruh sumber dan perusahaan tidak terbatas pada perusahaan tertentu”. Implemented signed all_companies_and_sources directive with unlimited amount, fresh per-company authority and original financial workflow. Earlier no-autoapproval proposal is superseded. No permission grants, SAP business writes or Production independence bypass. Hard constraints/unique exact/strong reference/cut-off/capacity/hold/evidence/audit remain mandatory; review/unmatched are honest outcomes. Directly observed audit cursor memory failure justified bounded full verification and focused integrity/MVCC tests. See reviews/BANK_WORKBENCH_DELIVERY.md.
''',
'docs/HANDOVER_LOG.md':f'''# Handover — 19 November 2026: Bank workbench and automatic approval

Continue from [delivery](reviews/BANK_WORKBENCH_DELIVERY.md), changed-file inventory and evidence/bank-workbench/2026-11-19/verification-summary.json. User approved matching+approval globally without nominal cap, all conditions mandatory; directive65ae8a40 active on local executor4. Actual SMA both contexts259/259completed,252review7unmatched and0cases/allocations; do not call them all matched or create missing references. Existing single-actor Testing authority required; Production independence retained. Worker9424 replaces27396 cooperatively, other workers/web retained. Publication afterCommit jobs plus workbench POST start work; GET reads only. Original workflow is sole final publisher.

Ownership source baselineZIP/hash, diff, reviewZIP, {backend['tests']}tests/{backend['assertions']}assertions, {len(browser['checks'])}browserchecks/8PNG, actual render/complete provenance/audit evidence saved. Audit verifier now bounded1000events without skipping any HMAC/sequence/head or releasing stream serialization; first128MiB fatal recorded and full focused rerun clean. QA source policy disabled and identities retired only in Testing; preserve immutable QA evidence. No migrations, roles, canonical UAT edits, unrelated sweep or SAP writes. Manual and relationship/data dictionary supplied. Disable directive first for rollback, preserve approved finance/audit and compare current hashes before restoring owned deltas. Gmail remains pending configuration by user instruction. Latest explicit answers override older proposal, no repeat permission question.
''',
'00_START_HERE/README.md':'''Latest19November2026: [Bank workbench and automatic approval](../docs/reviews/BANK_WORKBENCH_DELIVERY.md). Read CURRENT_PHASE first. User approved global/no-cap strict matching plus approval; actual unqualified rows stay review/unmatched. Existing rights/evidence/Production/SAP boundaries retained.
''',
'docs/CODEX_READ_FIRST.md':'''Latest19November2026: [Bank workbench and automatic approval](reviews/BANK_WORKBENCH_DELIVERY.md). Read CURRENT_PHASE first. Latest user authority enables matching+financial approval globally without nominal cap, with all requirements mandatory. Preserve source isolation, original workflow, current worker9424 and existing unqualified review/unmatched states. Canonical business UAT unchanged.
'''}
if not (OUT/'documentation-before.zip').exists():
    with zipfile.ZipFile(OUT/'documentation-before.zip','x',zipfile.ZIP_DEFLATED) as archive:
        for name in headers:archive.write(ROOT/name,name)
for name,block in headers.items():
    p=ROOT/name;s=p.read_text(encoding='utf8')
    tag=f'<!-- {marker} -->';end=f'<!-- /{marker} -->'
    if tag in s:s=s[:s.index(tag)]+s[s.index(end)+len(end):].lstrip('\r\n')
    write(name,tag+'\n'+block+end+'\n\n'+s)

owned=[p for p in baseline['hashes'] if p.startswith('faros-app/')]+['faros-app/app/Services/AuditTrailService.php']
new=[
'faros-app/app/Services/Reconciliation/BankMatchingAutomation.php','faros-app/app/Services/Reconciliation/BankMatchingWorkbench.php','faros-app/app/Jobs/FinalizeBankMatchingRun.php','faros-app/app/Jobs/ProcessBankAutomationPublication.php','faros-app/public/css/bank-workbench.css','faros-app/public/js/bank-workbench.js','faros-app/resources/views/workspace/pages/bank-workbench.blade.php','faros-app/resources/views/workspace/pages/bank-workbench-allocation.blade.php','faros-app/tests/Feature/BankWorkbenchAutomationTest.php','faros-app/tests/Feature/BankApprovalAuditPagingTest.php',
*['scripts/'+p for p in ['qa-bank-workbench.php','bank-workbench-browser.py','bank-workbench-profile.php','bank-workbench-runtime.php','bank-workbench-reload.ps1','bank-workbench-final-check.php','bank-workbench-delivery.py']],
'docs/reviews/BANK_WORKBENCH_PLAN.md','docs/reviews/BANK_WORKBENCH_DELIVERY.md','docs/guides/BANK_WORKBENCH_AUTOMATION.md','docs/architecture/BANK_WORKBENCH_AUTOMATION.md']
paths=list(dict.fromkeys(owned+new+list(headers)+['docs/faros-v2/00-user-decisions.md']))
old={}
for name in ['source-before.zip','audit-verifier-before.zip']:
    with zipfile.ZipFile(OUT/name) as archive:
        for path in archive.namelist():old[path]=archive.read(path).decode('utf-8-sig')
patch=[]
for path in owned+new:
    prior=old.get(path,'');current=(ROOT/path).read_text(encoding='utf-8-sig')
    patch.extend(difflib.unified_diff(prior.splitlines(keepends=True),current.splitlines(keepends=True),fromfile='a/'+path if path in old else '/dev/null',tofile='b/'+path))
write('docs/evidence/bank-workbench/2026-11-19/source.patch',''.join(patch))
inventory='# Bank workbench — changed files\n\nNo migration/table change. Baseline originals in source-before.zip and audit-verifier-before.zip; root handover headers preserved in documentation-before.zip. New evidence has task-owned paths; existing UAT JSON/Markdown hashes unchanged. Source patch covers implementation/new deliverables; existing documentation changes are additive latest-status blocks.\n\n| File | Kind | SHA256 |\n|---|---|---|\n'
for path in paths:inventory+=f'| `{path}` | {"modified" if path in owned or path in headers or path.endswith("00-user-decisions.md") else "new"} | `{digest(ROOT/path)}` |\n'
write('docs/reviews/BANK_WORKBENCH_CHANGED_FILES.md',inventory)
paths.append('docs/reviews/BANK_WORKBENCH_CHANGED_FILES.md')
with zipfile.ZipFile(OUT/'review-source.zip','w',zipfile.ZIP_DEFLATED) as archive:
    for path in paths:archive.write(ROOT/path,path)
with zipfile.ZipFile(OUT/'review-source.zip') as archive:assert archive.testzip() is None
manifest={p.relative_to(ROOT).as_posix():digest(p) for p in OUT.rglob('*') if p.is_file() and p.name!='manifest.json'}
write('docs/evidence/bank-workbench/2026-11-19/manifest.json',json.dumps({'captured_at_utc':summary['captured_at_utc'],'files':manifest,'review_source_zip_crc_valid':True},indent=2)+'\n')
print(json.dumps({'backend':backend,'browser_passed':len(browser['checks']),'changed_files':len(paths),'evidence_files':len(manifest),'uat_unchanged':True,'zip_crc_valid':True}))
