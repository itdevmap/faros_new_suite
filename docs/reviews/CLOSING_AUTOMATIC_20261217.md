# Closing automatic SAP Service Layer — engineering handover

17-18 Desember 2026. Status: **implementasi Closing teruji; review engineering terbuka dan penerimaan finansial terblokir**. Seluruh perubahan tetap pada fase aktif; tidak ada approval Finance, pembukaan fase atau perubahan business UAT.

## Hasil implementasi

Collector Closing berjalan melalui Service Layer existing, seluruh SAP business/configuration tetap read-only. Discovery mencatat metadata dan fakta sumber; full/backfill/incremental/resync menerbitkan publikasi bulanan atomik melalui SapSync existing. Hanya completed publication yang menggerakkan checkpoint. Halaman membaca data lokal, bukan melakukan full read SAP saat dibuka. Retry/backoff dan satu relogin sesi dibatasi; gagal/partial/duplicate/unbalanced/cross-source ditolak.

Tiga source Production SMA/PMI/MAP diaktifkan untuk full backfill pada instans lokal ini. Scheduler Windows `FAROS-Local-Closing-Automatic-3307` mengantrekan pekerjaan setiap lima menit melalui worker SAP existing. Source SMA Testing hanya diaudit/disimpan faktanya; tidak ikut konsolidasi atau full backfill Production. Task bersifat Interactive Limited tanpa password tersimpan: host dan sesi pengguna harus aktif; bukan klaim deployment server 24/7. Backfill historis masih berjalan, bukan selesai ketika Oktober/November sudah tersedia.

Cash Flow mengikuti konfirmasi Finance U_GROUP_CASHFLOW/U_AA_GROUP_CF, O/I/P dan label master, CashAccount=tYES, alokasi nominal akun lawan yang pasti, transfer kas murni dikeluarkan, dan Unallocated untuk mapping/relasi tidak pasti. Tidak ada pembagian proporsional. Report/detail memakai kontribusi identik dan harus sama dengan raw cash net. Nilai Unallocated termasuk net cash tetapi memblokir penerimaan klasifikasi. Saldo awal/akhir tetap N/A sampai histori kontigu lengkap. Tidak ada eliminasi intercompany.

P&L mempertahankan Profit=Pendapatan, Cost=HPP dan exclude closing entries. Hierarki, parent, type, group/UDF tersedia ditinjau khusus tiap source. Rekomendasi nama/hierarki hanya daftar kandidat Finance dan tidak menjadi mapping perhitungan. Terdapat 870 kandidat, 334 mapping terbukti dan 536 UNMAPPED. [Daftar review dan contoh transaksi aktual](CLOSING_FINANCE_REVIEW_20261217.md) serta CSV per perusahaan siap ditinjau Finance.

Tren COA memvalidasi basis/sign yang sama dengan tampilan; raw debit-minus-credit audit bukan otomatis nilai report. Pendapatan native credit-positive, beban debit-positive, basis closing hanya dengan histori lengkap. Akun yang belum terbukti tetap unavailable. Comparator resmi memeriksa context yang diharapkan secara lokal, termasuk source/version/period/currency/template/basis/publikasi; bukti periode lain tidak dapat diterima hanya karena valid terhadap context-nya sendiri.

Cache Closing mengabaikan progres antrean yang belum menerbitkan data, sehingga backfill tidak terus membuat hasil SUPERSEDED. Snapshot selesai, fakta, source, mapping/code dan permission tetap membatalkan cache. Pembacaan actual MAP Oktober mencapai READY 3.858 detik dan controller/Blade HTTP200 READY 4.447 detik; drill-down 148 Unallocated sama dengan total laporan. Ini benchmark CLI lokal berwenang, bukan SLA browser atau UAT. Bukti `automatic-01/actual-display-probe.json`.

## Audit seluruh perusahaan aktif

| Company/SBU | Source Production / CompanyDB | COA | Kas tYES | Mata uang SAP LC/SC | Kandidat P&L / UNMAPPED | Kendala utama |
|---|---|---:|---:|---|---:|---|
| SMA | source2 v4 / SMA | 1004 | 22 | IDR/IDR | 324 / 207 | Mapping P&L, origin NULL, Unallocated, opening history, official report |
| PMI | source3 v4 / PMI | 1101 | 27 | IDR/IDR | 344 / 207 | Mapping P&L, origin NULL, Unallocated, opening history, official report |
| MAP | source4 v4 / MAP | 830 | 20 | IDR/IDR | 202 / 122 | Mapping P&L, origin NULL, Unallocated, opening history, official report |
| PTI | belum ada source / CompanyDB belum diketahui | N/A | N/A | N/A | N/A | SOURCE_MISSING; tidak memakai source pengganti |

