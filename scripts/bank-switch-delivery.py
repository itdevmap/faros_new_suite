"""Package only the bank transaction switching correction and its focused evidence."""
import collections,datetime,difflib,hashlib,html,json,statistics,subprocess,zipfile
from pathlib import Path
import xml.etree.ElementTree as ET
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/bank-switch-performance/2026-11-19'
def read(name):return json.loads((OUT/name).read_text(encoding='utf-8-sig'))
def write(path,value):path.write_text(value,encoding='utf8')
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
now=datetime.datetime.now(datetime.timezone.utc).isoformat()
base=read('baseline.json');owner=read('ownership.json');cases={}
for name in ['focused-attempt01.xml','related-regression.xml','focused-delta.xml','focused-sync-final.xml']:
 for c in ET.parse(OUT/name).getroot().findall('.//testcase'):
  cls=c.get('classname') or c.get('class');status='FAIL' if c.find('failure') is not None or c.find('error') is not None else 'SKIP' if c.find('skipped') is not None else 'PASS'
  cases[(cls,c.get('name'))]={'class':cls,'name':c.get('name'),'status':status,'assertions':int(c.get('assertions','0')),'evidence':name}
counts=collections.Counter(c['status'] for c in cases.values());tests={k:counts[k] for k in ['PASS','FAIL','SKIP']};tests.update(unique_cases=len(cases),assertions=sum(c['assertions'] for c in cases.values()))
browser=read('browser/results.json');before=read('actual-render-before.json');after=read('actual-render-after.json');local=read('final-local.json');testing=read('final-testing.json')
changed=[f for f in owner['source_ownership'] if (ROOT/f).is_file() and (f not in base['hashes'] or sha(ROOT/f)!=base['hashes'][f])]
with zipfile.ZipFile(OUT/'source-before.zip') as z:originals={n:z.read(n) for n in z.namelist()}
patch=[];lint=[]
for f in changed:
 a=originals.get(f,b'').decode('utf-8-sig').splitlines(keepends=True);b=(ROOT/f).read_text(encoding='utf-8-sig').splitlines(keepends=True);patch.extend(difflib.unified_diff(a,b,fromfile=('a/'+f if f in originals else '/dev/null'),tofile='b/'+f))
 if f.endswith('.php'):
  r=subprocess.run(['php','-l',str(ROOT/f)],capture_output=True,text=True);lint.append({'path':f,'passed':r.returncode==0})
write(OUT/'implementation.patch',''.join(patch))
with zipfile.ZipFile(OUT/'changed-source.zip','w',compression=zipfile.ZIP_DEFLATED) as z:
 for f in changed:z.write(ROOT/f,f)
uat={f:sha(ROOT/f)==h for f,h in base['hashes'].items() if f.startswith('docs/testing/')}
source={'captured_at_utc':now,'files':[{'path':f,'sha256':sha(ROOT/f),'new':f not in base['hashes']} for f in changed],'php_lint':lint,'uat_preserved':uat,'migration_impact':'None; both schemas retain 28 applied migrations / 64 tables.'};write(OUT/'source-final.json',json.dumps(source,indent=2)+'\n')
warm=[s['seconds'] for s in after['samples'][1:]];gain=round((1-statistics.median(warm)/statistics.median(s['seconds'] for s in before['samples']))*100,1)
checks={'latest_focused_no_failures':tests['FAIL']==0,'php_lint':all(x['passed'] for x in lint),'uat_preserved':all(uat.values()),'browser':not browser['failure'] and all(c['passed'] for c in browser['checks']),'browser_fixture_retired':browser.get('qa_retired') is True,'own_browser_server_stopped':browser['processes_stopped'],'local_integrity':not local.get('failure') and all(local['checks'].values()),'testing_integrity':not testing.get('failure') and all(testing['checks'].values()),'actual_selected_and_no_errors':all(s['selected_expected'] and not s['error_present'] for s in after['samples']),'warm_actual_render_under_2s':all(s['seconds']<2 for s in after['samples'][1:]),'warm_does_not_reload_snapshot':all(s['raw_snapshot_query_count']==0 for s in after['samples'][1:])}
summary={'captured_at_utc':now,'scope':'Bank Matching selection correction only; not full application or business UAT','tests':tests,'cases':list(cases.values()),'checks':checks,'browser_checks':len(browser['checks']),'actual_median_improvement_percent':gain,'source':source,'limits':['Actual timing is CLI controller plus complete Blade rendering, not authenticated HTTP from user browser.','Final HTTP/browser timing uses isolated small synthetic Testing fixture, one session.','First immutable projection build measured 14.682 seconds; expires after at most 15 minutes.','No 15k rerun, full application sweep, live financial approval, SAP write, Gmail change or Production certification.'],'retained_attempt_notes':['focused-delta.xml first active-sync negative used nonexistent request_key fixture field; corrected to idempotency_key in focused-sync-final.xml, no application bypass.','browser-attempt01 functional checks passed but latency overlapped transactional backend tests; final browser run measured after backend tests and includes final pointer-event rule.']};write(OUT/'summary.json',json.dumps(summary,indent=2)+'\n')
gallery=['<!doctype html><html lang="id"><meta charset="utf-8"><title>Bank switching verification</title><style>body{font:16px system-ui;background:#f1faf4;color:#17372d;max-width:1400px;margin:auto;padding:24px}img{max-width:100%;border:1px solid #d5e9df}figure{margin:25px 0}</style><h1>Perpindahan transaksi Bank</h1><p>Fixture sintetis di database Testing terpisah, bukan hasil saldo SMA atau business UAT.</p>']
for shot in browser['screenshots']:
 link='browser/'+shot['file'];gallery.append('<figure><figcaption>'+html.escape(shot['file'])+'</figcaption><a href="'+link+'"><img src="'+link+'"></a></figure>')
