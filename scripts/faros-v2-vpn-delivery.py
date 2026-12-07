"""Rebuild the continuation handover from saved evidence, retaining earlier attempts and UAT."""
import collections, datetime, difflib, hashlib, html, json, re, subprocess, zipfile
from pathlib import Path
import xml.etree.ElementTree as ET

ROOT=Path(__file__).resolve().parent.parent
DOC=ROOT/'docs/faros-v2';OUT=DOC/'evidence/vpn-continuation'
def read(name):return json.loads((OUT/name).read_text(encoding='utf-8-sig'))
def write(path,text):path.write_text(text,encoding='utf8')
def digest(path):return hashlib.sha256(path.read_bytes()).hexdigest()
now=datetime.datetime.now(datetime.timezone.utc).isoformat()
baseline=read('baseline.json')['hashes']
base=json.loads((DOC/'evidence/phase-b/delivery-summary.json').read_text(encoding='utf8'))
cases={(c['class'],c['name']):dict(c) for c in base['cases']};focused={}
junit=['smart-matching.xml','sap-regression.xml','additional-sap.xml','scanner.xml','native-ocr.xml','final-delta.xml','monitor-final.xml','finance-negatives.xml','manual-review.xml','final-bank-regression.xml','calendar-unknown.xml','final-proof-regression.xml','manual-proof-regression.xml']
for name in junit:
    p=OUT/name
    if not p.exists():raise SystemExit('Missing required JUnit: '+name)
    for c in ET.parse(p).getroot().findall('.//testcase'):
        cls=(c.get('classname') or c.get('class')).replace('\\','.')
        status='FAIL' if c.find('failure') is not None or c.find('error') is not None else ('SKIP' if c.find('skipped') is not None else 'PASS')
        item={'class':cls,'name':c.get('name'),'assertions':int(c.get('assertions','0')),'status':status,'evidence':'evidence/vpn-continuation/'+name}
        cases[(cls,c.get('name'))]=item;focused[(cls,c.get('name'))]=item
def totals(items):
    counts=collections.Counter(c['status'] for c in items)
    return {k:counts[k] for k in ['PASS','FAIL','SKIP']}|{'unique_tests':len(items),'assertions':sum(c['assertions'] for c in items)}
total=totals(list(cases.values()));focus=totals(list(focused.values()))
full=read('benchmark-full/results.json');final=read('benchmark-proof-final/results.json');manual=read('manual-browser/results.json');actual=read('actual-matching.json');candidate=read('candidate-summary.json')
local=read('final-local.json');testing=read('final-testing.json');live=read('live-readiness.json');sync=read('extended-sync.json')
with zipfile.ZipFile(OUT/'source-before.zip') as z:before={n:z.read(n) for n in z.namelist()}
owned=set(before)
owned.update(str(p.relative_to(ROOT)).replace('\\','/') for p in (ROOT/'scripts').glob('faros-v2-vpn-*') if p.is_file())
owned.update(['scripts/faros-v2-monitor-profile.php','scripts/faros-v2-manual-browser.py','scripts/qa-v2-manual-review.php','scripts/reload-faros-v2-sap-worker.ps1','faros-app/app/Services/Reconciliation/ManualBankCandidateReview.php','faros-app/tests/Feature/ManualBankCandidateReviewV2Test.php','faros-app/tests/Feature/SapAdditionalEvidenceV2Test.php','faros-app/database/migrations/2026_11_19_000024_index_monitoring_account_scope.php','faros-app/database/migrations/2026_11_19_000025_index_monitoring_task_order.php'])
changed=sorted(f for f in owned if (ROOT/f).exists() and (f not in baseline or digest(ROOT/f)!=baseline[f]))
unowned=sorted(f for f,h in baseline.items() if f.startswith(('faros-app/','scripts/')) and (ROOT/f).exists() and digest(ROOT/f)!=h and f not in owned)
source_checks=[]
for f in changed:
    if f.endswith('.php'):
        p=subprocess.run(['php','-l',str(ROOT/f)],capture_output=True,text=True)
        source_checks.append({'file':f,'passed':p.returncode==0})