PMA/PMB berarti MAP/PTI sesuai konfirmasi pengguna. SBU per CompanyDB, tanpa filter dimensi. Empat koneksi yang diaudit mencakup SMA Testing/source1 terpisah; bukan empat company Production yang semuanya memiliki koneksi. SAP version 1000190. CUFD/UFD1 diwakili metadata UserFieldsMD/valid values yang tersedia; OACT lewat ChartOfAccounts dan OJDT/JDT1 lewat JournalEntries/JournalEntryLines. AACT metadata tersedia tetapi rows sejarah COA belum terbukti terekspos. Klasifikasi memakai master terkini yang disinkronkan, tanpa klaim effective-dated historical AACT mapping.

U_AA_LB_PROFIT dan U_AA_LB_COST terdapat pada OACT/AACT; deskripsi LB Profit/LB Cost, default N, nilai valid N=No/Y=Yes. Distribusi COA Production: SMA Profit Y56/N948, Cost Y61/N943; PMI Y34/N1067, Y103/N998; MAP Y9/N821, Y71/N759. Tidak ada NULL pada kedua flag di publikasi yang diperiksa. Makna bisnis tetap berasal dari konfirmasi Finance, bukan nama metadata. GroupMask/GroupCode tidak diekspos; tidak dipaksakan menjadi konvensi numerik lintas-company.

FinancialReportTemplates tidak diiklankan dan GET400 pada semua koneksi; SQLQueries katalog kosong; JournalEntryDocumentTypes kosong. ReportTypes/Layout diiklankan tetapi belum membuktikan template pilihan/formula/mapping maupun report resmi yang otoritatif. Tidak ada query/layout SAP dibuat atau diubah. [Usulan pembacaan administrator](CLOSING_SAP_READONLY_PROPOSALS_20261217.md) berisi kebutuhan/draft SELECT yang tidak dieksekusi. Tidak ada persyaratan export manual.

Schema master bernama COA/group turut ditinjau dari metadata terenkripsi yang diautentikasi (grouping-master-schema.json): U_HR_MAP_COA, U_SOL_SUB_GROUP dan kandidat lain tidak memberikan bukti kategori P&L yang sah. Data baris HR/partner tidak ditarik. Source MAP memiliki kandidat tambahan AccountNT/AccountT; maknanya tidak ditebak sebagai klasifikasi laporan. Hanya master CF yang telah dikonfirmasi digunakan untuk klasifikasi otomatis.

Enam periode actual Oktober/November 2026 memiliki total 11.567 jurnal seimbang. Perhitungan alokasi kas + Unallocated sama dengan mutasi akun kas pada presisi empat desimal, selisih nol. Ini source arithmetic, bukan official report match. [Tabel pembanding resmi](../evidence/closing/2026-12-17/automatic-01/faros-vs-sap-official.csv) membiarkan nilai SAP/selisih kosong saat belum tersedia. Tidak ada klaim MATCHED atau laba final.

## Pengujian dan bukti

| Pemeriksaan kode final | Hasil | Bukti automatic-01 |
|---|---|---|
| Unit Closing | 56 tes, 433 assertion, lulus | closing-unit-final-v2.xml |
| Feature Closing | 38 tes, 402 assertion, lulus | closing-feature-final-v2.xml |
| Chrome, tab/filter/detail/loading/responsive | 97/97 pemeriksaan, 18 screenshot | browser-final/browser.json |
| AR/AP scoped evidence | 5 tes, 42 assertion, lulus | related-sap-final.xml |
| Weekly single tab dan scope/permission | 10 tes, 150 assertion, lulus | related-sap-final.xml |
| Dashboard generation/payload/SQL guards | 6 tes, 28 assertion, lulus | dashboard-purpose-final.xml |
| Bank read scope | 5 dari 6 lulus; 1 assertion pesan legacy gagal | related-sap-final.xml |

Screenshot [P&L desktop](../evidence/closing/2026-12-17/automatic-01/browser-final/profit-loss-1800-closed.png) dan [detail Unallocated mobile](../evidence/closing/2026-12-17/automatic-01/browser-final/cash-flow-unallocated-390-open.png) telah ditinjau. UI asli dipertahankan; baris Unallocated memakai renderer data existing.

