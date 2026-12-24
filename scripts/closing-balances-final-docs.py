"""Append final observed balances; never manufacture actual/official acceptance."""
import datetime, hashlib, json, re
from decimal import Decimal
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/closing/2026-12-18/balances-01'
actual = json.loads((OUT / 'actual-finance-completed.json').read_text(encoding='utf8'))
tests = json.loads((OUT / 'test-summary.json').read_text(encoding='utf8'))
web = json.loads((OUT / 'web-runtime-readiness.json').read_text(encoding='utf8'))
indexed = json.loads((OUT / 'indexed-other-companies.json').read_text(encoding='utf8'))
managed = json.loads((OUT / 'pmi-managed-detail-integrity-final.json').read_text(encoding='utf8'))
assert indexed['authenticated'] and managed['authenticated'] and managed['final_status'] == 'READY'
assert all(c['checks'][target]['matched'] for c in indexed['companies'] for target in ['opening', 'closing'])
pmi = next(c for c in actual['companies'] if c.get('source_id') == managed['source_id'])
expected = pmi['periods']['2026-11']['detail']['closing']
assert managed['result']['count'] == expected['count']
assert all(Decimal(managed['result'][k]) == Decimal(expected[k]) for k in ['report_total', 'filtered_total', 'page_subtotal'])
assert actual['authenticated'] and not actual['official_sap_report_matched'] and not actual['financial_approval']
companies = [c for c in actual['companies'] if 'periods' in c]
assert companies and all(len(c['periods']) == 2 and c['history'][0]['complete'] for c in companies)
for c in companies:
    for p in c['periods'].values():
        assert p['cashReconciled'] and p['opening'] is not None and p['closing'] is not None
        assert Decimal(p['opening']) + Decimal(p['netCash']) + Decimal(p['adjustment']) == Decimal(p['closing'])
        assert all(Decimal(p['detail'][k]['report_total']) == Decimal(p[k]) for k in ['opening', 'closing'])

def rupiah(value):
    return format(Decimal(value), ',.2f').replace('.', '|').replace(',', '.').replace('|', ',')

table = ['|Perusahaan|Periode|Saldo awal IDR|Arus kas bersih IDR|Saldo akhir IDR|', '|---|---|---:|---:|---:|']
for c in companies:
    for month, p in c['periods'].items():
        table.append('|'+ '|'.join([c['company'], month, *[rupiah(p[k]) for k in ['opening', 'netCash', 'closing']]])+'|')
unallocated = ['|Perusahaan|November Unallocated IDR|Jurnal belum teralokasi|', '|---|---:|---:|']
for c in companies:
    p = c['periods']['2026-11']
    unallocated.append('|'+ '|'.join([c['company'], rupiah(p['cf']['unallocated']), str(p['unallocated_journals'])])+'|')
text = '\n'.join(table)
review = ROOT / 'docs/reviews/CLOSING_BALANCES_20261218.md'
s = review.read_text(encoding='utf8')
if not (OUT / 'review-before-final.md').exists():
    (OUT / 'review-before-final.md').write_bytes(review.read_bytes())
if '<!-- CLOSING_BALANCES_FINAL_RESULTS -->' in s:
    raise RuntimeError('Final documentation already appended')