uat={f:digest(ROOT/f)==baseline[f] for f in ['docs/testing/FAROS_UAT_CHECKLIST.json','docs/testing/FAROS_UAT_CHECKLIST.md']}
patch=[]
for f in changed:
    a=before.get(f,b'').decode('utf-8-sig').splitlines(keepends=True);b=(ROOT/f).read_text(encoding='utf-8-sig').splitlines(keepends=True)
    patch.extend(difflib.unified_diff(a,b,fromfile=('a/'+f if f in before else '/dev/null'),tofile='b/'+f))
write(OUT/'implementation.patch',''.join(patch))
with zipfile.ZipFile(OUT/'changed-source.zip','w',compression=zipfile.ZIP_DEFLATED) as z:
    for f in changed:z.write(ROOT/f,f)
source={'captured_at_utc':now,'files':[{'path':f,'sha256':digest(ROOT/f),'new':f not in baseline} for f in changed],'php_lint':source_checks,'unowned_differences_preserved':unowned,'uat_unchanged':uat}
write(OUT/'source-final.json',json.dumps(source,indent=2)+'\n')
warm=[v for v in final['latency'] if v['requests']]
summary={'captured_at_utc':now,'verdict':'LIVE_TESTING_PROGRESS_BUSINESS_ACCEPTANCE_PARTIAL','focused_tests':focus,'latest_per_case_history':total,'history_note':'Earlier508 cases plus latest focused overrides, not a new whole-application invocation. Raw failed attempts retained.','cases':list(cases.values()),'focused_cases':list(focused.values()),'actual_matching':actual,'candidate_summary':candidate,'schema':{'local':local['migrations'],'testing':testing['migrations'],'tables_local':local['tables'],'tables_testing':testing['tables']},'performance':{'latest_warm_http':warm,'warm_p95_below_2_seconds':all(v['p95_seconds']<2 for v in warm),'full_final_engine_seconds':full['matching']['seconds'],'full_engine_fixture_state':full['fixture_state'],'cold_samples':final['warmup'],'earlier_full_run_cold_samples':full['warmup'],'cold_first_view_target_met':all(v['seconds']<2 for v in final['warmup'] if v['endpoint']=='center'),'cache_300ms_target_proven':False},'business_uat':'Unchanged, not certified','production':'Not deployed or certified','source_checks':source}
write(OUT/'summary.json',json.dumps(summary,indent=2)+'\n')

gallery=['<!doctype html><html lang="id"><meta charset="utf-8"><title>FAROS VPN continuation evidence</title><style>body{font:16px system-ui;background:#eff9f0;color:#164b36;max-width:1200px;margin:auto;padding:24px}img{max-width:100%;border:1px solid #bad9c5;border-radius:12px}figure{margin:25px 0}figcaption{margin:8px 0}</style><h1>Bukti tampilan teknis</h1><p>Seluruh screenshot menggunakan fixture sintetis di database Testing. Ini bukan bukti saldo SMA atau business UAT.</p>']
for folder,data in [('benchmark-proof-final',final),('manual-browser',manual)]:
    for shot in data['screenshots']:
        link=folder+'/'+shot['file'];gallery.append('<figure><figcaption>'+html.escape(link)+'</figcaption><a href="'+link+'"><img loading="lazy" src="'+link+'"></a></figure>')
