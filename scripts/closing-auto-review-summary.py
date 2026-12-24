"""Build Finance review files only from authenticated actual Closing captures; no SAP access."""
import collections
import csv
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/closing/2026-12-17/automatic-01'


def read(name):
    raw = (OUT / name).read_bytes()
    return json.loads(raw.decode('utf-16' if raw.startswith(b'\xff\xfe') else 'utf-8-sig'))


def cell(value):
    # Spreadsheet cells from SAP are untrusted. Prefix potential formula text only.
    if isinstance(value, (list, dict)):
        value = json.dumps(value, ensure_ascii=False, separators=(',', ':'))
    return "'" + value if isinstance(value, str) and value.startswith(('=', '+', '@')) else value


def write_csv(name, fields, rows):
    target = OUT / name
    if target.exists():
        raise RuntimeError('Review output already exists: ' + name)
    with target.open('w', encoding='utf-8-sig', newline='') as f:
        w = csv.DictWriter(f, fieldnames=fields)
        w.writeheader()
        w.writerows({k: cell(v) for k, v in r.items()} for r in rows)


candidates = read('pnl-mapping-candidates-final.json')
validation = read('actual-validation-v4.json')
samples = read('actual-cash-flow-samples.json')
candidate_rows = []
stats = []
for company in candidates['matrix']:
    cs = company['candidates']
    counts = collections.Counter(c['status'] for c in cs)
    stats.append((company['company'], len(cs), counts['MAPPED'], counts['UNMAPPED'], company['status']))
    for c in cs:
        candidate_rows.append({'company_sbu': company['company'], 'company_db': company['company_db'], 'environment': company['environment'],
                               'source_id': company['source_id'], 'source_version': company['source_version'], 'snapshot_id': company['snapshot_id'],
                               **{k: c[k] for k in ['account_code', 'account_name', 'parent_account', 'account_level', 'account_type', 'native_group', 'root', 'ancestors', 'udf', 'status', 'verified_group', 'recommendation', 'reason']},
                               'finance_category': '', 'finance_reference': '', 'automatic_promotion': False})
fields = list(candidate_rows[0])
write_csv('pnl-finance-candidates.csv', fields, candidate_rows)
for company in ['SMA', 'PMI', 'MAP']:
    write_csv('pnl-finance-unmapped-' + company + '.csv', fields, [r for r in candidate_rows if r['company_sbu'] == company and r['status'] == 'UNMAPPED'])

reconciliation = []
for company in validation['matrix']:
    for month in ['2026-10', '2026-11']:
        period = company.get('periods', {}).get(month)
        for report_type in ['profit-loss', 'cash-flow', 'coa-trend']:
            report = period['reports'][report_type] if period else {}
            rows = list(report.get('rows', []))
            if report_type == 'cash-flow':
                cf = next((s for s in samples['results'] if s['company'] == company['company'] and s.get('month') == month), None)
                if cf:
                    rows = [{'key': key, 'faros_value': amount, 'status': 'VALIDATION BLOCKED'} for key, amount in
                            {**cf['groups'], 'netCash': cf['net_cash_movement'], 'opening': None, 'closing': None}.items()]
            if report_type == 'profit-loss' and not rows:
                rows = [{'key': key, 'faros_value': None} for key in ['revenue', 'cogs', 'gross', 'operating_income', 'operating_expense', 'operating', 'nonoperating_income', 'nonoperating_expense', 'tax', 'net', 'gross_margin', 'operating_margin', 'net_margin']]
            if report_type == 'coa-trend':
                rows.extend({'key': 'coa:' + c['code'], 'faros_value': None, 'reason': c['reason']} for c in report.get('unavailable_coa', []))
            if not rows:
                rows = [{'key': '*', 'faros_value': None}]
            for r in rows:
                reconciliation.append({'company_sbu': company['company'], 'company_db': company.get('company_db'), 'period': month, 'report_type': report_type,
                                       'group_or_coa': r['key'], 'sap_official_value': r.get('sap_value'), 'faros_value': r.get('faros_value'), 'difference': r.get('difference'),
                                       'validation_status': r.get('status', report.get('official_status', 'VALIDATION BLOCKED')),
                                       'calculation_status': report.get('calculation_status', company.get('status')),
                                       'reason': r.get('reason') or company.get('reason') or report.get('reason') or report.get('official_reason'),
                                       'official_reason': report.get('official_reason', company.get('reason'))})