Regresi luas selesai: **1.581 tes, 13.532 assertion, 8 gagal, 3 skipped**. Bukan klaim full pass. Pada kode final dua kegagalan reader integrity telah diperbaiki melalui normalisasi exception fail-closed; enam kegagalan lain tetap ada dan juga direproduksi dengan preimage shared classes sebelum perubahan Closing. Tidak mengganti file live untuk baseline: hanya bootstrap proses PHPUnit terpisah. Tiga skip memerlukan ClamAV native/EICAR/timeout; tidak mematikan antivirus. [Rincian kasus, alasan dan tindakan](CLOSING_REGRESSION_20261217.md). Test performa Dashboard disesuaikan untuk stream generation native baru; fallback raw-scan dan seluruh negatif mutation tetap diuji. Tidak mengubah aturan bisnis Bank atau UI Working Capital untuk menghijaukan suite.

Semua Feature suite DB berjalan berurutan pada guarded Testing DB; tidak reset/seed database. Total final Closing adalah **94 tes/835 assertion lulus**. Pengujian teknis/fixture tidak sama dengan business UAT atau validasi official SAP. Hasil percobaan sebelumnya disimpan; kode final ditunjukkan oleh file v2/current, bukan percobaan gagal.

Pint akhir lulus pada 39 file Closing yang ditargetkan (pint-delivery-final-v2.txt); syntax 72 file PHP milik scope lulus. Format akhir controller dan satu unit test hanya merapikan import, whitespace dan line ending, tanpa perubahan perilaku. Shared service legacy tidak diformat massal di luar hunk dependency; syntax/regresi dampaknya diperiksa. Daftar residual di atas tetap terbuka. Kegagalan memory_limit128M awal, retry jaringan VPN, POST kosong [] yang ditolak sebelum diperbaiki menjadi {}, dan validator MAP sebelum pembatasan histori relevan disimpan sebagai bukti percobaan, bukan dihapus atau diklaim pass. Tidak ada pelonggaran presisi atau missing-to-zero.

Seluruh screenshot diberi provenance fixture teknis Testing, bukan SAP live/business UAT. Audit actual menggunakan publikasi SAP dan proof asli. Kandidat capture awal memuat UDF kontrol/author yang tidak diperlukan: key tersebut dihapus dari salinan review sebelum delivery, original dipertahankan terenkripsi private dengan hash/signed event; nilainya tidak dicetak ke prompt. Bukti privacy ada pada candidate-privacy.json. Token CSRF/revisi sesi sintetis pada capture kegagalan pengujian diminimalkan sebelum delivery; original dipertahankan terenkripsi private, outcomes tidak berubah (test-capture-privacy.json).

## Ownership, schema dan rollback

Scope sebelum coding: [scope](CLOSING_AUTOMATIC_SCOPE_20261217.md). Daftar file-owned, preimages dan patch akan dicatat dalam manifest `automatic-01`. Shared edits meliputi SapPolicy/SapClient/SapSync, scheduler registration, Closing controller currency discovery serta purpose isolation SapSnapshot/SnapshotEvidence/SmartBankMatching dan cache dependency Dashboard/AR/AP/Weekly. Koreksi dependency ini mencegah publikasi closing_period menggantikan snapshot operasional dan mencegah backfill membatalkan cache native. Aturan bisnis, UI, perhitungan dan pekerjaan Working Capital/loans/global source/role grants pihak lain dipertahankan. Preimage WeeklyBudgetDisplay direkam dan patch hanya mengubah hunk purpose/cache. File Blade/CSS/JS Closing dan seluruh 308 file evidence terdahulu tetap byte-identical terhadap baseline (312 pemeriksaan total). Tidak ada redesign UI atau form mapping baru.

Dua migrasi additive diterapkan lokal dan Testing: `2026_12_17_000001_create_closing_automatic_sources.php` menambah closing_automatic_facts dan closing_automatic_sources; `2026_12_17_000002_isolate_closing_publications.php` menambah closing_operational_generations serta lima trigger paralel. Total **tiga tabel dan lima trigger lokal baru**. Stream generation hanya metadata append-only native SAP, bukan ledger. Trigger integrity/generation lama dipertahankan; parent source dipakai walau namespace child malformed. Runtime DB user tetap tanpa DDL; migrator loopback existing digunakan. Testing up/down(empty)/up kedua migrasi lulus. Populated facts/state/generations/audit tidak boleh didrop otomatis. [ERD/data dictionary](../architecture/CLOSING_AUTOMATIC_SYNC.md) dan [panduan operasi](../guides/CLOSING.md) menjelaskan relasi, permission, command, scheduler dan batasan.