gallery.append('</html>');write(OUT/'screenshots.html','\n'.join(gallery))
rows='\n'.join('|'+v['endpoint']+'|'+str(v['requests'])+'|'+str(v['p50_seconds'])+'|'+str(v['p95_seconds'])+'|'+str(v['max_seconds'])+'|' for v in warm)
report=f'''# Hasil kelanjutan FAROS setelah VPN terhubung

19 November 2026 WIB. Koneksi dan pembacaan SAP Testing berhasil. Seluruh pekerjaan yang dijalankan tercatat di bawah; penerimaan bisnis dan kesiapan Production tetap **parsial**. Persetujuan tertulis semua fase tetap berlaku, tanpa permintaan approval fase ulang.

## Hasil aktual SMA Testing

- Metadata12 keluarga objek berhasil diautentikasi. Sumber tetap company1/source1/Testing/version3; namespace CompanyDB tidak diubah dan tidak dicampur Production.
- Oktober:4656record/8objek. Rentang 1 September–7 November: 9.865 record / 11 objek; koleksi kosong tetap kosong. Snapshot baru #{sync['snapshot_id'][:8]} sudah diverifikasi integritasnya. [Bukti sinkronisasi](evidence/vpn-continuation/extended-sync.json).
-259transaksi canonical tetap memiliki provenance yang valid. Matching engine2.3 selesai 259/259: 252 NEEDS_REVIEW dan 7 UNMATCHED. [Hasil aktual](evidence/vpn-continuation/actual-matching.json).
-251 kandidat teratas memenuhi hubungan pembayaran–JE, nominal, arah, currency dan tanggal, tetapi referensi bank belum cocok. Satu kandidat tambahan belum memiliki hubungan pembayaran yang terbukti. Tidak ada auto-match yang dipaksakan. [Penjelasan terautentikasi](evidence/vpn-continuation/candidate-summary.json).
-Agen tidak membuat draft/approval/alokasi keuangan SMA. Jalur baru **Review Manual ke Draft** tersedia untuk pengguna yang berhak dan telah memeriksa bukti; kasus tetap mengikuti workflow existing.
-Rantai audit local dan Testing diperiksa lengkap. [Local](evidence/vpn-continuation/final-local.json), [Testing](evidence/vpn-continuation/final-testing.json). Tidak ada SAP business write, direct HANA DML, reset database, perubahan credential atau perubahan TLS.

## Perubahan yang diserahkan

SAP Sync memiliki kelompok opsional Down Payments dan Deposits, tidak dicentang secara default. Key/date berasal dari metadata nyata; kontrol pagination, source version, immutable encrypted snapshot dan GET-only tetap berlaku. Worker SAP dimuat ulang setelah antrean SAP dijeda, koneksi proses ke database local dibuktikan, dan tidak ada job aktif. Worker rekonsiliasi juga dimuat ulang melalui scoped cooperative stop setelah pekerjaan berjalan selesai. Web dan worker intake dipertahankan. Kedua reload memiliki audit teknis bertanda tangan; [health terakhir](evidence/vpn-continuation/runtime-health.json).

Monitoring menggunakan tiga index tambahan, query bukti terbaru per entitas dan pembacaan tanggal per chunk terautentikasi. Pemilihan MAX(sequence) tetap menolak replay versi lama yang tanda tangannya sah. Cache60detik bertanda tangan mengikat akun/source/version/period/filter/epoch; tugas dan event asli tetap diperiksa. Cache bukan sumber keputusan finansial. Kalender statement yang belum lengkap menghasilkan unknown/“—”, bukan nol.

Jalur manual khusus hanya mengizinkan kekurangan strong_reference; seluruh constraint lainnya harus terpenuhi. Pengguna wajib mengonfirmasi pemeriksaan bukti. Server menurunkan nominal/GL dari kandidat immutable, mengecek versi, namespace, snapshot, hold, kapasitas dan izin terbaru, lalu memakai draft Bank existing. Pengulangan request idempotent; reviewer melihat penjelasan referensi belum cocok. Bukti signed matching.manual_review_linked mengikat case/result/candidate. Tidak ada algoritma auto-match yang dilonggarkan.

Migrasi000024/000025 hanya menambah3index: **28migrasi dan64tabel** pada kedua schema. [ERD/data dictionary](VPN_CONTINUATION_DATA_MODEL.md). Perubahan: **{len(changed)}berkas source/script**, [daftar+hash/lint](evidence/vpn-continuation/source-final.json), [patch](evidence/vpn-continuation/implementation.patch), [ZIP](evidence/vpn-continuation/changed-source.zip). Baseline rollback berada di source-before.zip.

## Pengujian dan kinerja

Pengujian fokus terbaru: **{focus['PASS']}PASS / {focus['FAIL']}FAIL / {focus['SKIP']}SKIP**, {focus['assertions']}assertion. Riwayat unik setelah merge per nama kasus: **{total['PASS']}PASS / {total['FAIL']}FAIL / {total['SKIP']}SKIP**. Ini **bukan** klaim satu full-suite invocation baru. [Provenance per kasus](evidence/vpn-continuation/summary.json). Percobaan gagal dipertahankan, termasuk setup fixture dan browser harness; hanya hasil terbaru yang menimpa status kasus yang sama.

Negative checks mencakup source/cut-off/permission/revocation, stale form, hold, reservasi, overapplication, DP unknown, payment/credit double counting, pembayaran masa depan, manipulasi nominal, replay signed state/task lama dan larangan SAP business write. Tidak ada canonical business UAT yang diubah.

OCR Windows nyata lulus. ClamAV nyata memindai PDF/XLSX/CSV bersih dan timeout fail-closed; EICAR tetap SKIP karena fixture ditangani antivirus host, tanpa pengecualian/bypass.

Engine2.3 diukur ulang pada60run/15000transaksi dalam **{full['matching']['seconds']}detik**, tanpa final allocation. Dataset Testing13perusahaan/60rekening memakai proposal provisional yang sudah ada; ini pengukuran rerun, bukan initial import baru maupun perusahaan/rekening real. Full harness17/17pemeriksaan lulus. [Bukti lengkap](evidence/vpn-continuation/benchmark-full/results.json).

HTTP versi akhir,10identitas/sesi/proses PHP terpisah, OPCache, sampel setelah warmup:

|Endpoint|Request|P50 detik|P95 detik|Maks detik|
|---|---:|---:|---:|---:|
{rows}

Target warm P95 <2detik pada pengukuran terakhir: **{'TERCAPAI' if summary['performance']['warm_p95_below_2_seconds'] else 'BELUM TERCAPAI'}**. Pengukuran full sebelumnya pernah di bawah2detik; seluruh run tetap tersedia. Cold view terakhir 12.536 detik; cold rebuild sebelumnya 11–15 detik; target first view<2detik dan cache/tab<300ms belum terbukti. Angka ini tidak mensertifikasi shared dev server8871 atau kapasitas Production. [HTTP terakhir](evidence/vpn-continuation/benchmark-proof-final/results.json).

[Galeri screenshot](evidence/vpn-continuation/screenshots.html): Dashboard, Matching, SAP Sync dan draft manual pada desktop/ponsel. Screenshot sintetis tidak sama dengan business UAT/live saldo. Browser manual memakai login biasa, checkbox wajib dan satu draft Testing dengan nol final allocation. [Bukti browser](evidence/vpn-continuation/manual-browser/results.json).

## Pekerjaan yang masih tertahan

1. **Saldo historis AR/AP dan kontrak DP/IR lengkap.** Riwayat sumber dimulai2020, sementara snapshot pilot memiliki window terbatas. Snapshot baru belum menjadi baseline historis lengkap. DP lama, kredit, cancellation/reversal dan internal reconciliation masih memerlukan relasi/periode yang lengkap dan verifikasi bisnis; status unknown tetap dipertahankan. [Diagnostik](evidence/vpn-continuation/finance-readiness.json).
2. **Hitungan API SAP tidak dapat dijadikan bukti completeness.** GET JournalEntries Oktober mengembalikan record tetapi count0; seluruh sejarah dilaporkan302, lebih kecil dari2428record Oktober yang benar-benar diekstrak. $count/$inlinecount dan selected/full projection diperiksa. FAROS tidak memakai angka tersebut untuk mengarang opening balance. [Reproduksi terbatas](evidence/vpn-continuation/count-investigation.json).
3. **Gmail: menunggu konfigurasi sesuai keputusan pengguna.** Belum ada mailbox terhubung. Pengguna memilih "Catat menunggu konfigurasi"; OAuth/client configuration dan consent Google dikerjakan ketika akun siap. Tidak ada klaim email bank berhasil diambil. [Catatan keputusan](evidence/vpn-continuation/gmail-deferred.json).
4. **EICAR, kinerja cold/cache, business UAT dan deployment.** Antivirus host tetap dihormati; cold/cache target belum terbukti; UAT manusia dengan data bisnis dan kapasitas server deployment belum disertifikasi. Production tetap tidak dideploy.

SAP menjelaskan bahwa down payment yang ditarik mengurangi total invoice; jumlah net tersebut tidak boleh dikurangi lagi secara spekulatif. [Dokumentasi SAP](https://help.sap.com/docs/SAP_BUSINESS_ONE/68a2e87fb29941b5bf959a184d9c6727/b4bf718e5c6745aea793eeb57ff8a850.html). Metadata dan GET baru membuktikan ketersediaan field/data, bukan seluruh semantik historis atau saldo akhir.

## Panduan, audit dan rollback

[Panduan pengguna/operasi](VPN_CONTINUATION_GUIDE.md), [scope dan acceptance](VPN_CONTINUATION_PLAN.md), [ERD/dictionary](VPN_CONTINUATION_DATA_MODEL.md). Audit tambahan: source.metadata_verified, source.readiness_inspected, source.history_inspected, sap.worker_reloaded, matching.worker_reloaded, matching.manual_review_linked; audit parsing/sync/matching/case/permission existing tetap berlaku. Penolakan aksi memakai matching.action_refused/access.denied. Monitoring view tetap diaudit per request.

Rollback menonaktifkan fitur terkait dan memulihkan hanya source milik task setelah mencocokkan hash, dengan seluruh snapshot/audit/case/reservation tetap disimpan. Pulihkan kode yang memakai index hint sebelum menjatuhkan index; lebih aman mempertahankan index additive. Jangan migration fresh/reset atau menghapus history untuk membuka kapasitas. Worker yang dihentikan hanya yang identitas/koneksi/keadaannya dibuktikan; antrean SAP selalu di-resume. Bukti lama B1–B8 tetap historis, bukan status setelah VPN.
'''
report=re.sub(r'(?m)^-(?=[A-Za-z0-9])','- ',report)
report=report.replace('Metadata12','Metadata 12').replace('Oktober:4656record/8objek','Oktober: 4.656 record / 8 objek').replace('Rentang1September?7November:9865record/11objek','Rentang 1 September?7 November: 9.865 record / 11 objek').replace('259transaksi','259 transaksi').replace('251 kandidat','251 kandidat')
write(DOC/'VPN_CONTINUATION_DELIVERY.md',report)
def owned_section(path,marker,body,prepend=False):
    text=path.read_text(encoding='utf8');block='<!-- '+marker+' -->\n'+body.strip()+'\n<!-- /'+marker+' -->'
    pattern=r'<!-- '+re.escape(marker)+r' -->.*?<!-- /'+re.escape(marker)+r' -->'
    if re.search(pattern,text,re.S):text=re.sub(pattern,lambda _:block,text,flags=re.S)
    else:text=block+'\n\n'+text if prepend else text.rstrip()+'\n\n'+block+'\n'
    write(path,text)
