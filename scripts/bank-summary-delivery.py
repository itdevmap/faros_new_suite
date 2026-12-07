"""Package focused Bank summary evidence only after final checks succeed."""
from pathlib import Path
import datetime,difflib,hashlib,html,json,zipfile
import xml.etree.ElementTree as E
R=Path(__file__).resolve().parent.parent;O=R/'docs/evidence/bank-summary/2026-11-19'
def read(n):return json.loads((O/n).read_text(encoding='utf-8-sig'))
def write(p,s):(R/p).write_text(s,encoding='utf8')
def digest(p):return hashlib.sha256(p.read_bytes()).hexdigest()
latest={};sources={}
for name in ['focused-final.xml','summary-delta.xml','daily-projection-regression.xml','summary-busy-delta.xml']:
 for c in E.parse(O/name).getroot().iter('testcase'):latest[(c.attrib['class'],c.attrib['name'])]=c;sources[c.attrib['class']+'::'+c.attrib['name']]=name
assert len(latest)==45 and all(c.find('failure') is None and c.find('error') is None and c.find('skipped') is None for c in latest.values())
backend={'unique_tests':len(latest),'assertions':sum(int(c.attrib['assertions']) for c in latest.values()),'failed':0,'method':'Latest per-case results; initial42 focused41PASS1fixtureFAIL, corrected1PASS, then affected34PASS including2new daily-cache negatives and1busy-cache negativePASS. No claim of one clean45-case invocation.'}
root=E.Element('testsuites');suite=E.SubElement(root,'testsuite',name='Bank summary latest focused verified results',tests='45',assertions=str(backend['assertions']),errors='0',failures='0',skipped='0')
for c in latest.values():suite.append(c)
E.ElementTree(root).write(O/'backend-verified.xml',encoding='utf8',xml_declaration=True)
write(str(O.relative_to(R)/'backend-provenance.json'),json.dumps({'method':backend['method'],'test_sources':sources,'sha256':{n:digest(O/n) for n in set(sources.values())}},indent=2)+'\n')
br=read('browser/results.json');assert not br['failure'] and all(c['passed'] for c in br['checks']) and br['qa_retired'] and br['processes_stopped']
before=read('before-local.json');local=read('final-local.json');testing=read('final-testing.json');runtime=read('runtime.json');render=read('actual-render.json');cold=read('actual-render-isolated128.json');base=read('baseline.json')
assert all(local['checks'].values()) and all(testing['checks'].values())
assert before['actual_financial_counts']==local['actual_financial_counts'] and before['states']==local['states'] and local['canonical_transactions']==259
assert runtime['financial_counts']==local['actual_financial_counts'] and not runtime['jobs'] and runtime['policy']['authenticated'] and runtime['policy']['event_id']=='65ae8a40-fc4f-4b53-8641-d8d5ef1986ae' and runtime['reference_exception']['event_id']=='f6ce0283-f9b6-4189-a9ed-3cc068bc7a9d'
assert all(p['summary_visible'] and p['selected_expected'] and not p['error_present'] and p['summary']['verified'] for p in render['samples']+cold['samples'])
assert cold['memory_limit']=='128M' and cold['peak_bytes']<128*1024*1024 and cold['samples'][0]['raw_snapshot_query_count']>0
assert all(p['raw_snapshot_query_count']==0 for p in cold['samples'][1:]+render['samples'][1:])
assert all(digest(R/p)==h for p,h in base['hashes'].items() if p.startswith('docs/testing/'))
assert all(x['passed'] for x in read('lint.json'))
summary=render['samples'][-1]['summary'];counts=summary['counts'];difference=summary['difference'];assert counts['total']==sum(counts[k] for k in ['matched','review','unmatched'])
proof={'captured_at_utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'scope':'Bank header/KPI + Matching/Bank-to-GL + directly related projection/source/statement/access/capacity/approval negatives','backend':backend,'browser':{'checks':len(br['checks']),'screenshots':len(br['screenshots']),'proof':br['proof'],'scope':br['scope']},'actual_summary':summary,'financial_state_unchanged':True,'audit_local':local['audit'],'audit_testing':testing['audit'],'render':{'normal_seconds':[p['seconds'] for p in render['samples']],'isolated128_seconds':[p['seconds'] for p in cold['samples']],'cold_peak_bytes':cold['peak_bytes'],'scope':render['scope']},'migration_impact':'None;28 applied migrations/64tables','canonical_uat_unchanged':True,'earlier_evidence':['summary-tests.xml:7PASS2fixtureFAIL; original approved immutability and7day coverage guards correctly refused the attempted fixtures; corrected without bypass.','focused-final.xml:41PASS1fixtureFAIL; narrowed-window fixture included an older journal; fixed by excluding out-of-window records while retaining first-journal metadata, corrected deltaPASS.','Initial actual render ran alongside backend tests; not final latency evidence. Isolated128 before-daily render passed but warm1.65-2.08s justified compact encrypted daily sibling.','browser-layout-before-compact:21PASS; superseded by current compact-card screenshots.']}
write(str(O.relative_to(R)/'verification-summary.json'),json.dumps(proof,indent=2)+'\n')
gallery=['<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Ringkasan Rekonsiliasi Bank</title><style>body{font:15px system-ui;background:#f1faf4;color:#17372d;margin:24px}figure{background:white;padding:16px;border:1px solid #d5e9df;border-radius:12px}img{max-width:100%;height:auto}</style><h1>Empat kartu Rekonsiliasi Bank</h1><p>Fixture sintetis Testing; tiga kategori status disiapkan dengan bukti state yang sah. Bukan hasil transaksi SMA atau business UAT. Browser memakai login normal dan tidak membuat kasus/alokasi finansial.</p><a href="verification-summary.json">Hasil dan batas bukti</a>']
for x in br['screenshots']:
 n=html.escape(x['file']);gallery.append(f'<figure><figcaption>{n}</figcaption><img loading="lazy" src="browser/{n}" alt="{n}; data sintetis Testing"></figure>')
write(str(O.relative_to(R)/'index.html'),'\n'.join(gallery))
a=backend['assertions'];warm=[p['seconds'] for p in render['samples'][1:]];coldfirst=cold['samples'][0]['seconds']
delivery=f'''# Kartu ringkasan Rekonsiliasi Bank -hasil19November2026

Header operasional mengikuti susunan gambar kedua: Matched (Sesuai), Perlu Review, Unmatched, Bank-to-GL Difference. Ikon/status hijau-kuning-merah, persentase dan nilai mengikuti data sistem; empat kolom desktop, dua tablet, satu ponsel. CSS terisolasi, tanpa perubahan layout modul lain. Tekan Ctrl+F5.

Aktual SMA: **{counts['matched']} Matched /{counts['review']} Perlu Review /{counts['unmatched']} Unmatched**, total{counts['total']}; persentase85,3%/14,7%/0,0%. Seluruh221 matched sudah finalized; pending approval0. Kartu tetap menghitung seluruh rekening/periode terpilih saat daftar menampilkan filter38 review, pencarian atau halaman tertentu.

Selisih mutasi Bank-to-GL **Rp0** untuk01-31Oktober2026. Net bank dan GL masing-masing-32.109.385,0000. Kalkulator decimal existing dipakai bersama oleh kartu dan tab Bank-to-GL. Nilai nol net tidak berarti seluruh transaksi cocok;38 review tetap dipertahankan. Saldo closing GL historis masih null karena baseline belum lengkap. Tidak ada tren terhadap periode sebelumnya yang direka; angka dan batas visual pada mockup tidak disalin. Klik nominal untuk membuka bukti/periode tepat pada tab Bank-to-GL.

Bukti final: **45 tes backend unik/{a} assertions**, hasil terakhir tiap kasus lulus; **{len(br['checks'])} pemeriksaan browser native/{len(br['screenshots'])}PNG** lulus pada fixture sintetis. Perhitungan net/signed/FC, prior-period trend/zero baseline, stale reference policy, finalized history, empty/filter/page, permission/source/cutoff, original bank/GL capacity/approval negatives dan cache corruption/replay diuji terfokus. [JUnit dan provenance](../evidence/bank-summary/2026-11-19/backend-provenance.json). Bukti awal gagal dipertahankan: fixture mencoba memodifikasi statement approved, memerlukan matching di luar7day coverage, dan mengirim jurnal di luar window. Guard benar-benar menolak; fixture diperbaiki tanpa menghapus assertion atau melemahkan perlindungan.

Pemeriksaan performa menemukan cache katalog terlalu besar untuk empat KPI. Ringkasan harian terenkripsi kini hanya memuat tanggal dan total signed, dihitung dari GL yang telah diverifikasi. Sibling daily/full memiliki kind terikat dan menolak ciphertext replay; context/source/code/row proof, hak akses,900second verified age dan invalidation sama. Alokasi/approval tidak membaca cache ini. Warm actual CLI controller+Blade{min(warm):.3f}-{max(warm):.3f}s,0rawSAPpayload queries; bukan klaim latensi HTTP/browser pengguna atau benchmark15.000transaksi/10pengguna. Cold128MiB berhasil,{coldfirst:.3f}s, peak{cold['peak_bytes']}bytes; cold build/fresh Bank-to-GL masih lebih lambat. Percobaan concurrent dan sebelum daily disimpan terpisah; tidak dijadikan hasil latensi akhir.

Tidak ada perubahan finansial/policy/migrasi: actual3kasus/221alokasi/3snapshot tetap sama,259mutasi asli termasuk referensi diverifikasi, seluruh state/task/kapasitas dan rantai audit lokal{local['audit']['authenticated_events']} serta Testing{testing['audit']['authenticated_events']}valid. Global autoapproval dan pengecualian referensi event yang sama tetap aktif; tidak ada job baru, grant role, SAP business write atau deployment Production. Worker22188/web17112/SAP21352/intake9760 dipertahankan. Canonical business UAT tidak diubah.

[Panduan pengguna](../guides/BANK_SUMMARY_CARDS.md) | [Relasi dan dictionary](../architecture/BANK_SUMMARY_CARDS.md) | [File perubahan](BANK_SUMMARY_CHANGED_FILES.md) | [Ringkasan bukti](../evidence/bank-summary/2026-11-19/verification-summary.json) | [Screenshot](../evidence/bank-summary/2026-11-19/index.html) | [SourceZIP](../evidence/bank-summary/2026-11-19/review-source.zip).

Rollback: bandingkan hash terbaru, pulihkan hanya delta source/controller/view/CSS/projection milik tugas ini. Pertahankan alokasi, approval, source/policy, histori dan perubahan alokasi paralel. Tidak perlu reset database atau worker reload. Otorisasi implementasi diberikan sebelumnya; tidak meminta ulang persetujuan per fase. Bukti browser teknis bukan persetujuan UAT bisnis; Gmail tetap menunggu konfigurasi.
'''
write('docs/reviews/BANK_SUMMARY_DELIVERY.md',delivery)
headers=['00_START_HERE/README.md','docs/CODEX_READ_FIRST.md','docs/CURRENT_PHASE.md','docs/DECISION_LOG.md','docs/HANDOVER_LOG.md']
if not (O/'documentation-before.zip').exists():
 with zipfile.ZipFile(O/'documentation-before.zip','x',zipfile.ZIP_DEFLATED) as z:
  for p in headers:z.write(R/p,p)
marker='BANK_SUMMARY_20261119';start=f'<!-- {marker} -->';end=f'<!-- /{marker} -->'
for p in headers:
 old=(R/p).read_text(encoding='utf8')
 if start in old:old=old[:old.index(start)]+old[old.index(end)+len(end):].lstrip('\r\n')
 link='../docs/reviews/BANK_SUMMARY_DELIVERY.md' if p.startswith('00_') else 'reviews/BANK_SUMMARY_DELIVERY.md'
 block=f'''{start}
Latest19November2026: operational Bank header has four requested status/difference cards. Authenticated exclusive counts ignore list status/search/page:221matched/38review/0unmatched,total259. Original net movement comparison Oct1-31 difference0; historical GL closing remains unknown, no invented trend/threshold. Cache daily sibling retains fresh source/row/code/rights/expiry proof and type separation.45unique backend tests/{a}assertions +{len(br['checks'])}native browser checks pass by latest results. Actual3cases/221allocations/3snapshots, global autoapproval/reference exception, workers and canonical UAT unchanged; no schema/SAP business writes/Production. Read [delivery]({link}), manual, architecture and evidence; preserve concurrent allocation editor and financial history. Warm actual CLI{min(warm):.3f}-{max(warm):.3f}s, cold128MiB{coldfirst:.3f}s is separately documented; no production-load claim. Scope Bank Matching/Bank-to-GL and direct evidence/access/capacity/approval dependencies, no unrelated sweep. Latest UI change only, original autoapproval/ref authority stays active. Rollback only owned source delta after current hash check; user approval already authorized.
{end}

'''
 (R/p).write_text(block+old,encoding='utf8')
owned=[p for p in base['hashes'] if p.startswith('faros-app/')]
new=['faros-app/app/Services/Reconciliation/BankWorkspaceSummary.php','faros-app/resources/views/workspace/pages/bank-summary.blade.php','faros-app/public/css/bank-summary.css','faros-app/tests/Feature/BankWorkspaceSummaryTest.php']+['scripts/'+n for n in ['qa-bank-summary.php','bank-summary-browser.py','bank-summary-profile.php','bank-summary-final-check.php','bank-summary-runtime.php','bank-summary-delivery.py']]+['docs/reviews/BANK_SUMMARY_PLAN.md','docs/reviews/BANK_SUMMARY_DELIVERY.md','docs/guides/BANK_SUMMARY_CARDS.md','docs/architecture/BANK_SUMMARY_CARDS.md']
with zipfile.ZipFile(O/'source-before.zip') as z:original={p:z.read(p).decode('utf-8-sig') for p in z.namelist()}
patch=[]
for p in owned+new:
 old=original.get(p,'');now=(R/p).read_text(encoding='utf-8-sig');patch.extend(difflib.unified_diff(old.splitlines(keepends=True),now.splitlines(keepends=True),fromfile='a/'+p if p in original else '/dev/null',tofile='b/'+p))
write(str(O.relative_to(R)/'source.patch'),''.join(patch))
paths=owned+new+headers;inventory='# Bank summary changed files\n\nNo schema/migration change. Four existing source files modified; new view-only service/partial/CSS, focused tests, helpers and docs. Originals/source patch/hash manifest supplied; compare current hashes before rollback and preserve all financial/parallel work.\n\n| File | Kind | SHA256 |\n|---|---|---|\n'
for p in paths:inventory+=f'| `{p}` | {"modified" if p in owned or p in headers else "new"} | `{digest(R/p)}` |\n'
write('docs/reviews/BANK_SUMMARY_CHANGED_FILES.md',inventory);paths.append('docs/reviews/BANK_SUMMARY_CHANGED_FILES.md')
with zipfile.ZipFile(O/'review-source.zip','w',zipfile.ZIP_DEFLATED) as z:
 for p in paths:z.write(R/p,p)
with zipfile.ZipFile(O/'review-source.zip') as z:assert z.testzip() is None
write(str(O.relative_to(R)/'SHA256.json'),json.dumps({str(p.relative_to(O)):digest(p) for p in O.rglob('*') if p.is_file() and p.name!='SHA256.json'},indent=2)+'\n')
print(json.dumps({'backend':backend,'browser':len(br['checks']),'actual':counts,'source_files':len(paths)}))