Audit mencakup discovery, immutable facts/hash, konfigurasi otomatis, window queued/blocked, publikasi signed sync existing, candidate read, display prepared/viewed dan validation read. Final engineering seal mengikat manifest dan hasil actual bertanda tangan; tidak merupakan approval Finance. Bukti publikasi native aktual tiga source tetap menunjuk snapshot tahunan asli (actual-purpose-isolation.json; metadata check, bukan full-payload revalidation). Lima permission Closing tetap tersedia pada Administrasi dan routes/services/queries, tanpa grant baru pada akun lokal. Phase/UAT canonical tidak diubah.

**Rollback wajib mempertahankan compatibility shim purpose filtering selama publikasi closing_period masih tersimpan.** Patch reverse-check adalah uji sintaks rollback, bukan izin membalik seluruh perubahan secara buta. Batalkan hanya hunk/file milik task dengan mempertahankan shim tersebut. Nonaktifkan task Closing yang tepat; biarkan job pending selesai melalui kontrol existing, tanpa worker kill/queue purge/global cache flush. Arsipkan fakta/state/private evidence/audit dan pertahankan semua snapshot. Hapus kode job hanya setelah antreannya aman. Rollback tabel populated memerlukan review referensi dan preservasi bukti; helper down otomatis terbatas Testing dengan tabel terkait kosong; stream generation populated juga menolak down. Jangan reset database atau menimpa dirty Working Capital.

Host lokal terukur sekitar 8GB RAM dan 4,47GB disk kosong selama pengujian. Guard Closing menahan collection berikutnya di bawah cadangan 2GiB atau bila kapasitas tidak dapat dibuktikan, mempertahankan plan/retry dengan alasan spesifik. Tidak menghapus data dan tidak menghentikan job berjalan. Kapasitas database pada volume terpisah memerlukan monitor administrator tersendiri. Worker SAP/display/dashboard telah dimuat ulang secara kooperatif setelah job aktif selesai melalui supervisor existing; nol forced kill, nol jobs deleted, tanpa global cache flush. Ketiganya fresh/running tanpa restart failure pada 18 Des 00:04 WIB. Reconciliation worker yang sebelumnya inactive tetap tidak dinyalakan. Command pause/resume tersedia dengan ACL/audit; plan/checkpoint dipertahankan dan publikasi selesai tetap bisa dibaca ketika paused.

Pemeriksaan terakhir `runtime-final.json` menunjukkan backfill masih tersisa SMA63, PMI90 dan MAP79 jendela. SMA/PMI terakhir SAP_CONNECTION_TIMEOUT; MAP punya failed window Juli2025 dengan alasan sama dan akan diproses retry/checkpoint berikutnya. Ini perubahan kondisi jaringan dari discovery yang berhasil sebelumnya; penyebab jaringan belum dibuktikan. Scheduler LastTaskResult0 dan worker sehat tidak membuktikan SAP sedang reachable. Perlu pulihkan kestabilan koneksi host FAROS ke Service Layer agar backfill berlanjut; tidak mengubah konfigurasi SAP atau mengulang pertanyaan VPN yang sudah dijawab. Publikasi selesai tidak dihapus/diganti saat timeout. Status ini snapshot waktu, bukan janji backfill selesai. Bukti schedule-final.json/runtime-final.json.

## Keputusan atau data yang masih diperlukan

Finance perlu mengonfirmasi kategori 536 kandidat dan relasi/mapping jurnal Unallocated, termasuk kelengkapan cash flag. Administrator perlu menyediakan source PTI, pembacaan origin jurnal yang hilang, dan akses report resmi otomatis yang otoritatif; detail parameter dan proposal ada pada dokumen administrator. Backfill perlu selesai dan kapasitas data historis yang melebihi batas harus ditinjau tanpa menganggap jendela parsial sebagai penuh. Tanpa update watermark, koreksi histori lama terdeteksi melalui rotasi/resync, bukan CDC realtime.

Basis penyesuaian kas/FX tersendiri belum terverifikasi. Nol pada kelompok yang belum menerima klasifikasi hanya nol terklasifikasi, bukan bukti tidak ada adjustment ekonomi. Identifikasi dan aturan report resmi tetap dibutuhkan sebelum acceptance; perhitungan alokasi terhadap mutasi kas saja tidak membuktikan seluruh mutasi adalah penerimaan/pengeluaran cash flow yang final.

Modul belum siap dinyatakan terrekonsiliasi dengan SAP. Review engineering dan mapping Finance dapat dilakukan atas hasil konkret yang tersedia; tidak membuka fase atau memberi persetujuan finansial berikutnya.