status=f'''# VPN continuation delivered locally — external/business acceptance partial

19 November2026 WIB. User authorized all unfinished work; no per-phase approval wait. Real SAP Testing metadata12families and snapshots4656/9865records verified. Actual matching259completed:252review/7unmatched;251missing-reference candidates support explicit manual draft after human evidence review. No actual agent-created financial cases/approval/allocations. Monitoring indexes/signed aggregates/latest-proof queries hardened; manual draft preserves source/SoD/hold/capacity/version checks. Both schemas28migrations/64tables. Focused{focus['PASS']}PASS/{focus['FAIL']}FAIL/{focus['SKIP']}SKIP; historical per-case merge{total['PASS']}PASS/{total['FAIL']}FAIL/{total['SKIP']}SKIP, not a new full sweep. SAP and reconciliation workers safely reloaded; intake/web retained. Gmail explicitly deferred by user pending configuration. Source count contradiction, historical AR/AP/DP/IR completeness, Gmail OAuth, EICAR, cold/cache performance and business UAT remain explicit limits. Production not deployed/certified, UAT unchanged.

Read [current delivery](faros-v2/VPN_CONTINUATION_DELIVERY.md), [guide](faros-v2/VPN_CONTINUATION_GUIDE.md), [scope/rollback](faros-v2/VPN_CONTINUATION_PLAN.md). Use scripts/faros-v2-vpn-delivery.py for this handover; older phase-B generators/manifests describe earlier source. Earlier entries below are historical where superseded.'''
owned_section(ROOT/'docs/CURRENT_PHASE.md','FAROS_V2_VPN_20261119',status,True)
for path in ['docs/DECISION_LOG.md','docs/HANDOVER_LOG.md']:
    owned_section(ROOT/path,'FAROS_V2_VPN_DELIVERY_20261119','## VPN continuation — 19 November2026\n\n'+status.split('\n\n',1)[1])
