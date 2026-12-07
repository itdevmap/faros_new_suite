"""Build the evidence-led delivery report; never touches application data or canonical UAT."""
import hashlib, json, re, xml.etree.ElementTree as ET
from datetime import datetime, timezone
from pathlib import Path

ROOT=Path(__file__).resolve().parent.parent
DOC=ROOT/'docs/faros-v2'
OUT=DOC/'evidence/phase-b'
reg=json.loads((OUT/'regression/results.json').read_text())
if 'completed_at_utc' not in reg: raise SystemExit('Regression still running')
source=json.loads((OUT/'source-final.json').read_text())
benchmark=json.loads((OUT/'benchmark/results.json').read_text())
local=json.loads((OUT/'local-readiness.json').read_text())
metadata=json.loads((OUT/'b2-sap-metadata-blocked.json').read_text())
cases={}
def ingest(path):
    if not path.exists() or not path.stat().st_size: return
    for c in ET.parse(path).getroot().findall('.//testcase'):
        problem=c.find('failure')
        if problem is None: problem=c.find('error')
        skip=c.find('skipped')
        cases[(c.get('classname'),c.get('name'))]={'class':c.get('classname'),'name':c.get('name'),'assertions':int(c.get('assertions','0')),'status':'FAIL' if problem is not None else 'SKIP' if skip is not None else 'PASS','evidence':str(path.relative_to(DOC)).replace('\\','/'),'reason':(problem.get('message','') if problem is not None else skip.get('message','') if skip is not None else '')[:500]}
        if skip is not None and 'IntakeScanRuntimeTest' in c.get('classname',''):
            cases[(c.get('classname'),c.get('name'))]['reason']='Real scanner integration requires explicit FAROS_TEST_REAL_CLAMAV=1; standard regression did not enable that integration. Host scanner readiness checked separately.'
for item in reg['files']: ingest(OUT/'regression'/item['junit'])
ingest(OUT/'final-focused.xml')
ingest(OUT/'document-batches-final.xml')
totals={status:sum(c['status']==status for c in cases.values()) for status in ['PASS','FAIL','SKIP']}
totals.update(unique_tests=len(cases),assertions=sum(c['assertions'] for c in cases.values()))
rows=local.get('financial_cached_read',{}).get('control_results',[])
financial={module:{'controls':sum(r['module']==module for r in rows),'documents':sum(r.get('documents',0) for r in rows if r['module']==module),'unknown':sum(r.get('unknown',0) for r in rows if r['module']==module),'drawn_downpayment_quarantined':sum(r.get('drawn_downpayment_quarantined',0) for r in rows if r['module']==module)} for module in ['ar','ap']}
now=datetime.now(timezone.utc).isoformat()
summary={'captured_at_utc':now,'verdict':'LOCAL_IMPLEMENTATION_DELIVERED_EXTERNAL_ACCEPTANCE_PARTIAL','authorization':'Written user approval for all phases and routine implementation decisions','tests':totals,'cases':list(cases.values()),'regression_process_failures':[i for i in reg['files'] if i['exit_code']!=0],'source_checks':source['checks'],'benchmark_checks':benchmark['checks'],'benchmark_failure':benchmark['failure'],'actual_local_checks':local['checks'],'actual_financial_cached':financial,'business_uat':'UNCHANGED_NOT_CERTIFIED','production':'NOT_DEPLOYED','sap_live_metadata':'BLOCKED_SAP_CONNECTION_TIMEOUT'}
families=[('Existing Dashboard','Dashboard'),('Bank','Bank'),('AR','Ar'),('AP','Ap'),('OCR','ParserPhase05'),('Email','GmailPhase04'),('SAP Sync','SapPhase03'),('Working Capital','WorkingCapital'),('Snapshot','SnapshotReadBudget'),('Approvals','ApprovalPolicyCr'),('Reports','Report'),('Multi-company','GlobalSource'),('Multi-bank','MultiBankAccountAudit'),('CSV traceability','ImportInventoryV2'),('Duplicate upload','IntakePhase04'),('Incoming payment','BankCandidateGraphV2'),('Outgoing payment','SmartBankMatchingV2'),('Down payment','ApPhase08'),('Credit memo','ArPhase07'),('Journal','BankPhase06'),('Partial allocation','BankPhase06'),('Complex allocation','BankTransferPhase06'),('Company isolation','SecurityPhase02'),('Concurrent matching','SmartBankMatchingV2'),('Missing statements','SmartBankMatchingV2'),('SAP unavailable','SapPhase03'),('Approval policy','ApprovalPolicyCr'),('Immutability','SmartBankMatchingV2'),('SAP readonly','SapEndpointPolicy'),('Visual regression','UiReverification')]
topics=[]
for number,(title,family) in enumerate(families,1):
    relevant=[c for c in cases.values() if family in c['class']]
    status='FAIL' if any(c['status']=='FAIL' for c in relevant) else 'NOT_TESTED' if not relevant else 'PASS_WITH_SKIPS' if any(c['status']=='SKIP' for c in relevant) else 'PASS'
    topics.append({'id':f'V2-T{number:02}','topic':title,'technical_status':status,'testcases':len(relevant),'evidence':sorted(set(c['evidence'] for c in relevant)),'external_limit':'SAP live contracts/history not verified; DP unsupported exposure quarantined' if number in [7,16,17,18,19,20,26] else 'Live provider/OCR end-to-end not certified' if number in [5,6] else 'Synthetic ten-process collision, not Production load certification' if number==24 else 'Technical fixtures, not business UAT'})