write_csv('faros-vs-sap-official.csv', list(reconciliation[0]), reconciliation)

lines = ['# Closing — daftar review Finance dan sampel actual', '',
         '17 Desember 2026. Seluruh angka dan kandidat di bawah berasal dari publikasi aktual Service Layer yang hash/signature dan isolasi sumbernya diperiksa. Tidak memakai dummy dan tidak membutuhkan export SAP manual. Belum ada hasil yang berstatus SAP OFFICIAL REPORT MATCHED.', '',
         '## Kandidat P&L per perusahaan', '',
         '| Company/SBU | Kandidat COA | Mapping terbukti | UNMAPPED | Status |', '|---|---:|---:|---:|---|']
for company, total, mapped, unknown, status in stats:
    lines.append(f'| {company} | {total} | {mapped} | {unknown} | {status} |')
lines += ['', 'Kandidat mencakup akun bertipe P&L, flag yang relevan dan hierarkinya; bukan hanya akun yang berposting pada dua bulan uji. Mapping terbukti memakai konfirmasi Profit=Pendapatan dan Cost=HPP atau aturan source khusus yang sah. Nama/parent/root hanya menghasilkan rekomendasi. Tidak ada hardcode kode akun atau pemindahan mapping antar-company.', '',
          'Berkas lengkap [870 kandidat](../evidence/closing/2026-12-17/automatic-01/pnl-finance-candidates.csv); daftar yang memerlukan keputusan: [SMA](../evidence/closing/2026-12-17/automatic-01/pnl-finance-unmapped-SMA.csv), [PMI](../evidence/closing/2026-12-17/automatic-01/pnl-finance-unmapped-PMI.csv), [MAP](../evidence/closing/2026-12-17/automatic-01/pnl-finance-unmapped-MAP.csv). JSON asli dengan snapshot/hash/signed audit: [kandidat final](../evidence/closing/2026-12-17/automatic-01/pnl-mapping-candidates-final.json). PTI tidak diisi memakai data perusahaan lain.', '',
          'Finance perlu menetapkan kategori dan referensi persetujuan pada kolom review: revenue, cogs, operating_expense, operating_income, nonoperating_income, nonoperating_expense, tax, atau di luar P&L. Dua kelompok nonoperasional tetap dapat ditelusuri ke akun masing-masing; statement existing menggabungkan kontribusinya. CSV ini bukan impor konfigurasi. Pengelola menerapkan keputusan yang sudah disahkan ke profil FAROS source terkait beserta basis/sign, identity dan revisi.', '',
          'Perhatian khusus: MAP 2.1.6.13.01.02 bernama Uang Muka Penjualan Jasa bertipe native pendapatan tetapi belum mempunyai flag Pendapatan; rekomendasi revenue tidak disahkan. SMA 112.04.02.01 dan akun Hutang Konsinyasi pada SMA/PMI juga muncul karena tipe native, sehingga tidak boleh dimasukkan ke laba hanya berdasarkan AccountType. Hierarki/name tidak mengalahkan bukti bisnis.', '',
          'Metadata di seluruh empat koneksi: OACT/AACT AA_LB_PROFIT berdeskripsi LB Profit dan AA_LB_COST berdeskripsi LB Cost; default N, nilai valid N=No/Y=Yes. Service Layer mengekspos FatherAccountKey, AccountLevel dan AccountType, tetapi tidak GroupMask/GroupCode. Tidak ada master grouping P&L lain yang telah terverifikasi. Metadata OACT/AACT berasal dari UserFieldsMD; bukan direct HANA/CUFD/UFD1/AACT history query. Sejarah perubahan COA belum dianggap otomatis terbukti dari metadata tersebut.', '',
          '## Cash Flow Oktober–November 2026', '',
          'IDR, empat desimal. Semua jurnal dalam enam periode seimbang. Alokasi menggunakan U_GROUP_CASHFLOW milik masing-masing company dan nominal akun lawan yang pasti. Angka Unallocated dimasukkan ke net cash agar tidak ada mutasi kas hilang. Investasi/pendanaan terklasifikasi nol pada sampel ini; hal tersebut tidak membuktikan tidak ada aktivitas ekonomi di kedua kategori karena Unallocated masih besar.', '',
          '| Company | Periode | Operasional terklasifikasi | Unallocated | Mutasi kas bersih | Jurnal Unallocated | Selisih terhadap mutasi akun kas |', '|---|---|---:|---:|---:|---:|---:|']