write(OUT/'screenshots.html','\n'.join(gallery))
rows='\n'.join('|'+x['view']+'|'+str(x['width'])+'|'+str(min(x['click_to_settled_seconds']))+'|'+str(max(x['click_to_settled_seconds']))+'|' for x in browser['latency'])
files='\n'.join('- `'+f+'`' for f in changed)
report=f"""# Perbaikan perpindahan transaksi Bank

19 November 2026 WIB. Permintaan pengguna: Daftar Mutasi Bank lambat saat berpindah transaksi. Perbaikan tersedia lokal di port 8871. Persetujuan berasal dari permintaan perbaikan ini dan otorisasi sebelumnya; tidak membuka fase/deployment baru.

## Hasil yang terukur

Pada sumber SMA Testing, rekening asli berisi 259 transaksi, snapshot sampai **18 November 2026** (ID fa3c6228), controller lengkap dan render Blade diukur melalui CLI dengan aktor existing yang berhak. Sebelum: **14,012 dan 14,797 detik**, 731 query per pilihan. Setelah snapshot pertama terbuka: **{min(warm)} sampai {max(warm)} detik**, 90 query, nol pembacaan ulang payload snapshot. Median membaik sekitar **{gain}%**. Kandidat pada sampel tetap 411 dan transaksi terpilih sesuai pada seluruh sampel; tidak ada error bukti. Ini pengukuran backend lengkap, bukan klaim HTTP browser pengguna. [Sebelum](../evidence/bank-switch-performance/2026-11-19/actual-render-before.json), [sesudah](../evidence/bank-switch-performance/2026-11-19/actual-render-after.json).

Pengukuran core terpisah pada snapshot September-7 November juga menunjukkan 11-12 detik habis pada full snapshot read, ditambah 325 query kandidat. Sesudah: 0,246-0,549 detik pada pengulangan. Artefak mentah disimpan, tidak digabung menjadi satu skenario.

Browser akhir menggunakan login normal, fixture kecil sintetis, satu sesi, setelah regresi backend selesai. Empat perpindahan di setiap tampilan/ukuran berikut dihitung dari klik sampai loading selesai:

|Tampilan|Lebar px|Tercepat detik|Terlambat detik|
|---|---:|---:|---:|
{rows}

## Perubahan dan kontrol bukti

- Snapshot/GL/payment pendukung yang immutable diproyeksikan sekali untuk tampilan, dienkripsi di private file cache dan dibatasi maksimal 15 menit/8 MiB JSON. Setiap request memeriksa ulang hak akses, akun aktif, source/version/CompanyDB, cut-off, completed publication, signed coverage, sync baru, mapping/currency dan fingerprint seluruh identitas/versi baris. Trigger database existing menolak UPDATE/DELETE pada snapshot asli; tambahan baris mengubah fingerprint dan memaksa pembacaan/authentication lengkap.
- Kapasitas Bank dan GL dibaca fresh secara batch. Setiap allocation tetap diautentikasi terhadap kasus, signed approved snapshot dan payload asli. Hanya proof dalam satu pemanggilan yang dibagi; tidak ada cache kapasitas lintas request. Create/submit/review/approve tetap memakai full financial evidence existing.
- State di Smart Matching diverifikasi secara batch dengan proof terbaru; penolakan replay tetap berlaku.
- Saat memilih berurutan, pilihan terakhir diproses dan respons yang sudah digantikan tidak mengganti halaman. Hanya link transaksi tetap dapat diklik selama loading; kontrol lain tetap diblokir oleh shell existing. Gagal jaringan mempertahankan data sebelumnya dan menyediakan retry. Riwayat back tetap bekerja.
- ID transaksi manual sekarang dibatasi query rekening, periode/cut-off dan filter yang sama dengan daftar. View tetap mencatat `bank.workspace_viewed`/`matching.workspace_viewed`; tidak ada perubahan audit finansial atau posting SAP.

## Scope pengujian dan hasil

**{tests['PASS']} PASS / {tests['FAIL']} FAIL / {tests['SKIP']} SKIP**, {tests['assertions']} assertions, latest per identitas kasus dari invocation fokus dan delta tersimpan. Ini bukan satu full-suite invocation baru. Termasuk 11 kasus baru serta 52 regresi Bank HTTP, Bank matching/transfer, Smart Matching dan review kandidat manual. Negative mencakup ciphertext/expiry/scope cache, sumber berubah, sync berjalan, snapshot baru, currency mapping, permission dicabut, cut-off, immutability, extra row, allocation tidak terbukti, kapasitas setelah approval, double count/overcapacity, SoD, stale version dan replay.

Browser: **{len(browser['checks'])} pemeriksaan**, seluruhnya lulus bila checks summary true; manual dan Smart Matching pada 1440/390 px, klik berurutan, akses link saat loading, offline/retry, selected ID, history back, overflow dan JS error. Nol kasus/alokasi finansial dibuat oleh browser. Fixture dinonaktifkan dan server/browser milik pengujian dihentikan. [Bukti browser](../evidence/bank-switch-performance/2026-11-19/browser/results.json), [galeri](../evidence/bank-switch-performance/2026-11-19/screenshots.html), [provenance kasus](../evidence/bank-switch-performance/2026-11-19/summary.json). Percobaan fixture gagal dan pengukuran yang bercampur regresi disimpan dengan keterangan; bukan hasil akhir.

Audit lengkap local dan Testing valid pada pemeriksaan final. Provenance 259 transaksi dan state/task terkait diperiksa. Worker/web existing dipertahankan. Canonical UAT JSON/Markdown tidak berubah; tes teknis tidak menjadi business UAT. Tidak ada SAP/provider call atau finance action SMA oleh pekerjaan ini, selain audit pembacaan halaman. [Local](../evidence/bank-switch-performance/2026-11-19/final-local.json), [Testing](../evidence/bank-switch-performance/2026-11-19/final-testing.json).

## Migrasi dan relasi

Tidak ada migrasi, tabel atau kolom baru: kedua schema tetap 28 migrasi/64 tabel. Relasi existing tetap:

```mermaid
flowchart LR
    BT[BankTransaction] --> AS[ApprovedStatementSnapshot]
    AS --> ST[Statement dan bukti baris]
    BA[BankAccount] --> SS[SAP source dan immutable snapshot]
    SS -. autentikasi penuh saat build .-> VP[Private encrypted display projection]
    VP -. bukti tampilan .-> UI[Daftar dan kandidat]
    RC[Approved reconciliation snapshot] --> AL[BankAllocation]
    AL -. kapasitas fresh .-> UI
```

File dictionary tambahan: private cache `faros:bank:workspace:<scope hash>` berisi scope, verified_at UTC epoch, lines dan payments; dienkripsi/MAC melalui Crypt, dipisahkan runtime/database/account/snapshot/source-version/cut-off/config/code/row versions. Tidak berisi permission, approval atau consumed balance. Schema relasional tetap mengikuti ERD existing.

## Batas dan operasi

Pembukaan pertama masih **14,682 detik** untuk membangun dan memeriksa snapshot lengkap. Perubahan sumber/snapshot/cut-off/mapping, file cache hilang, atau umur cache mencapai 15 menit dapat memerlukan build lagi. Target cold-first-view belum selesai. Waktu actual bukan sertifikasi browser/server Production atau 10 pengguna; pengujian 15.000 transaksi sebelumnya tidak diulang untuk koreksi ini. Status bukti historis AR/AP, Gmail menunggu konfigurasi, EICAR dan Production tetap mengikuti handover VPN sebelumnya.

[Petunjuk pengguna](../guides/BANK_SWITCH_PERFORMANCE_GUIDE.md). **Ctrl+F5 sekali**, lalu lanjut memilih transaksi di layar yang sama. Tidak perlu upload/sync/approval ulang.

Rollback: cocokkan hash terbaru dan pulihkan hanya file milik koreksi dari source-before.zip; hilangkan service/tests/scripts baru hanya jika tidak dipakai perubahan selanjutnya. Pertahankan seluruh data/audit/statement/snapshot/case/approval/alokasi. Jangan flush cache atau reset database bersama. Cache tampilan berakhir sendiri; tidak ada migrasi untuk di-rollback. Dokumen dan manifest VPN terdahulu adalah snapshot historis sebelum koreksi ini.

## Berkas berubah

{files}

[Hash/lint](../evidence/bank-switch-performance/2026-11-19/source-final.json), [patch](../evidence/bank-switch-performance/2026-11-19/implementation.patch), [ZIP source](../evidence/bank-switch-performance/2026-11-19/changed-source.zip), [scope dan rollback](BANK_SWITCH_PERFORMANCE_PLAN.md).
"""
write(ROOT/'docs/reviews/BANK_SWITCH_PERFORMANCE_DELIVERY.md',report)
def section(path,marker,body,prepend=False):
 import re
 text=path.read_text(encoding='utf8');block='<!-- '+marker+' -->\n'+body.strip()+'\n<!-- /'+marker+' -->';pattern=r'<!-- '+re.escape(marker)+r' -->.*?<!-- /'+re.escape(marker)+r' -->'
 if re.search(pattern,text,re.S):text=re.sub(pattern,lambda m:block,text,flags=re.S)
 else:text=block+'\n\n'+text if prepend else text.rstrip()+'\n\n'+block+'\n'
 write(path,text)