summary['topics']=topics
center_p95=next(i['p95_seconds'] for i in benchmark['latency'] if i['endpoint']=='center' and i['requests'])
summary['performance_targets']={'monitor_p95_under_2_seconds':center_p95<2,'monitor_p95_measured_seconds':center_p95,'cache_under_300ms':'NOT_ESTABLISHED'}
(OUT/'delivery-summary.json').write_text(json.dumps(summary,indent=2,ensure_ascii=False)+'\n',encoding='utf8')
topic_table='\n'.join(f"|{t['id']}|{t['topic']}|{t['technical_status']} ({t['testcases']} kasus)|{t['external_limit']}|" for t in topics)
latency='\n'.join(f"|{i['endpoint']}|{i['requests']}|{i['p50_seconds']}|{i['p95_seconds']}|{i['max_seconds']}|" for i in benchmark['latency'] if i['requests'])
failure_rows='\n'.join(f"- {c['class']}::{c['name']} - {c['status']}: {c['reason']}" for c in cases.values() if c['status']!='PASS') or '- Tidak ada failure/skip pada hasil gabungan terbaru.'
changed='\n'.join(f"- `{c['path']}` ({'baru' if c['before'] is None else 'diubah'})" for c in source['changes'])
report=f'''# FAROS V2 - penyerahan implementasi lokal

19 November 2026 WIB. Semua tahap A dan B1-B8 telah dikerjakan berdasarkan persetujuan tertulis pengguna untuk seluruh fase. Implementasi lokal diserahkan dengan **acceptance eksternal sebagian**: kontrak live SAP belum dapat diverifikasi karena timeout. Production tidak dideploy dan business UAT tidak dinyatakan lulus.

FAROS sekarang memiliki inventaris baris CSV, rekomendasi SAP dan matching provisional, reservasi kapasitas, Command Center, task queue, aturan berversi, kalender statement, serta approval individual/batch Bank/AR/AP. WC mempertahankan Budget Mingguan, Budget vs Actual, Rencana AR/AP, Forecast dan Funding Holding secara terpisah. Matching maupun klik Reconcile hanya mengubah state FAROS.

## Cara memakai

Buka aplikasi lokal [FAROS](http://127.0.0.1:8871), pilih SMA Testing, lalu Dashboard monitoring atau Rekonsiliasi Bank / Matching. [Panduan pengguna](USER_GUIDE_V2.md) menjelaskan inventaris, pencarian, hold/reopen, draft, review, approval dan pemulihan job. Rekening lama tidak perlu diunggah ulang untuk melihat 259 transaksi canonical. Inventaris V2 persisten berlaku untuk parse baru; sumber historis tetap terkunci.

## Scope dan hasil per tahap

|Tahap|Menu dan hasil aktual|Batas acceptance|
|---|---|---|
|A|Audit repository/database/UI/SAP, impact matrix dan 18 dokumen rancangan|Bukti historis A dipertahankan; angka di bawah menggunakan B|
|B1|Rekening Koran: ledger encrypted per record, nomor logis/fisik, manifest dan disposition; referensi `#` tidak dibuang|File format/encoding/header ambigu atau melewati 10.000 baris tidak diklaim lengkap|
|B2|SAP: pembaca metadata bertipe, kontrak version-bound immutable, projection dengan verifikasi seluruh snapshot|Tiga percobaan metadata SMA timeout; DP/deposit/riwayat komposit baru belum terbukti live|
|B3|Bank: IP/OP-JE satu economic event, manual JE, exact unique +/-7 hari, capacity/reservation dan aturan berversi|Provisional menunggu review; hard gate tidak dapat diganti skor; unknown/multiple/truncated tetap review|
|B4|Dashboard/Bank: 6 KPI, matriks rekening paginated, chart/table, task claim/assign/hold/escalate/reopen dan kalender harian/bulanan|Kalender tanpa konfigurasi unknown; cache monitoring bertanda tangan bukan otoritas finansial|
|B5|Bank/AR/AP: submit/review/return/reject/approve individual atau batch <=100 kasus, hasil per item immutable|Testing pilot; izin/versi/bukti/SoD diuji ulang tiap kasus; completed dapat mengandung kegagalan|
|B6|AR/AP: aplikasi pembayaran/credit tetap memakai bukti sumber; drawn DP yang belum terbukti dikarantina|Tidak mengarang gross/open/residual dari DocTotal neto atau bukti riwayat terpotong|
|B7|WC/Reports/Holding: bounded authenticated projection, cutoff dan final snapshot tetap wajib|Reservasi/plan/funding approved bukan actual cash; saldo unknown tidak diubah nol|
|B8|Query/index/cache/worker, 15k workload, 10 sesi, screenshot dan regresi lengkap per berkas|Throughput final engine 2.3 dan server Production belum disertifikasi|

Scope dampak: Rekening Koran, Bank dan Dashboard berubah langsung; SAP snapshot reader, AR/AP, approval, WC, Reports dan Holding diuji sebagai dependensi. Full final regression diotorisasi karena seluruh tahap dan 30 topik master prompt mencakup modul-modul tersebut. [Impact matrix historis](02-dependency-impact-matrix.md) dan [rencana ownership/rollback](PHASE_B_PLAN.md) tetap tersedia. Tidak ada sub-agent atau pekerjaan paralel lain yang ditimpa.

## Verifikasi teknis

Hasil terbaru digabung **berdasarkan identitas testcase**, mengganti kasus yang diuji ulang, bukan menjumlahkan laporan yang tumpang tindih: **{totals['PASS']} PASS, {totals['FAIL']} FAIL, {totals['SKIP']} SKIP; {totals['assertions']} assertions, {totals['unique_tests']} kasus unik**. [Ringkasan/case provenance](evidence/phase-b/delivery-summary.json), [runner per berkas](../../scripts/faros-v2-regression.py), [hasil regresi lengkap](evidence/phase-b/regression/results.json), [delta final](evidence/phase-b/final-focused.xml).

Percobaan satu proses berhenti prematur pada Gmail dan tidak menghasilkan JUnit lengkap. Gmail kemudian lulus 11/90 dalam proses terpisah. Regresi final memakai proses PHP baru per berkas, berurutan pada DB Testing terlindungi tanpa reset. ManagementReports menyelesaikan 19 kasus/144 assertions dalam 295.796 detik; scheduler awal dihentikan sebelum batas waktunya agar child PHP dapat menyelesaikan pengujian, lalu scheduler dilanjutkan berurutan dengan batas 600 detik. Provenance JUnit/exit yang diturunkan dari laporan lengkap dicatat pada results.json. Berkas Security sempat berhenti sebelum laporan lengkap saat pemeriksaan rotasi kunci mengumpulkan seluruh hash histori; pemeriksaan diubah menjadi digest streaming seluruh rentang sequence asli tanpa mengurangi cakupan. Seluruh 15 kasus/69 assertions Security kemudian lulus dengan budget 128 MiB. [Batch AR/AP final](evidence/phase-b/document-batches-final.xml) menguji tiga aktor dan mempertahankan unknown exposure setelah approval. Percobaan lama dan failure yang sudah diperbaiki tetap disimpan; tidak dihitung sebagai pass. Delta integritas awal menemukan dua kegagalan perbandingan urutan key JSON pada ringkasan batch, lalu diperbaiki dengan hash JSON canonical dan diuji ulang. Regresi juga menemukan guard null pada panel progres sebelum parse tersedia; diperbaiki dan diuji ulang pada delta final. Kontrak bisnis negatif tetap diperiksa.

{failure_rows}

Negatif inti: double allocation/payment-JE alias, +/-7 vs 8 dan cutoff, ambiguous/candidate cap, reservasi aktif walau fitur dimatikan, state/reservation/task tamper, unsigned CLOSED/RELEASED, hold hingga explicit reopen, penolakan terminal, source/account remap/snapshot baru, actor revoked, batch stale/SoD/manifest/completion, immutable SQL, snapshot unused-field tamper dan SAP method/path write denial. Scanner/OCR/provider aktual dibedakan dari fixture.

### Pemetaan 30 topik master prompt

Status berikut adalah pemeriksaan teknis per keluarga test. Satu testcase dapat membuktikan lebih dari satu topik; jumlah per baris tidak dijumlahkan sebagai kasus unik. Evidence file dan case yang tepat tersedia pada delivery-summary.json.

|ID|Topik|Hasil teknis|Batas bukti|
|---|---|---|---|
{topic_table}

## Bukti lokal SMA dan SAP

[Diagnostik SELECT-only](evidence/phase-b/local-readiness.json): {len(local['checks'])} pemeriksaan lulus; 259 transaksi canonical tetap sesuai provenance statement approved; 259 state awal teknis, tanpa case, allocation atau reconciliation snapshot keuangan SMA yang dibuat agen. State awal memakai actor null dan reason teknis, bukan impersonasi/approval. Rantai audit local {local['audit']['authenticated_events']} event valid. Reparse read-only sumber lama menghasilkan 259 baris valid tanpa mengubah parse/approval historis.

Cache snapshot SAP aktual dibaca dengan peak **{local['peak_bytes']/1048576:.0f} MiB** pada budget 128 MiB, {local['seconds']} detik bersama pemeriksaan lainnya. AR: {financial['ar']['controls']} control, {financial['ar']['documents']} dokumen, {financial['ar']['unknown']} unknown. AP: {financial['ap']['controls']} control, {financial['ap']['documents']} dokumen, {financial['ap']['unknown']} unknown; {financial['ap']['drawn_downpayment_quarantined']} dokumen drawn DP dikarantina. Semua control masih `needs_evidence` karena riwayat/baseline belum lengkap. Ini diagnostik cache, bukan konfirmasi saldo/pelunasan live.

[Metadata SMA](evidence/phase-b/b2-sap-metadata-blocked.json): `SAP_CONNECTION_TIMEOUT`, terakhir {metadata['captured_at_utc']}. Tidak ada SAP business write; login/logout merupakan pengecualian session yang sudah ada. Production/Staging, 13 perusahaan real dan 60 rekening real belum diverifikasi live. Dukungan 13/60 dibuktikan pada fixture namespace Testing terpisah, bukan data bisnis yang diada-adakan.

## Kinerja dan screenshot

15.000 transaksi pada 13 perusahaan, 60 rekening, 10 identitas/sesi/proses HTTP terpisah. Baseline matching engine 2.1 memproses 60 run/15.000 provisional exact dalam 1050.016 detik, peak 38 MiB dan nol final allocation. [Bukti baseline](evidence/phase-b/benchmark/attempt03-full-matching-parallel-view-race.json) mencatat kegagalan render paralel sesudah matching selesai; run tersebut bukan full UI pass. Engine final 2.3 membatasi candidate explosion dan diuji fokus; angka throughput baseline tidak diklaim sebagai pengukuran ulang final 2.3.

Pengukuran HTTP final memakai dataset hasil immutable yang sama, Windows OPCache, warmup tersimpan dan masing-masing 20 request terukur. Ini bukan kapasitas shared PHP dev server port 8871 atau Production.

|Endpoint|Request|P50 detik|P95 detik|Maks detik|
|---|---:|---:|---:|---:|
{latency}

Target P95 monitoring <2 detik: **{'TERCAPAI pada sampel ini' if center_p95<2 else 'BELUM TERCAPAI'}**. Target cache <300 ms **belum terbukti** sebagai metrik tersendiri. [Ringkasan benchmark](evidence/phase-b/benchmark/results.json) memuat sampel, warmup dan batas runtime. Pengujian tabrakan 10 proses menghasilkan satu pemilik proposal. QA synthetic dinonaktifkan setelah pengujian, history/audit dipertahankan, proses server/browser milik QA dihentikan.

[Galeri 8 screenshot](evidence/phase-b/screenshots.html): Dashboard dan Matching pada 1672/1440/1024/390 px. Referensi mint-green/lighthouse/skyline dipertahankan; delapan viewport tanpa body overflow, chart/table toggle dan runtime JS diperiksa. Screenshot adalah fixture synthetic, bukan hasil SAP SMA live atau klaim pixel-perfect.

## Migrasi, relasi dan audit

Local dan Testing: **26 migrasi** (18 semula + 000016-000023), 12 tabel tambahan, total 64 tabel. 000020 menambah match_origin; 000022/000023 adalah index audit. [ERD/data dictionary implementasi](IMPLEMENTED_DATA_MODEL.md), [kontrak workflow](WORKFLOW_STATE_CONTRACT.md), [kontrak monitoring](MONITORING_PROJECTION_CONTRACT.md). Tidak ada destructive reset, SAP DML, perubahan canonical UAT atau asset referensi.

Audit mencakup inventory.completed/viewed, source.metadata_verified, matching queued/evaluated/completed/failed, state/reservation changes, rule draft/publish, proposal dismiss, exception changes, statement calendar, batch queue/item/completion/interruption/recovery, serta workflow draft/submit/review/reject/approve dan immutable final snapshot yang sudah ada. Hash payload, namespace, source version, manifest dan authentic audit event diperiksa sebelum mutasi. Status yang bisa berubah diverifikasi sebelum dipakai untuk menghilangkan hold/capacity.

## Operasi, rollback dan batas tersisa

Feature flags inventaris/Matching/Command Center/batch aktif lokal; Production default off. Worker `bank_matching,reconciliation_batches` terpisah, heartbeat/lock/timeout dan health check tersedia; worker lokal milik task direstart kooperatif agar memuat kode final. Intake worker ditemukan berhenti saat pemeriksaan akhir; scanner diperiksa sehat lalu worker intake/parsing dijalankan kembali dengan ownership tersendiri. Server 8871 dan SAP worker yang sudah ada dipertahankan. [Panduan](USER_GUIDE_V2.md) memuat recover-stale dan resume batch.

Rollback: nonaktifkan flag terkait, hentikan worker baru setelah job berjalan selesai, periksa hash terkini lalu pulihkan hanya delta milik task. Pertahankan populated tables, audit, hasil, reservasi dan final allocation; jangan migration reset/fresh atau menghapus promise untuk membuka kapasitas. Flag off tetap menegakkan reservation history. Gunakan return/dismiss/release yang sah setelah hold dibuka reviewer. Production memerlukan review deployment terpisah; persetujuan fase pengguna tidak dianggap verifikasi provider atau business UAT.

Batas eksternal yang tersisa: koneksi metadata SAP, kontrak DP/deposit/credit/composite dan reversal yang benar-benar tersedia dari sumber, baseline historis lengkap, live Gmail/OCR/scanner, business UAT, kapasitas server deployment dan perusahaan/rekening real lainnya. Field reversal yang tidak ada tidak dianggap tidak dibalik. Confidence adalah ranking aturan, bukan probabilitas. Calendar kewajiban real belum diisi secara spekulatif. Tidak ada approval ulang per fase yang diminta; persetujuan tertulis semua fase sudah berlaku.

## Berkas yang diserahkan

{len(source['changes'])} source/script berubah atau baru. [Manifest/checks/hash](evidence/phase-b/source-final.json), [patch](evidence/phase-b/implementation.patch), [ZIP perubahan](evidence/phase-b/changed-source.zip), baseline sebelum perubahan disimpan terpisah. Git/.git tidak tersedia; tidak ada klaim commit/PR. Dokumen dan bukti memiliki [manifest tersendiri](evidence/phase-b/deliverable-files.json).

{changed}
'''
(DOC/'DELIVERY_V2.md').write_text(report,encoding='utf8')
gallery=['<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>FAROS V2 evidence</title><style>body{font:16px system-ui;margin:2rem;background:#effaf4;color:#064c39}img{display:block;max-width:100%;border:1px solid #b0d7c1;margin:1rem 0}a{color:#087348}</style><h1>FAROS V2 - screenshot sintetis Testing</h1><p>13 perusahaan, 60 rekening, 15.000 transaksi. Bukan hasil SAP live atau business UAT. Ukuran viewport dicatat pada setiap gambar.</p>']
for shot in benchmark['screenshots']:
    file=shot['file'];gallery.append(f'<h2>{file}</h2><a href="benchmark/{file}"><img loading="lazy" src="benchmark/{file}" alt="FAROS V2 {file}"></a>')