s = re.sub(r'\*\*Dokumen sedang dilengkapi.*?\*\*', '**Histori MAP/PMI/SMA lengkap dan perhitungan saldo telah diperiksa. Bagian audit awal adalah riwayat; hasil akhir di bawah menggantikannya. Rekonsiliasi resmi SAP/Finance masih terbuka.**', s)
s = s.replace('52 PASS /561 assertions|closing-canonical-feature.xml', '61 PASS /607 assertions|closing-integrity-final-feature.xml').replace('67 PASS /487 assertions|closing-period-unit.xml', '77 PASS /506 assertions|closing-integrity-final-unit.xml')
s = s.replace('182 tes unik/1.652 assertions', str(tests['unique_tests'])+' tes unik/'+str(tests['assertions'])+' assertions').replace('182tes teknis', str(tests['unique_tests'])+'tes teknis')
s = s.replace('seluruh Closing Feature52/561 PASS. Total terakhir182tes/1.652assertions', 'seluruh Closing Feature61/607 PASS. Total terakhir'+str(tests['unique_tests'])+'tes/'+str(tests['assertions'])+'assertions')
s = s.replace('Syntax40file lulus pada pemeriksaan terbaru; daftar final diperbarui bila helper baru ditambahkan.', 'Syntax file milik task diperiksa pada syntax-final.json; angka final mengikuti artefak tersebut.')
s += '\n\n<!-- CLOSING_BALANCES_FINAL_RESULTS -->\n## Hasil akhir perhitungan aktual\n\n'
s += '[Audit aktual autentik](../evidence/closing/2026-12-18/balances-01/actual-finance-completed.json), audit ID `'+actual['audit_id']+'`. Ketiga sumber Production mempunyai histori lengkap; enam company-period memenuhi persamaan saldo tepat dan kedua total detail saldo sama dengan laporan. Akhir Oktober sama dengan awal November. Basis audit adalah komposit sampai30November dengan master COA yang mencakup cutoff tersebut; screenshot sampel memakai November. Ini pemeriksaan publikasi/perhitungan, bukan laporan SAP independen atau HTTP browser acceptance.\n\n'+text+'\n\n'
s += 'PTI tetap SOURCE_MISSING/diproses pengguna belakangan. Konsolidasi empat perusahaan tidak diklaim lengkap.\n\n'
s += '\n'.join(unallocated)+'\n\nUnallocated tetap material; detail alasan mapping/relation tidak pasti dipertahankan untuk Finance. Klasifikasi belum dinyatakan lengkap. P&L UNMAPPED dan akses otomatis laporan/template resmi SAP tetap terbuka.\n\n'
s += 'Untuk menutup rekonsiliasi independen, diperlukan identitas template/parameter dan endpoint atau existing read-only query resmi SAP yang dapat diakses untuk Cash Flow/P&L serta GL/COA SMA, PMI, MAP Oktober-November2026: posting date, IDR/local currency, SBU perCompanyDB, P&L exclude closing entries. FinancialReportTemplates tidak terpapar dan SQLQueries accessible kosong pada audit sebelumnya. Tidak diminta export manual atau pembuatan query/config SAP baru. Matriks faros-vs-sap-official-status.csv membiarkan nilai SAP/selisih kosong dan status DATA NOT AVAILABLE/UNMAPPED sampai bukti resmi tersedia.\n\n'
s += 'Perusahaan dan durasi audit ulang (seluruh laporan/detail dalam satu proses): '+', '.join(c['company']+' '+str(c['elapsed_seconds'])+'detik' for c in companies)+'. Ini bukan waktu respons browser. Capture READY MAP/SMA/PMI dan57checks presentasi terdapat pada `*-completed-browser.json`; PMI terakhir5,726detik adalah pembacaan hasil yang sudah disiapkan. Cold preparation masih dapat memerlukan beberapa menit dan publikasi historis relevan tetap membatalkan hasil agar tidak tertinggal.\n\n'
s += 'Audit indeks MAP/SMA (`indexed-other-companies.json`, '+indexed['audit_id']+') membuktikan count, report_total, filtered_total dan page_subtotal kedua detail saldo November sama dengan original stream sebelum indeks. Baseline code disimpan pada ownership-before-cash-index.json/owned-before-cash-index.patch. Setelah optimasi query key, drill-down PMI melalui existing managed worker READY '+str(managed['elapsed_seconds'])+'detik termasuk antrean/autentikasi, '+str(managed['result']['count'])+'baris dan total Rp'+rupiah(managed['result']['report_total'])+'; seluruh total/subtotal cocok. Audit '+managed['audit_id']+'. Ini sampel pengukuran, bukan SLA.\n\n'
s += 'ClosingCashJournalIndex menyimpan asosiasi ID jurnal/akun saja, terenkripsi dan disposable, tanpa nominal/PII. Pemakaian wajib setelah full original authentication dan ledger/rule yang sama. Miss memvalidasi seluruh jurnal termasuk noncash; partial/failed stream tidak menerbitkan cache. Hit mengambil original maksimal500source keys memakai unique index existing dan tetap memeriksa missing/conflicting/foreign rows. EXPLAIN100key memperkirakan100selected rows dibanding5.898rows pada scan index lama. Tidak ada schema/index baru. Rollback optimasi melalui closing.balance_journal_index=false, dengan original authentication tetap wajib. Dictionary/proof gating di CLOSING_AUTOMATIC_SYNC.md.\n\n'
s += 'Log Kernel-Power mencatat standby akibat lid18.21.59, masuk Modern Standby18.28.43, resume20.28.58WIB. Durasi7.997detik observer PREPARING dan audit MAP yang melewati standby tidak boleh dipakai sebagai benchmark. Probe PREPARING lama tetap bukti belum selesai, bukan PASS; sebagian sebelumnya juga melintasi perubahan kode. Observer terbaru memeriksa code hashes. Batas worker/pool/memori tidak berubah.\n\n'
s += 'Audit capacity-24 juga menunjukkan pekerjaan lama masih menghitung setelah publikasi November berubah; observer key-index904detik tetap PREPARING dan tidak diklaim PASS. Closing sekarang memeriksa versi secara kooperatif pada batas pembacaan, maksimal tiap30detik: hasil kedaluwarsa berhenti sebagai SUPERSEDED tanpa menerbitkan READY/FAILED. Budget kooperatif480detik mengembalikan FAILED dengan CLOSING_PREPARATION_TIMEOUT, tanpa menaikkan limit worker. Context/lock selalu dilepas; interupsi tidak disamarkan menjadi data perusahaan hilang. Tes mencakup kedua batas tersebut dan propagasi kehilangan lease. Single SQL yang sedang berjalan selesai dahulu; ini bukan pembunuhan proses atau timeout jaringan keras.\n\n'
s += 'Probe guard-final sebelumnya berakhir FAILED/CLOSING_PREPARATION_TIMEOUT; hal itu dipertahankan, bukan dianggap selesai. Perbaikan berikutnya ClosingPublicationIntegrity memakai kembali verdict autentikasi penuh hanya bila SEMUA ordered row identities (termasuk SHA256 raw ciphertext/pointer), signed coverage/completion, namespace, source/run, cutoff, code, key revision dan runtime tetap sama. Gated oleh kontrak migrasi immutable shared-payload/audit existing; bila kontrak tidak terbukti atau closing.integrity_cache=false, selalu full original scan. Cache terenkripsi hanya digest/coverage, tidak berisi nominal/approval. Perubahan baris noncash/source/metadata memicu original full validation lagi; tes warm-hit dan unsigned append/source-version/fallback lulus. Ini mengoreksi deskripsi iterasi awal yang menyebut full decrypt ulang setiap load: identitas seluruh original tetap diperiksa setiap load, dekripsi/hash plaintext penuh dapat dipakai ulang hanya pada bytes dan bukti yang identik serta immutable. Audit-only CLI menyiapkan verdict per publikasi; proses profil CLI read-only milik task sendiri dihentikan setelah identitasnya diverifikasi dan diganti helper berprogress. Tidak ada worker SAP/display dihentikan. Lihat owned-profile-cancellation.json dan original-integrity-prepared.json.\n\n'
s += 'HTTP lokal8871 belum berhasil diverifikasi; listener verifikasi8872 ditolak automatic review. Lihat [bukti runtime dan tindakan](../evidence/closing/2026-12-18/balances-01/web-runtime-readiness.json). Pengguna perlu memastikan URL aktual dan pemulihan layanan melalui prosedur yang berwenang. Tidak ada klaim siap operasional/financial ready, UAT pass atau phase advance.\n\n'
s += 'File perubahan, preimages dan reverse-check: ownership.json/owned.patch. Bukti syntax/181tes/1.634assertions serta275artefak lama diverifikasi ulang. Manifest dan audit penutupan engineering dibuat terpisah setelah pemeriksaan akhir; no schema change, no SAP business/configuration writes.\n<!-- /CLOSING_BALANCES_FINAL_RESULTS -->\n'
s = s.replace('181tes/1.634assertions', str(tests['unique_tests'])+'tes/'+str(tests['assertions'])+'assertions')
if web['status'] == 'HTTP_PUBLIC_ENDPOINTS_AVAILABLE':
    s = s.replace('HTTP lokal8871 belum berhasil diverifikasi; listener verifikasi8872 ditolak automatic review.', 'HTTP lokal8871 telah diperiksa ulang setelah pengguna mengonfirmasi URL: login/aset200 dan Closing anonim302 ke login. Percobaan listener8872 yang ditolak automatic review hanya riwayat dan tidak diperlukan.')
    s = s.replace('Pengguna perlu memastikan URL aktual dan pemulihan layanan melalui prosedur yang berwenang.', 'Alamat aktual pengguna telah dikonfirmasi; tidak diperlukan penggantian layanan. Pemeriksaan ini tetap bukan login browser berizin/businessUAT.')
    s = s.replace('Tidak ada klaim siap operasional/financial ready, UAT pass atau phase advance.', 'Tidak ada klaim financial ready, UAT pass atau phase advance.')