status=f"""# Active correction delivered: Bank transaction switching, 19 November 2026

User requested slow Daftar Mutasi Bank selection fix. Focused impact: Bank manual/group Matching, Smart Matching, original Statements/SAP evidence and fresh approved capacity/permissions. Actual original full render 14.012-14.797s/731queries; warm current 0.35-0.733s/90queries, no raw snapshot reload. Cold first build still14.682s; encrypted immutable display cache up to15minutes, fresh source/publication/row identity/rights every read and capacity every request. Financial mutation full evidence unchanged. Latest scoped {tests['PASS']}PASS/{tests['FAIL']}FAIL/{tests['SKIP']}SKIP; browser{len(browser['checks'])} checks, synthetic only, isolated final run. First test fixture failure corrected without bypass; earlier browser timing overlapped transactional regressions and is not final isolated evidence. No schema/phase/Production/SAP business changes; UAT unchanged. Source patch/hash/baseline, audit, guide, screenshots and limits in [current delivery](reviews/BANK_SWITCH_PERFORMANCE_DELIVERY.md). Do not regenerate older VPN manifests over this correction; prior all-phase authorization persists. Earlier status below is historical where superseded."""
section(ROOT/'docs/CURRENT_PHASE.md','BANK_SWITCH_PERFORMANCE_20261119',status,True)
for f in ['docs/HANDOVER_LOG.md','docs/DECISION_LOG.md']:section(ROOT/f,'BANK_SWITCH_PERFORMANCE_20261119',status)
for f in ['00_START_HERE/README.md','docs/CODEX_READ_FIRST.md']:
 link='../docs/reviews/BANK_SWITCH_PERFORMANCE_DELIVERY.md' if f.startswith('00_') else 'reviews/BANK_SWITCH_PERFORMANCE_DELIVERY.md'
 section(ROOT/f,'BANK_SWITCH_PERFORMANCE_20261119','Latest correction19November2026: [Bank transaction switching delivery]('+link+'). Read CURRENT_PHASE before continuing; prior VPN evidence is historical for changed source. No new phase or Production approval.',True)
docfiles=[ROOT/f for f in ['docs/reviews/BANK_SWITCH_PERFORMANCE_PLAN.md','docs/reviews/BANK_SWITCH_PERFORMANCE_DELIVERY.md','docs/guides/BANK_SWITCH_PERFORMANCE_GUIDE.md','docs/CURRENT_PHASE.md','docs/HANDOVER_LOG.md','docs/DECISION_LOG.md','docs/CODEX_READ_FIRST.md','00_START_HERE/README.md']]
docfiles += [p for p in OUT.rglob('*') if p.is_file() and p.name!='deliverable-files.json']
write(OUT/'deliverable-files.json',json.dumps({'captured_at_utc':now,'files':[{'path':p.relative_to(ROOT).as_posix(),'sha256':sha(p)} for p in sorted(set(docfiles))]},indent=2)+'\n')
print(json.dumps({'tests':tests,'checks':checks,'source_files':len(changed),'php_lint':len(lint),'browser_checks':len(browser['checks'])}));raise SystemExit(0 if all(checks.values()) else 1)