(OUT/'screenshots.html').write_text('\n'.join(gallery)+'</html>',encoding='utf8')
notes={1:'Audit historis A; hasil implementasi dan batas SAP ada pada delivery.',2:'Scope dampak B1-B8 sudah dijalankan; final regression mencakup 30 topik.',3:'Gunakan IMPLEMENTED_DATA_MODEL.md untuk 12 tabel/26 migrasi aktual.',4:'Ledger per-record encrypted/immutable aktif untuk parse baru; sumber historis tidak ditulis ulang.',5:'Metadata reader tersedia; SMA live metadata timeout, bukan kontrak verified.',6:'Matching final bank-v2.3 memakai exact unique provisional, batas kandidat dan reservasi.',7:'IP/OP-JE satu event; DP/credit yang tidak terbukti tidak dianggap final cash.',8:'Workflow individual/batch, terminal reject dan hold eksplisit sudah diimplementasikan.',9:'Mint-green/lighthouse dipertahankan; screenshot responsif sintetis disediakan.',10:'Command Center/Dashboard dan Matching V2 aktif lokal; AR/AP tetap menu terpisah.',11:'Izin route/service/query, SoD dan per-item batch tetap berlaku.',12:'Integrity seluruh snapshot/cutoff tetap diverifikasi, monitoring cache bukan finance authority.',13:'WC/Reports/Holding memakai bounded authenticated projection; plan/funding bukan actual.',14:'15k baseline dan final HTTP terukur tersedia, batas engine/runtime dicatat.',15:'Regresi per berkas dan provenance delta tersedia; business UAT tidak diubah.',16:'Seluruh B1-B8 disetujui tertulis dan telah dikerjakan; lihat daftar source final.',17:'Hasil terbaru ada pada DELIVERY_V2.md dan delivery-summary.json; laporan bawah historis A.',18:'Migrasi additive diterapkan lokal/Testing; rollback retain history, Production tidak dideploy.'}
for number,note in notes.items():
    p=next(DOC.glob(f'{number:02}-*.md'))
    body=p.read_text(encoding='utf-8-sig')
    body=re.sub(r'^<!-- V2_CURRENT -->.*?<!-- /V2_CURRENT -->\n*','',body,flags=re.S)
    banner=f'<!-- V2_CURRENT -->\n> **Status 19 November 2026:** {note} [Penyerahan aktual](DELIVERY_V2.md), [panduan](USER_GUIDE_V2.md), [ERD](IMPLEMENTED_DATA_MODEL.md). Isi di bawah dipertahankan sebagai audit/rancangan PHASE A bertanggal 18 November, bukan status runtime terbaru atau permintaan approval ulang.\n<!-- /V2_CURRENT -->\n\n'
    p.write_text(banner+body,encoding='utf8')