for path,link in [(DOC/'README.md','VPN_CONTINUATION_DELIVERY.md'),(DOC/'DELIVERY_V2.md','VPN_CONTINUATION_DELIVERY.md'),(DOC/'USER_GUIDE_V2.md','VPN_CONTINUATION_GUIDE.md')]:
    owned_section(path,'FAROS_V2_VPN_CURRENT','Current19November2026: ['+('delivery' if 'GUIDE' not in link else 'updated guide')+']('+link+'). Earlier evidence and manifests below are historical; VPN/SAP readiness and implementation have advanced.',True)
for path in [ROOT/'00_START_HERE/README.md',ROOT/'docs/CODEX_READ_FIRST.md']:
    link='../docs/faros-v2/VPN_CONTINUATION_DELIVERY.md' if path.parent.name=='00_START_HERE' else 'faros-v2/VPN_CONTINUATION_DELIVERY.md'
    owned_section(path,'FAROS_V2_VPN_CURRENT','Latest19November2026: [VPN continuation delivery]('+link+'). Read docs/CURRENT_PHASE.md. All-phase user approval remains effective; live technical progress does not certify historical balances, business UAT or Production.',True)
docfiles=[p for p in DOC.glob('VPN_CONTINUATION*.md')]+[DOC/'MONITORING_PROJECTION_CONTRACT.md',ROOT/'docs/CURRENT_PHASE.md',ROOT/'docs/DECISION_LOG.md',ROOT/'docs/HANDOVER_LOG.md',ROOT/'docs/CODEX_READ_FIRST.md',ROOT/'00_START_HERE/README.md',DOC/'README.md',DOC/'DELIVERY_V2.md',DOC/'USER_GUIDE_V2.md']
docfiles+=list(p for p in OUT.rglob('*') if p.is_file() and p.name!='deliverable-files.json')
write(OUT/'deliverable-files.json',json.dumps({'captured_at_utc':now,'files':[{'path':str(p.relative_to(ROOT)).replace('\\','/'),'sha256':digest(p)} for p in sorted(set(docfiles))]},indent=2)+'\n')
checks={'focused_tests_no_failures':focus['FAIL']==0,'php_lint':all(c['passed'] for c in source_checks),'uat_preserved':all(uat.values()),'no_unowned_source_edits':not unowned,'full_benchmark':not full['failure'] and all(c['passed'] for c in full['checks']) and full['qa_retired'],'final_http':not final['failure'] and all(c['passed'] for c in final['checks']) and final['qa_retired'],'manual_browser':not manual['failure'] and all(c['passed'] for c in manual['checks']) and manual['qa_retired'],'local_check':not local.get('failure') and all(local['checks'].values()),'testing_check':not testing.get('failure') and all(testing['checks'].values())}
print(json.dumps({'checks':checks,'focused':focus,'history':total,'source_files':len(changed),'php_lint':len(source_checks)}))
raise SystemExit(0 if all(checks.values()) else 1)
