# Closing — daftar review Finance dan sampel actual

17 Desember 2026. Seluruh angka dan kandidat di bawah berasal dari publikasi aktual Service Layer yang hash/signature dan isolasi sumbernya diperiksa. Tidak memakai dummy dan tidak membutuhkan export SAP manual. Belum ada hasil yang berstatus SAP OFFICIAL REPORT MATCHED.

## Kandidat P&L per perusahaan

| Company/SBU | Kandidat COA | Mapping terbukti | UNMAPPED | Status |
|---|---:|---:|---:|---|
| MAP | 202 | 80 | 122 | UNMAPPED |
| PMI | 344 | 137 | 207 | UNMAPPED |
| PTI | 0 | 0 | 0 | VALIDATION BLOCKED |
| SMA | 324 | 117 | 207 | UNMAPPED |

Kandidat mencakup akun bertipe P&L, flag yang relevan dan hierarkinya; bukan hanya akun yang berposting pada dua bulan uji. Mapping terbukti memakai konfirmasi Profit=Pendapatan dan Cost=HPP atau aturan source khusus yang sah. Nama/parent/root hanya menghasilkan rekomendasi. Tidak ada hardcode kode akun atau pemindahan mapping antar-company.

Berkas lengkap [870 kandidat](../evidence/closing/2026-12-17/automatic-01/pnl-finance-candidates.csv); daftar yang memerlukan keputusan: [SMA](../evidence/closing/2026-12-17/automatic-01/pnl-finance-unmapped-SMA.csv), [PMI](../evidence/closing/2026-12-17/automatic-01/pnl-finance-unmapped-PMI.csv), [MAP](../evidence/closing/2026-12-17/automatic-01/pnl-finance-unmapped-MAP.csv). JSON asli dengan snapshot/hash/signed audit: [kandidat final](../evidence/closing/2026-12-17/automatic-01/pnl-mapping-candidates-final.json). PTI tidak diisi memakai data perusahaan lain.

Finance perlu menetapkan kategori dan referensi persetujuan pada kolom review: revenue, cogs, operating_expense, operating_income, nonoperating_income, nonoperating_expense, tax, atau di luar P&L. Dua kelompok nonoperasional tetap dapat ditelusuri ke akun masing-masing; statement existing menggabungkan kontribusinya. CSV ini bukan impor konfigurasi. Pengelola menerapkan keputusan yang sudah disahkan ke profil FAROS source terkait beserta basis/sign, identity dan revisi.

Perhatian khusus: MAP 2.1.6.13.01.02 bernama Uang Muka Penjualan Jasa bertipe native pendapatan tetapi belum mempunyai flag Pendapatan; rekomendasi revenue tidak disahkan. SMA 112.04.02.01 dan akun Hutang Konsinyasi pada SMA/PMI juga muncul karena tipe native, sehingga tidak boleh dimasukkan ke laba hanya berdasarkan AccountType. Hierarki/name tidak mengalahkan bukti bisnis.

Metadata di seluruh empat koneksi: OACT/AACT AA_LB_PROFIT berdeskripsi LB Profit dan AA_LB_COST berdeskripsi LB Cost; default N, nilai valid N=No/Y=Yes. Service Layer mengekspos FatherAccountKey, AccountLevel dan AccountType, tetapi tidak GroupMask/GroupCode. Tidak ada master grouping P&L lain yang telah terverifikasi. Metadata OACT/AACT berasal dari UserFieldsMD; bukan direct HANA/CUFD/UFD1/AACT history query. Sejarah perubahan COA belum dianggap otomatis terbukti dari metadata tersebut.

Schema master kandidat juga diperiksa pada seluruh koneksi: enam master relevan-nama pada SMA/PMI dan delapan pada MAP. `U_HR_MAP_COA` mengekspos account, department/project serta OcrCode1–5; `U_SOL_SUB_GROUP` mengekspos kode/nama (PMI menambah zona/keterangan); MAP juga mempunyai `U_TRFTRX_MAPPING_COA` dengan AccountNT/AccountT. Nama dan field tersebut belum membuktikan kategori/template P&L. Tidak ada pembacaan baris HR/partner atau promosi kategori dari nama master. [Inventory schema](../evidence/closing/2026-12-17/automatic-01/grouping-master-schema.json) tersedia agar Finance dapat menunjuk master yang memang dipakai bila ada.

## Cash Flow Oktober–November 2026