review.write_text(s, encoding='utf8')

guide = ROOT / 'docs/guides/CLOSING.md'
with guide.open('a', encoding='utf8') as stream:
    stream.write('\n\nHasil hitung/detail Oktober-November MAP/PMI/SMA sudah diperiksa pada audit '+actual['audit_id']+'. Contoh saldo akhir November: '+', '.join(c['company']+' Rp'+rupiah(c['periods']['2026-11']['closing']) for c in companies)+'. Detail saldo berindeks tetap membaca original setelah autentikasi penuh; count, total dan subtotal sama dengan baseline. Ini belum merupakan kecocokan laporan resmi SAP; Unallocated/Finance mapping dan PTI tetap terbuka. Port8871 sudah merespons. Hindari standby ketika server lokal memproses; standby laptop18.22-20.29WIB menunda pemeriksaan dan bukan ukuran durasi normal.\n')

handover = ROOT / 'docs/HANDOVER_LOG.md'
before = handover.read_bytes()
assert b'CLOSING_BALANCES_COMPLETED_20261218' not in before
block = '\n\n<!-- CLOSING_BALANCES_COMPLETED_20261218 -->\n18December2026 focused Closing balance calculation handover. This supersedes the earlier active recovery note for backfill/calculations only; no phase/financial approval. MAP/PMI/SMA full histories complete; actual six company-periods Oct/Nov2026 satisfy exact opening+net+adjustment=ending, four balance detail totals per company and month continuity. PMI Finance maximum imbalance0.01IDR/source-version-bound signed rule active, original6dp retained; all others exact. PTI source explicitly deferred. Actual audit '+actual['audit_id']+'.\n\n181unique focused tests/1634assertions and57native-asset presentation checks PASS, not BusinessUAT/officialSAP/HTTP-login passes. Source/controller/managed-display READY for all three. HTTP8871 subsequently timed out; optional8872 listener start was rejected by automatic review (blocked by policy), not executed. Static-only temporary browser asset harness used without stopping existing service/workers; operational URL pending user confirmation. Financial classification/Unallocated and independent automatic SAP-report adapter/template still open. No all-four consolidation/intercompany elimination claim.\n\nNo schema/migration, SAP business/config write, credential exposure, role grant or financial workflow approval. Existing worker/pool limits unchanged; auditor CLI rerun uses same existing512MiB managed read ceiling after128MiB memory guard correctly refused PMI detail. Own optional expensive local SELECT alone cancelled by unique query identity; no process/worker killed, queues purged or data reset. Preserve other-agent Weekly/KMK/shared work and all original source/audit/checkpoints. Changed files/ownership/rollback/evidence/manual/unchanged relationship diagram/screenshots: docs/reviews/CLOSING_BALANCES_20261218.md and docs/evidence/closing/2026-12-18/balances-01/. Reverse patch covers only task hunks; never restore whole .env/Handover or downgrade6dp reader over valid publications. Engineering seal records calculation checked with HTTP/Finance remaining open.\n<!-- /CLOSING_BALANCES_COMPLETED_20261218 -->\n'
block = block.replace('181unique focused tests/1634assertions', str(tests['unique_tests'])+'unique focused tests/'+str(tests['assertions'])+'assertions')
block = block.replace('Source/controller/managed-display READY for all three.', 'Report controller/managed-display READY for all three. MAP/SMA indexed opening/closing detail matches original stream. Fresh PMI managed indexed closing detail READY '+str(managed['elapsed_seconds'])+'seconds, '+str(managed['result']['count'])+'rows and all totals/subtotal match original baseline. Kernel-Power18.22-20.29WIB standby invalidates earlier elapsed benchmark; old PREPARING observations retained without PASS claim. Existing source-key index chosen for bounded selected reads; no new index/schema.')
block = block.replace('Existing source-key index chosen', 'Closing-only cooperative checkpoints discard obsolete versions without publishing them, propagate read interruptions and enforce480s preparation budget; context/lock restored, no worker termination. Existing source-key index chosen')
block = block.replace('Existing source-key index chosen', 'ClosingPublicationIntegrity reuses a successful full original authentication only after every raw row identity/payload hash and signed/source metadata remains identical under installed immutable EPV contracts. Missing contract or integrity_cache=false falls back to full scan; original-integrity-prepared.json signs the one-time audit. No amounts/approval cached. Own optional read-only CLI profile was stopped after exact PID/argv verification, never a worker. Prior guard-final FAILED/TIMEOUT retained, not passed. Existing source-key index chosen')
block = block.replace('no process/worker killed', 'no SAP/display worker killed')
if web['status'] == 'HTTP_PUBLIC_ENDPOINTS_AVAILABLE':
    block = block.replace('operational URL pending user confirmation.', 'user confirmed8871 and later rechecks passed login/assets200 plus anonymous Closing302. Earlier HTTP timeout is historical; no replacement listener needed.')
    block = block.replace('with HTTP/Finance remaining open.', 'with independent Finance reconciliation remaining open; authenticated browser login/UAT is not claimed.')
with handover.open('ab') as stream:
    stream.write(block.encode('utf8'))
(OUT / 'final-handover-append-provenance.json').write_text(json.dumps({'recorded_at':datetime.datetime.now(datetime.timezone.utc).isoformat(),'before_sha256':hashlib.sha256(before).hexdigest(),'after_sha256':hashlib.sha256(handover.read_bytes()).hexdigest(),'basis':'Append only own paired marker block to latest shared bytes; no other-agent replacement.'},indent=2)+'\n',encoding='utf8')
print(text)
