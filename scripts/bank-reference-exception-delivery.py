"""Package only reference-exception owned changes after all evidence succeeds."""
from pathlib import Path
import datetime, difflib, hashlib, html, json, zipfile
import xml.etree.ElementTree as ET
R=Path(__file__).resolve().parent.parent; O=R/'docs/evidence/bank-reference-exception/2026-11-19'
def read(n):return json.loads((O/n).read_text(encoding='utf-8-sig'))
def write(p,s):(R/p).write_text(s,encoding='utf8')
def digest(p):return hashlib.sha256(p.read_bytes()).hexdigest()
latest={}
for name in ['backend-final.xml','backend-regression-delta.xml','backend-shared-ui-delta.xml']:
 for c in ET.parse(O/name).getroot().iter('testcase'):latest[(c.attrib['class'],c.attrib['name'])]=c
assert len(latest)>=89 and all(c.find('failure') is None and c.find('error') is None and c.find('skipped') is None for c in latest.values())
b={'tests':len(latest),'assertions':sum(int(c.attrib['assertions']) for c in latest.values()),'failures':0,'errors':0,'skipped':0,'method':'Latest result per unique class/method; full89 baseline plus latest affected reruns (shared allocation evidence for the2 UI cases plus isolated stale-permission rerun). Shared UI provenance: bank-multiple-allocation/2026-11-19/final-delta-tests.xml (12tests/112assertions allPASS); selected2 copied verbatim. Earlier failures retained.'}
br=read('browser/results.json');assert not br['failure'] and all(c['passed'] for c in br['checks']) and all(br[k] for k in ['automation_disabled','qa_retired','processes_stopped'])
l=read('final-local.json');t=read('final-testing.json');rt=read('runtime.json');render=read('actual-render.json')
assert all(l['checks'].values()) and all(t['checks'].values()) and not rt.get('failure') and not rt['jobs']
assert rt['reference_exception']['definition']['enabled'] and rt['policy']['authenticated'] and rt['policy']['definition']['maximum_per_transaction'] is None
assert all(x['status']=='completed' and x['automation']['status']=='completed' for x in rt['runs'][:1])
assert all(not x['error_present'] and x['selected_expected'] and x['workbench_visible'] and x['reference_exception_visible'] for x in render['samples'])
base=read('baseline.json');assert all(digest(R/p)==h for p,h in base['hashes'].items() if p.startswith('docs/testing/'))
assert all(x['passed'] for x in read('lint.json'))
s={'captured_at_utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'scope':'Bank matching/reference exception and directly related financial/capacity/source/permission/evidence flows','backend':b,'browser':{'checks':len(br['checks']),'screenshots':len(br['screenshots']),'proof':br['proof'],'scope':br['scope']},'actual':{'reference_exception':rt['reference_exception'],'states':l['states'],'financial_counts':l['actual_financial_counts'],'audit':l['audit'],'render':render},'testing_audit':t['audit'],'schema':'28 migrations /64 tables; unchanged','canonical_uat_unchanged':True,'earlier_failures':['Initial policy comparison rejected MySQL JSON key reordering; fixed with canonical signed hash, full new suite passed.','Initial89 regression86pass3fail: two missing stylesheet during concurrent allocation editor work; one fixture checksum failure while shared Testing storage was used concurrently. Intermediate3-test rerun1pass2fail while parallel Blade error was being fixed. Latest UI2pass from shared allocation delta12/12; original stale-permission case passed isolated rerun. Earlier evidence retained.']}
write(str(O.relative_to(R)/'verification-summary.json'),json.dumps(s,indent=2)+'\n')
ref=rt['reference_exception']['event_id'];states=json.dumps(l['states']);finance=json.dumps(l['actual_financial_counts'])
delivery=f'''# Pengecualian referensi bank sementara -19 November2026

Sesuai instruksi pengguna, syarat referensi bank cocok dengan SAP sementara dianggap terpenuhi untuk seluruh perusahaan/sumber pada runtime lokal yang tersedia. Berlaku sampai dinonaktifkan kembali; tidak dibuat tanggal kedaluwarsa. Poin referensi diberikan penuh sesuai bobot run (default30), sehingga60 menjadi90 apabila hanya referensi yang kurang. Data referensi asli tidak diubah; rincian skor menandai pengecualian, bukan bukti kecocokan eksternal.

Event konfigurasi aktif `{ref}` ditandatangani dan dipin pada setiap run. Direktif match+approval global tanpa batas nominal yang telah disetujui tetap berlaku. Kandidat harus unik dalam seluruh jendela tanggal, nominal/residual tepat, arah/mata uang/relasi/cakupan snapshot/cut-off/kapasitas/hak/hold/audit seluruhnya terpenuhi. Kandidat ambigu atau pencarian terpotong tetap review. Seluruh tahap approval menggunakan workflow FAROS yang ada, tanpa posting bisnis SAP. Tidak ada grant role baru atau deployment Production. Worker rekonsiliasi dimuat ulang secara kooperatif9424?22188; web17112, SAP21352 dan intake9760 dipertahankan, kesehatan HTTP/worker dicatat pada bukti runtime.

Hasil aktual SMA:259 mutasi asli diverifikasi; status `{states}`, finansial `{finance}`. Hasil tersebut berasal dari worker nyata, bukan contoh layar. Lihat [runtime](../evidence/bank-reference-exception/2026-11-19/runtime.json). Perubahan ini tidak menjamin semua transaksi menjadi Matched.

Pengujian terfokus:{b['tests']} tes unik/{b['assertions']} assertions lulus pada hasil terakhir setiap tes; {len(br['checks'])} pemeriksaan browser native/{len(br['screenshots'])} screenshot lulus pada fixture sintetis Testing. Pengujian mencakup skor/evidence asli, konfigurasi admin, pemalsuan policy, revokasi draft/review/queued, ambiguitas termasuk residual yang telah dialokasikan, cutoff/arah/currency/relasi/cakupan/capacity/hold, pergantian akun dan approval tanpa klik pengguna. Audit lengkap lokal{l['audit']['authenticated_events']} dan Testing{t['audit']['authenticated_events']} valid. Tidak ada migrasi:28 migrations/64tables. Canonical business UAT tetap tidak diubah.

Percobaan awal yang gagal dipertahankan. Perbandingan policy awal diperbaiki untuk urutan kunci JSON MySQL. Regresi awal86/89 terganggu stylesheet alokasi paralel yang belum tersedia dan kegagalan checksum fixture ketika Testing dipakai bersamaan; rerun perantara juga menangkap kesalahan kompilasi Blade dari pekerjaan paralel yang kemudian diperbaiki; hasil terakhir tiga kasus terkait diverifikasi setelah perbaikan halaman paralel; dua hasil UI berasal dari delta alokasi12/12pass, satu dari rerun lokal. Tidak ada guard checksum atau assertion yang dihapus. Tiga percobaan browser masing-masing lulus11 pemeriksaan, termasuk POST sumber/reset filter, sebelum pemulihan tidak terkirim: requestSubmit tanpa submitter ditolak guard form karena tombol belum bertipe submit secara eksplisit. Tombol diberi type=submit dan harness menyertakan submitter. Diagnosis awal tentang revision sumber tidak terbukti sebagai penyebab; pemeriksaan revision kini tidak mengharuskan rotasi untuk namespace yang setara. Seluruh percobaan dipertahankan dan browser akhir dijalankan ulang. Perubahan alokasi paralel bukan ownership tugas ini dan tidak disertakan sebagai delta rollback.

Di Rekonsiliasi Bank → Matching tampil banner pengecualian dan rincian poin. Tekan Ctrl+F5 untuk memuat aset baru. Admin dapat memilih **Aktifkan kembali validasi referensi**. Penonaktifan menghentikan tahap belum selesai pada kasus terkait dan run baru kembali ketat; approval/snapshot/alokasi sah yang sudah selesai tetap dipertahankan.

[Panduan](../guides/BANK_REFERENCE_EXCEPTION.md) · [Arsitektur/relasi/data dictionary](../architecture/BANK_REFERENCE_EXCEPTION.md) · [File berubah](BANK_REFERENCE_EXCEPTION_CHANGED_FILES.md) · [Bukti](../evidence/bank-reference-exception/2026-11-19/verification-summary.json) · [Screenshot](../evidence/bank-reference-exception/2026-11-19/index.html) · [Source ZIP](../evidence/bank-reference-exception/2026-11-19/review-source.zip).

Batas: bukti browser sintetis tidak sama dengan UAT bisnis/live SAP pass atau benchmark15.000 transaksi/10 pengguna. Sumber/perusahaan yang belum tersedia tetap memerlukan bukti dan kewenangan sendiri. Gmail tetap menunggu konfigurasi. Rollback konfigurasi memakai aksi admin atau helper CLI guarded `--reference=off`; bandingkan hash terbaru sebelum source rollback dan pertahankan seluruh histori finance/audit. Otorisasi implementasi sudah diberikan pengguna, tidak diminta ulang per fase.
'''
write('docs/reviews/BANK_REFERENCE_EXCEPTION_DELIVERY.md',delivery)
gallery=['<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Pengecualian referensi FAROS</title><style>body{font:15px system-ui;background:#effaf4;color:#153f2b;margin:24px}img{max-width:100%}figure{background:white;padding:16px;border:1px solid #cee6d7;border-radius:12px}</style><h1>Pengecualian referensi sementara</h1><p>Fixture sintetis Testing; login browser normal dan worker asli. Bukan hasil bisnis SMA atau UAT.</p><a href="verification-summary.json">Ringkasan bukti</a>']
for x in br['screenshots']:
 n=html.escape(x['file']);gallery.append(f'<figure><figcaption>{n}</figcaption><img loading="lazy" src="browser/{n}" alt="{n}; fixture sintetis Testing"></figure>')
write(str(O.relative_to(R)/'index.html'),'\n'.join(gallery))
headers={'docs/CURRENT_PHASE.md','docs/DECISION_LOG.md','docs/HANDOVER_LOG.md','docs/CODEX_READ_FIRST.md','00_START_HERE/README.md'}
if not (O/'documentation-before.zip').exists():
 with zipfile.ZipFile(O/'documentation-before.zip','x',zipfile.ZIP_DEFLATED) as z:
  for p in sorted(headers):z.write(R/p,p)
marker='BANK_REFERENCE_EXCEPTION_20261119'
for p in sorted(headers):
 target=R/p;old=target.read_text(encoding='utf8');start=f'<!-- {marker} -->';end=f'<!-- /{marker} -->'
 if start in old:old=old[:old.index(start)]+old[old.index(end)+len(end):].lstrip('\r\n')
 link='../docs/reviews/BANK_REFERENCE_EXCEPTION_DELIVERY.md' if p.startswith('00_') else 'reviews/BANK_REFERENCE_EXCEPTION_DELIVERY.md'
 block=f'''{start}
Latest19November2026: temporary global bank-reference exception active by explicit user instruction, until disabled. Actual reference evidence stays unchanged; full pinned reference points/effective gate carry an honest exception label. All other constraints/uniqueness and original financial workflow remain required. Current SMA259: {states}; finance{finance}. Signed event{ref}. {b['tests']}unique backend tests/{b['assertions']}assertions plus{len(br['checks'])}native browser checks pass; full local/Testing audit valid. No migrations/role grants/SAP business writes/Production deployment; UAT unchanged. Read [delivery]({link}), manual/architecture and evidence before further changes. Preserve concurrent allocation editor changes; ownership/rollback only this scope. Restore strict references with authorized disable; pending linked stages stop, approved history retained. Prior strict-reference requirement is superseded only while signed exception enabled. No repeat approval request; user authorized autonomous implementation.
{end}

'''
 target.write_text(block+old,encoding='utf8')
owned=[p for p in base['hashes'] if p.startswith('faros-app/')]
new=['faros-app/app/Services/Reconciliation/BankReferenceException.php','faros-app/tests/Feature/BankReferenceExceptionTest.php']+['scripts/'+n for n in ['qa-bank-reference-exception.php','bank-reference-exception-browser.py','bank-reference-exception-runtime.php','bank-reference-exception-reload.ps1','bank-reference-exception-final-check.php','bank-reference-exception-profile.php','bank-reference-exception-delivery.py']]+['docs/reviews/BANK_REFERENCE_EXCEPTION_PLAN.md','docs/reviews/BANK_REFERENCE_EXCEPTION_DELIVERY.md','docs/guides/BANK_REFERENCE_EXCEPTION.md','docs/architecture/BANK_REFERENCE_EXCEPTION.md','docs/guides/BANK_RECOMMENDATION_SCORE.md']
original={}
with zipfile.ZipFile(O/'source-before.zip') as z:
 for p in z.namelist():original[p]=z.read(p).decode('utf-8-sig')
patch=[]
for p in dict.fromkeys(owned+new):
 prior=original.get(p,'');now=(R/p).read_text(encoding='utf-8-sig')
 if p=='faros-app/app/Services/Reconciliation/ReconciliationWorkflow.php':prior=''.join(line for line in now.splitlines(keepends=True) if 'app(BankReferenceException::class)->assertCase($c)' not in line)
 if p=='faros-app/routes/web.php':prior=''.join(line for line in now.splitlines(keepends=True) if "Route::post('/bank/reference-exception'" not in line)
 patch.extend(difflib.unified_diff(prior.splitlines(keepends=True),now.splitlines(keepends=True),fromfile='a/'+p if p in original else '/dev/null',tofile='b/'+p))
write(str(O.relative_to(R)/'source.patch'),''.join(patch))
paths=list(dict.fromkeys(owned+new+sorted(headers)))
inv='# Reference exception -changed files\n\nNo migration/table change. Owned source delta only; parallel allocation editor partial/assets are excluded. Workflow/routes share concurrent allocation changes: their source patch contains only the reference guard/route, while ZIP snapshots contain the complete current shared files. Do not restore shared files wholesale. Preserve source-before.zip/documentation-before.zip and compare latest hashes before rollback.\n\n| File | Kind | SHA256 |\n|---|---|---|\n'
for p in paths:inv+=f'| `{p}` | {"modified" if p in original or p in owned or p in headers else "new"} | `{digest(R/p)}` |\n'
write('docs/reviews/BANK_REFERENCE_EXCEPTION_CHANGED_FILES.md',inv);paths.append('docs/reviews/BANK_REFERENCE_EXCEPTION_CHANGED_FILES.md')
with zipfile.ZipFile(O/'review-source.zip','w',zipfile.ZIP_DEFLATED) as z:
 for p in paths:z.write(R/p,p)
with zipfile.ZipFile(O/'review-source.zip') as z:assert z.testzip() is None
manifest={str(p.relative_to(O)):digest(p) for p in O.rglob('*') if p.is_file() and p.name!='SHA256.json'}
write(str(O.relative_to(R)/'SHA256.json'),json.dumps(manifest,indent=2)+'\n')
print(json.dumps({'backend':b,'browser_checks':len(br['checks']),'actual_states':l['states'],'packaged_files':len(paths)}))