IDR, empat desimal. Semua jurnal dalam enam periode seimbang. Alokasi menggunakan U_GROUP_CASHFLOW milik masing-masing company dan nominal akun lawan yang pasti. Angka Unallocated dimasukkan ke net cash agar tidak ada mutasi kas hilang. Investasi/pendanaan terklasifikasi nol pada sampel ini; hal tersebut tidak membuktikan tidak ada aktivitas ekonomi di kedua kategori karena Unallocated masih besar.

| Company | Periode | Operasional terklasifikasi | Unallocated | Mutasi kas bersih | Jurnal Unallocated | Selisih terhadap mutasi akun kas |
|---|---|---:|---:|---:|---:|---:|
| MAP | 2026-10 | -480835212.0000 | -584936779.3000 | -1065771991.3000 | 148 | 0.0000 |
| MAP | 2026-11 | -816057375.0000 | -247599031.9100 | -1063656406.9100 | 119 | 0.0000 |
| PMI | 2026-10 | -33662090.0000 | 130873468.7200 | 97211378.7200 | 594 | 0.0000 |
| PMI | 2026-11 | -88029816.0000 | -153743249.1900 | -241773065.1900 | 522 | 0.0000 |
| SMA | 2026-10 | -94650764.0000 | 111651951.6600 | 17001187.6600 | 599 | 0.0000 |
| SMA | 2026-11 | 162647160.0000 | -205177533.1400 | -42530373.1400 | 526 | 0.0000 |

Selisih nol di atas adalah pemeriksaan alokasi terhadap jurnal kas sumber, **belum perbandingan laporan resmi SAP**. Saldo awal/akhir N/A sampai backfill kontigu sejak jurnal pertama selesai. Tidak ada eliminasi intercompany. Daftar cash flag ditemukan SMA 22, PMI 27, MAP 20; Finance masih perlu memeriksa kelengkapannya. PTI belum memiliki koneksi.

Aturan penyesuaian kas/FX tersendiri belum terverifikasi. Kelompok adjustment yang belum menerima klasifikasi tidak membuktikan penyesuaian ekonomi nol; jangan mengambil perubahan kurs sebagai penerimaan/pengeluaran baru tanpa bukti Finance/report SAP. Mapping O/I/P tetap mengikuti master yang dikonfirmasi, dan penerimaan keseluruhan tetap diblokir sampai basis/penyesuaian resmi dapat direkonsiliasi.

Sampel untuk konfirmasi Finance:

| Company | Jurnal / tanggal | Akun kas | Akun lawan / group SAP | Hasil alokasi |
|---|---|---|---|---:|
| SMA | 131132 / 2026-10-01 | 1.1.1.14.12.01 debit 16500 | 100.112.101.01 kredit 16500 / 101 | Operasional +16500.0000 |
| PMI | 359589 / 2026-10-01 | 1.1.1.14.21.01 kredit 298500 | 200.117.999 debit 298500 / 116 | Operasional -298500.0000 |
| MAP | 18331 / 2026-10-02 | 1.1.1.14.01.06 kredit 36701800 | 100.112.103.01 debit 9270000 + 17431800 + 10000000 / 105 | Operasional -36701800.0000 |

Label SAP dipertahankan persis, termasuk group O untuk contoh MAP berlabel pinjaman antar-kantor; tidak direklasifikasi menurut tebakan aplikasi. [Bukti transaksi lengkap](../evidence/closing/2026-12-17/automatic-01/actual-cash-flow-samples.json) mencakup contoh transfer murni, beberapa akun lawan dan Unallocated tanpa nama partner/memo/PII.

## Pembanding dan kendala

[Tabel FAROS vs SAP resmi](../evidence/closing/2026-12-17/automatic-01/faros-vs-sap-official.csv) memuat company, CompanyDB, periode, kelompok/COA, nilai SAP/FAROS, selisih, status dan penyebab. Kolom SAP resmi dan selisih tetap kosong saat pembanding belum tersedia; tidak diisi nol atau hasil query internal kedua. P&L yang belum lengkap tetap N/A. Tren memakai basis/sign tampilan, dan akun tanpa basis atau histori yang cukup dicantumkan sebagai unavailable.

Kebutuhan berikut tetap spesifik: koneksi PTI; keputusan Finance atas 536 kandidat; penyelesaian mapping/relasi Unallocated; pembacaan TransType bagi jurnal yang OriginalJournal-nya hilang; penyelesaian backfill histori; API/query laporan resmi yang otoritatif. [Usulan read-only kepada administrator](CLOSING_SAP_READONLY_PROPOSALS_20261217.md) tidak dieksekusi di SAP. P&L tetap mengecualikan closing entries dan SBU tetap per CompanyDB.