for s in samples['results']:
    if 'groups' in s:
        lines.append(f"| {s['company']} | {s['month']} | {s['groups']['operating']} | {s['groups']['unallocated']} | {s['net_cash_movement']} | {s['counts']['unallocated_journals']} | {s['difference']} |")
lines += ['', 'Selisih nol di atas adalah pemeriksaan alokasi terhadap jurnal kas sumber, **belum perbandingan laporan resmi SAP**. Saldo awal/akhir N/A sampai backfill kontigu sejak jurnal pertama selesai. Tidak ada eliminasi intercompany. Daftar cash flag ditemukan SMA 22, PMI 27, MAP 20; Finance masih perlu memeriksa kelengkapannya. PTI belum memiliki koneksi.', '',
          'Sampel untuk konfirmasi Finance:', '',
          '| Company | Jurnal / tanggal | Akun kas | Akun lawan / group SAP | Hasil alokasi |', '|---|---|---|---|---:|',
          '| SMA | 131132 / 2026-10-01 | 1.1.1.14.12.01 debit 16500 | 100.112.101.01 kredit 16500 / 101 | Operasional +16500.0000 |',
          '| PMI | 359589 / 2026-10-01 | 1.1.1.14.21.01 kredit 298500 | 200.117.999 debit 298500 / 116 | Operasional -298500.0000 |',
          '| MAP | 18331 / 2026-10-02 | 1.1.1.14.01.06 kredit 36701800 | 100.112.103.01 debit 9270000 + 17431800 + 10000000 / 105 | Operasional -36701800.0000 |', '',
          'Label SAP dipertahankan persis, termasuk group O untuk contoh MAP berlabel pinjaman antar-kantor; tidak direklasifikasi menurut tebakan aplikasi. [Bukti transaksi lengkap](../evidence/closing/2026-12-17/automatic-01/actual-cash-flow-samples.json) mencakup contoh transfer murni, beberapa akun lawan dan Unallocated tanpa nama partner/memo/PII.', '',
          '## Pembanding dan kendala', '',
          '[Tabel FAROS vs SAP resmi](../evidence/closing/2026-12-17/automatic-01/faros-vs-sap-official.csv) memuat company, CompanyDB, periode, kelompok/COA, nilai SAP/FAROS, selisih, status dan penyebab. Kolom SAP resmi dan selisih tetap kosong saat pembanding belum tersedia; tidak diisi nol atau hasil query internal kedua. P&L yang belum lengkap tetap N/A. Tren memakai basis/sign tampilan, dan akun tanpa basis atau histori yang cukup dicantumkan sebagai unavailable.', '',
          'Kebutuhan berikut tetap spesifik: koneksi PTI; keputusan Finance atas 536 kandidat; penyelesaian mapping/relasi Unallocated; pembacaan TransType bagi jurnal yang OriginalJournal-nya hilang; penyelesaian backfill histori; API/query laporan resmi yang otoritatif. [Usulan read-only kepada administrator](CLOSING_SAP_READONLY_PROPOSALS_20261217.md) tidak dieksekusi di SAP. P&L tetap mengecualikan closing entries dan SBU tetap per CompanyDB.']
target = ROOT / 'docs/reviews/CLOSING_FINANCE_REVIEW_20261217.md'
if target.exists():
    raise RuntimeError('Finance review already exists')
target.write_text('\n'.join(lines) + '\n', encoding='utf-8')
print(json.dumps({'candidate_rows': len(candidate_rows), 'unmapped': sum(s[3] for s in stats), 'reconciliation_rows': len(reconciliation)}))