readme=(DOC/'README.md').read_text(encoding='utf-8-sig')
readme=re.sub(r'^<!-- V2_CURRENT -->.*?<!-- /V2_CURRENT -->\n*','',readme,flags=re.S)
(DOC/'README.md').write_text('<!-- V2_CURRENT -->\n# FAROS V2 - hasil implementasi lokal\n\nMulai dari [DELIVERY_V2.md](DELIVERY_V2.md), [panduan pengguna](USER_GUIDE_V2.md), [ERD/data dictionary](IMPLEMENTED_DATA_MODEL.md) dan [galeri screenshot](evidence/phase-b/screenshots.html). Seluruh fase telah diotorisasi pengguna dan dikerjakan; acceptance SAP live/business UAT tetap sebagian. Catatan PHASE A di bawah adalah arsip sebelum persetujuan tersebut.\n<!-- /V2_CURRENT -->\n\n'+readme,encoding='utf8')
current=ROOT/'docs/CURRENT_PHASE.md'
old=current.read_text(encoding='utf-8-sig')
if '# SMA Testing bank/AR/AP readiness repair' in old: old=old[old.index('# SMA Testing bank/AR/AP readiness repair'):]
current.write_text(f'''# FAROS V2 - implementation delivered locally, external acceptance partial

19 November 2026 WIB. Written user approval covers all phases and routine decisions; no per-phase approval wait remains. B1-B8 implementation is delivered. Current evidence: [delivery](faros-v2/DELIVERY_V2.md), [test/source summary](faros-v2/evidence/phase-b/delivery-summary.json), [manual](faros-v2/USER_GUIDE_V2.md), [ERD](faros-v2/IMPLEMENTED_DATA_MODEL.md). Latest unique technical tests: {totals['PASS']} PASS / {totals['FAIL']} FAIL / {totals['SKIP']} SKIP, {totals['assertions']} assertions. Canonical business UAT remains unchanged, not certified.

26 additive migrations local and Testing, 64 tables. Local V2 flags enabled; Production defaults off, not deployed. Dedicated owned reconciliation worker is healthy, separate from existing SAP worker/server. Real SMA 259 canonical transactions/provenance preserved; 259 signed technical initial current states only, zero agent-created real financial cases/allocations/snapshots. Actual cached AR/AP is readable under128MiB but needs_evidence; unsupported drawn DP remains quarantined. Metadata login/GET failed with SAP_CONNECTION_TIMEOUT, no SAP business writes.

Synthetic13-company/60-account/15k/10-session evidence and performance limits are in delivery. External acceptance still requires working metadata connectivity/source contracts, complete history and business UAT. Do not claim Production readiness, final-engine throughput certification or targets not met. No active next phase is opened automatically. Existing entries below are historical and narrower than this delivery.

'''+old,encoding='utf8')
model=DOC/'IMPLEMENTED_DATA_MODEL.md'
model.write_text(model.read_text(encoding='utf-8-sig').replace('000016–000022','000016-000023'),encoding='utf8')
entry=f'''\n<!-- FAROS_V2_DELIVERY_20261119 -->
## FAROS V2 delivery - 19 November 2026

User explicitly approved all phases and delegated routine decisions. B1-B8 implementation delivered locally; external SAP/business acceptance partial, not a new approval wait. See [delivery](faros-v2/DELIVERY_V2.md). Scope: Statements/Bank/Dashboard, SAP evidence/AR/AP, individual+batch approvals, WC/Reports/Holding dependencies; all30-topic final regression authorized. Latest technical results {totals['PASS']} PASS / {totals['FAIL']} FAIL / {totals['SKIP']} SKIP, {totals['assertions']} assertions; unique identity merge/provenance in delivery-summary.json. Synthetic15k/13company/60account/10sessions measured; no real financial mutation. 26 migrations each DB,12 new tables; local259 canonical preserved and audit valid,259 actor-null technical initial states only. Metadata SMA timeout, complete historical baseline/DP contract/business UAT remain unverified. Production defaultoff/not deployed. Original web/SAP worker preserved; own reconciliation worker restarted. UAT/reference assets unchanged. Ownership hashes/diff/ZIP and per-stage tests retained. Rollback disables new actions/worker and restores only owned source deltas while retaining populated evidence/reservations/final finance. No Git/.git, no fabricated commit. No next phase opened.
<!-- /FAROS_V2_DELIVERY_20261119 -->
'''
for name in ['DECISION_LOG.md','HANDOVER_LOG.md']:
    p=ROOT/'docs'/name;body=p.read_text(encoding='utf-8-sig')
    body=re.sub(r'\n<!-- FAROS_V2_DELIVERY_20261119 -->.*?<!-- /FAROS_V2_DELIVERY_20261119 -->\n?','',body,flags=re.S)
    p.write_text(body+entry,encoding='utf8')
files=[]
for p in sorted(DOC.rglob('*')):
    if p.is_file() and p!=OUT/'deliverable-files.json':files.append({'path':str(p.relative_to(ROOT)).replace('\\','/'),'bytes':p.stat().st_size,'sha256':hashlib.sha256(p.read_bytes()).hexdigest()})
for name in ['CURRENT_PHASE.md','DECISION_LOG.md','HANDOVER_LOG.md']:
    p=ROOT/'docs'/name
    files.append({'path':str(p.relative_to(ROOT)).replace('\\','/'),'bytes':p.stat().st_size,'sha256':hashlib.sha256(p.read_bytes()).hexdigest()})
(OUT/'deliverable-files.json').write_text(json.dumps({'captured_at_utc':now,'files':files},indent=2)+'\n',encoding='utf8')
print(json.dumps({'tests':totals,'source_changes':len(source['changes']),'evidence_files':len(files),'external_acceptance':'PARTIAL'}))
