# Closing — pemulihan saldo awal/akhir MAP dan seluruh perusahaan

18 Desember 2026. Pekerjaan terfokus atas permintaan pengguna, tanpa perpindahan fase, persetujuan workflow finansial, grant permission atau perubahan SAP. **Histori MAP/PMI/SMA lengkap dan perhitungan saldo telah diperiksa. Bagian audit awal adalah riwayat; hasil akhir di bawah menggantikannya. Rekonsiliasi resmi SAP/Finance masih terbuka.** Scope/ownership/acceptance/rollback dicatat sebelum perubahan dalam [scope.json](../evidence/closing/2026-12-18/balances-01/scope.json), dengan preimage file existing.

## Penyebab yang dibuktikan

Saldo awal/akhir membutuhkan publikasi jurnal yang tersambung sejak jurnal pertama perusahaan. Snapshot Oktober/November cukup untuk mutasi, tetapi tidak cukup untuk menghitung saldo historis. Pengambilan MAP terhenti di Juli2025 dan PMI di November2024 karena nominal SAP sah dengan6desimal ditolak helper global4desimal. Error lama tersanitasi menjadi SAP_RUN_FAILED. Selain itu, kelanjutan periode sebelumnya menunggu tick scheduler5menit.

Sesudah perbaikan, publikasi ulang MAP Juli2025 memuat132 jurnal seimbang dan4 field nominal di atas4desimal. PMI November2024 memuat3.020 jurnal seimbang dan6 field nominal di atas4desimal. Seluruh pemeriksaan memakai publikasi asli terenkripsi dengan proof namespace/content/signature existing. Bukti [MAP](../evidence/closing/2026-12-18/balances-01/map-july-recovered.json), [PMI](../evidence/closing/2026-12-18/balances-01/pmi-november-recovered.json). Ini pembuktian sumber/perhitungan, bukan kecocokan laporan resmi SAP.

## Perbaikan dan pengamanan

- Closing memiliki aritmetika string/BCMath tepat hingga6desimal. Nilai4desimal tetap terserialisasi seperti sebelumnya; digit5/6 tidak dibulatkan. Global Decimal dan modul lain tidak diubah. Report, detail, allocation, audit dan comparator memakai presisi yang sama; selisih0,000001 tetap terdeteksi.
- Publikasi closing_period selesai membangunkan owner backfill sesudah commit, dengan pemeriksaan source/company/environment/CompanyDB/version dan enable/mode. Collector tetap mengesahkan kembali actor, sumber, kapasitas serta publikasi asli. Satu pending run per source; kegagalan/pause/sumber berbeda tidak memicu chain. Checkpoint akhir kembali ke incremental terjadwal.
- Closing baru mengumpulkan COA dan full JournalEntries yang benar-benar digunakan oleh laporan/allocator UDT. Dokumen pembayaran yang tidak digunakan dihapus dari orchestration Closing saja. Native sync dan publikasi lama dipertahankan.
- Ukuran halaman Closing sementara sampai100 dengan adaptive fallback dan batas existing; konfigurasi native dipulihkan di finally. Publikasi lokal Closing memakai batch maksimal50baris/4MiB melalui encrypted EvidencePayloadStore existing; satu baris tetap tunduk batas existing. Seluruh namespace/hash/trigger tetap aktif. Kegagalan batch berikutnya membatalkan seluruh publikasi dan versi payload parsial.
- Presisi yang tidak sah memperoleh alasan aman CLOSING_JOURNAL_AMOUNT_INVALID, tanpa nominal/PII dalam error. Tidak ada rounding nominal; hanya toleransi Finance eksplisit yang dijelaskan pada pembaruan di bawah.
- Listener publikasi SAP kini menolak pemicu otomatis Bank untuk sumber ber-purpose Closing. Tes sebelum perbaikan membuktikan satu pekerjaan Bank tambahan; tes sesudahnya membuktikan Closing tidak memicunya dan publikasi native tetap memicunya. Policy approval Bank tidak diubah. Antrean existing dipertahankan, tidak dieksekusi atau dihapus oleh pekerjaan ini. Pengamatan pukul15:03 dan15:11 WIB menunjukkan jumlah tetap166, sementara backfill Closing berlanjut.

Tidak ada CSS/layout/tab baru atau perubahan desain Green Premium; Blade hanya mengganti helper nominal. Menu terdampak: Closing Cash Flow/P&L/Tren dan drill-down, serta jalur SAP publication khusus closing_period. Pemeriksaan terkait mencakup source global, izin Closing/Administration, native publication isolation, SAP permission/write negatives, buffer dan penyimpanan payload. Tidak dilakukan sweep aplikasi yang tidak terkait.

## Pengujian teknis

| Scope | Hasil | Bukti balances-01 |
|---|---:|---|
| Closing Feature seluruh tab/detail/source/permission/proof +6desimal, continuation, batch rollback, native Bank event isolation |61 PASS /607 assertions|closing-integrity-final-feature.xml|
| Closing Unit + global Decimal compatibility |77 PASS /506 assertions|closing-integrity-final-unit.xml|
| Native SAP sync/adaptive pagination dan Global Source |35 PASS /436 assertions|related-finance-feature.xml|
| Payload namespace/dedup/immutability/memory negatives |4 PASS /34 assertions|payload-feature.xml|
| Encrypted spool capacity/integrity |9 PASS /23 assertions|buffer-unit.xml|
| Native Bank publication/idempotency/permission/source/policy/ambiguity/hold |15 PASS /111 assertions|native-bank-isolation.xml|

Total201 tes unik/1717 assertions lulus. [Daftar tes](../evidence/closing/2026-12-18/balances-01/test-summary.json) memakai hasil terakhir tanpa menghitung percobaan antara dua kali. Tes teknis memakai fixture Testing; bukan business UAT atau laporan resmi SAP. Syntax file milik task diperiksa pada syntax-final.json; angka final mengikuti artefak tersebut. Satu pemanggilan test dari root repo gagal menemukan vendor/phpunit; dijalankan ulang dari faros-app dan lulus. Tidak ada uji yang dilewati agar lulus.

## Audit aktual sebelum histori selesai

Data Production Oktober/November2026, mata uang lokalIDR terverifikasi. Semua total detail kelompok Cash Flow diperiksa terhadap nominal laporan dari publikasi SAP asli. [Bukti aktual bertanda tangan](../evidence/closing/2026-12-18/balances-01/actual-before-completion.json) mencakup seluruh perusahaan aktif.

| Perusahaan | Kas/bank CashAccount=tYES | Jurnal pertama | Net cash Oktober | Net cash November | Saldo awal/akhir saat audit awal |
|---|---:|---|---:|---:|---|
| MAP |20|2019-01-12|-1.065.771.991,30|-1.063.656.406,91|N/A: histori belum tersambung|
| PMI |27|2018-01-06|97.211.378,72|-241.773.065,19|N/A: histori belum tersambung|
| SMA |22|2020-04-29|17.001.187,66|-42.530.373,14|N/A: histori belum tersambung|
| PTI |belum tersedia|belum tersedia|N/A|N/A|SOURCE_MISSING: tidak ada koneksi Production aktif|

Jumlah kas/bank di atas adalah basis native yang dikonfirmasi Finance; tidak diklaim sebagai pengesahan independen kelengkapan seluruh rekening perusahaan. Bank opening sidecar yang sudah ada hanya meliputi4akun SMA dan5akun PMI, serta tidak tersedia untuk MAP; bukti parsial itu tidak dipakai sebagai saldo seluruh kas Closing.

`monitored-backfill-02.jsonl` mencatat perkembangan aktual sampai selesai/blocked; `monitored-backfill-02.json` mengikat checksum observasi dan audit akhir. Monitor01 dihentikan secara kooperatif untuk memperjelas scope tiga sumber awal dan pemeriksaan namespace; worker SAP/rencana sumber tetap berjalan. Observasi01 beserta audit penutupnya dipertahankan. Monitor02 meneruskan pemantauan. Ini proses backfill awal banyak tahun, bukan waktu refresh browser. Estimasi awal1–2jam berdasarkan laju saat pemulihan, tergantung SAP/load/data/failure; bukan SLA. Tidak ada dummy/zero opening, substitusi CompanyDB atau klaim eliminasi intercompany.

## Relasi, migrasi, panduan dan rollback

Tidak ada tabel, kolom, amount column atau migrasi baru untuk permintaan ini. Relasi tetap:

```mermaid
flowchart LR
 A[Sumber dan actor berizin] --> B[Run Closing per periode]
 B --> C[Original transaction dan encrypted payload versions]
 C --> D[Publikasi serta audit ditandatangani]
 D --> E[Checkpoint berikut setelah commit]
 D --> F[Komposit bulan tidak tumpang tindih]
 F --> G[Histori lengkap sejak jurnal pertama]
 G --> H[Saldo awal + net + penyesuaian = saldo akhir]
```

Panduan: pilih sumber/perusahaan Production yang benar melalui Terapkan Global, buka Closing → Cash Flow dan pilih periode. Ketika histori lengkap, kedua saldo harus muncul dan detailnya sama dengan kartu/tabel. Unallocated tetap memerlukan Finance review walaupun persamaan saldo cocok. N/A konsolidasi semua perusahaan tetap benar bila PTI belum tersedia. Pengguna telah mengonfirmasi bahwa PTI akan diproses belakangan. Pemulihan sekarang dilanjutkan untuk MAP, PMI dan SMA; PTI tetap ditandai belum tersedia. Kredensial sumber diisi melalui menu koneksi, bukan chat. Panduan operasional lengkap ditambahkan ke [CLOSING.md](../guides/CLOSING.md).

Rollback hanya owned hunks/new files sesuai preimages/patch; pertahankan perubahan Working Capital/KMK dan seluruh publikasi/audit/checkpoint. Jangan reset DB, configure ulang full plan, purge queue, flush cache global atau kill busy worker. Hook continuation dapat dilepas untuk kembali ke scheduler existing. Publikasi6desimal yang sudah sah harus tetap dapat dibaca: jangan mengembalikan reader ke4desimal tanpa menghentikan penggunaan Closing yang memerlukan publikasi tersebut. Cooperative reload menunggu current SAP job; hanya task-owned stop flag yang boleh dilanjutkan. Tidak ada SAP business/config write, direct HANA DML, SQLQuery/view baru atau financial posting.

Sign-off finansial tetap memerlukan laporan SAP independen dengan basis/filter yang sama; ketersediaan API/template resmi belum berubah. Mapping P&L yang belum terbukti tetap UNMAPPED; Unallocated dan PTI tetap merupakan kendala terpisah. Tidak ada SAP OFFICIAL REPORT MATCHED atau business UAT pass yang disimpulkan dari201tes teknis.


## Pembaruan Finance dan kinerja setelah audit awal

Ketiga backfill awal MAP/PMI/SMA selesai pada monitor04, kembali ke incremental terjadwal. Monitor01/02 dihentikan kooperatif hanya pada observer, monitor03 mengidentifikasi blocker nyata PMI; seluruh observasi dan audit dipertahankan. PTI tetap ditunda sesuai arahan pengguna. Tabel sebelumnya adalah kondisi awal, bukan status akhir.

PMI kemudian memperlihatkan jurnal4462/15Februari2018: debit8928921615.360000 dan kredit8928921615.360001 pada dua pembacaan Service Layer. Ini bukti nilai yang diterima, bukan pembuktian bug HANA/serialisasi. Finance menyetujui **maksimum selisih absolut Rp0,01 per jurnal khusus PMI**. ClosingJournalBalancePolicy mengikat aturan FAROS ke company/source/version/environment/CompanyDB/currency dan audit autentik. Nilai asli enam desimal tidak dibulatkan/disesuaikan. Perusahaan lain tetap exact. Aturan berlaku konsisten pada collection, commit recheck, composite historical read dan counterpart allocation; malformed/foreign/stale/tampered/revoked policy dan selisih di atas batas tetap ditolak.

Bukti pmi-finance-journal-rule.json dan pmi-february-recovered.json mencatat 1.205 jurnal, satu nonexact di dalam batas, nol di atas batas. Aturan private hanya menambahkan satu key .env, bukan mengganti isi file. Testing mengabaikan aturan deployment lokal dan menguji aturan synthetic eksplisit. Tidak ada konfigurasi SAP atau approval workflow finansial yang diubah.

SMA mula-mula memerlukan302detik untuk tampilan dan1.772detik untuk dua laporan/empat detail historis. Pengamatan PMI606detik,604detik dan610detik masih PREPARING; bukti kegagalan ini dipertahankan, bukan dianggap pass. ClosingLedgerHistory kini menyimpan ringkasan bulanan terenkripsi hanya setelah seluruh publikasi asli diautentikasi. Setiap source load tetap mengautentikasi seluruh publikasi sebelum cache dipakai. Cache terikat namespace/policy/code/runtime, tanpa PII; duplicate/date/seluruh COA termasuk zero-net diperiksa. Partial-month ambigu kembali ke stream asli. Detail saldo tetap membaca transaksi kas asli dan memeriksa total terhadap laporan.

Ditemukan publikasi Desember ikut membatalkan persiapan November. Master COA kini harus mencakup cutoff laporan, dan versi mengecualikan publikasi otomatis yang dimulai setelah cutoff. Fence generation-minus-parent-source-row-count dan relevant row count/max-ID tetap mendeteksi update/delete/unsigned append pada bukti lama. Metadata dibaca dalam satu repeatable-read transaction. Publikasi periode relevan, perubahan sumber/fakta/mapping/policy/izin tetap membatalkan cache. Tidak ada perubahan shared reader, worker/pool/memory limits, timeout atau schema. Dictionary cache dan kontrak pemeriksaan di CLOSING_AUTOMATIC_SYNC.md.

MAP negatif berasal dari basis CashAccount=tYES yang dikonfirmasi: COA2.1.1.15.01.01/HutangBankPanin PokokKMK memiliki saldo akhir November -9507328046.570001. Daftar20akun dan jumlah tepat terdapat pada map-cash-account-balances.json. Akun ini tidak dikeluarkan berdasarkan nama; Finance perlu meninjau daftar kas dan perlakuan pinjaman/overdraft untuk rekonsiliasi resmi.

Riwayat percobaan helper juga dipertahankan: assertion associative JSON key order MySQL diperbaiki tanpa melemahkan nilai yang diuji; metadata audit helper yang tidak diizinkan ditolak sebelum aturan/env ditulis, lalu helper memakai allowlist existing. Tidak ada allowlist global atau negative test yang dilonggarkan.


### Riwayat verifikasi HTTP lokal awal

Controller berizin dan managed display sudah membuktikan PMI READY dengan saldo terisi; pembacaan hasil tersimpan terakhir5,726detik, bukan cold-worker SLA. Dua percobaan browser navigasi/login8871 timeout; GET static asset8871 juga timeout5detik dan8872 connection failed. Penyebab layanan web belum terbukti. Percobaan menjalankan listener verifikasi8872 ditolak automatic review dengan alasan "blocked by policy" sebelum perintah dijalankan. Tidak ada server/worker existing yang dihentikan dan tidak dilakukan percobaan ekuivalen untuk melewati penolakan.

Screenshot PMI akhirnya memakai HTML aktual controller yang sama dan native assets melalui server sementara loopback static-only, tanpa login Laravel/DB request/SAP. Harness memblokir metode/path lain dan menutup server sendiri. Percobaan awal memakai CSS sebagai origin menolak history.replaceState; diperbaiki dengan origin HTML minimal, lalu19/19checks PASS. MAP/SMA masing-masing19checks PASS sebelumnya. Ini57pemeriksaan presentasi, bukan57login/HTTP/businessUAT passes. Screenshot desktop/mobile PMI dan desktop MAP diperiksa visual; desain tetap. `web-runtime-readiness.json` mencatat bukti dan tindakan pemulihan HTTP yang tersisa. Hasil engineering tidak menyatakan layanan web atau modul financially ready.


### Profil auditor dan diagnostik lokal

Percobaan audit detail pertama menggunakan CLI default128MiB dan dihentikan RECON_SNAPSHOT_MEMORY_BUDGET pada histori PMI. Tidak ada final audit file atau klaim pass dari percobaan itu. Audit ulang memakai plafon512MiB yang sama dengan managed financial display existing, hanya untuk proses auditor; batas worker/pool/collector aplikasi dan pengaman tidak diubah. Plafon CLI dicatat pada output audit, maksimum512MiB; unlimited ditolak. Headroom host teramati1.041.518.592bytes sebelum audit ulang (audit-read-profile.json). Transkrip awal dan ulang dipertahankan terpisah.

SELECT metadata ukuran payload global yang opsional ternyata mahal dan tidak diperlukan untuk menghitung saldo. Hanya query SELECT milik task dengan alias/SQL hash unik pada local schema yang dibatalkan melalui KILL QUERY, bukan proses/worker atau publikasi. Audit5facd78e-edbb-42cc-972a-9b0e03413f68 dan owned-diagnostic-cancellation.json mencatat identitas tepat. Diagnostik global tersebut dihapus dari helper berikutnya. Tidak ada SAP request, perubahan database/configuration, reset, purge atau worker termination.


### Pembaruan akses dan identitas filter

Pengguna mengonfirmasi URL http://127.0.0.1:8871 aktif. Pemeriksaan ulang login200/0,294detik, asetClosing200/0,005detik dan Closing anonim302/0,364detik berhasil (web-runtime-readiness.json). Penyebab timeout sebelumnya tetap belum terbukti; tidak disimpulkan sebagai bug server/proxy. Listener baru8872 tidak diperlukan. Tidak ada restart/stop layanan oleh task.

Cash Flow/P&L kini mengkanonisasi start_month tersembunyi menjadi bulan akhir setelah validasi rentang existing; perhitungan sebelumnya memang sudah satu bulan. Global/status/form yang sepadan memakai identitas display/job yang sama, mengurangi pekerjaan duplikat. Rentang TrenCOA, invalid-period negatives, scope dan izin tetap. Tes terfokus1/18 serta seluruh Closing Feature61/607 PASS. Total terakhir201tes/1717assertions; ownership/preimage Controller diambil sebelum perubahan.


<!-- CLOSING_BALANCES_FINAL_RESULTS -->
## Hasil akhir perhitungan aktual

[Audit aktual autentik](../evidence/closing/2026-12-18/balances-01/actual-finance-completed.json), audit ID `b1176a62-e19a-4490-bb46-93a81b117a2d`. Ketiga sumber Production mempunyai histori lengkap; enam company-period memenuhi persamaan saldo tepat dan kedua total detail saldo sama dengan laporan. Akhir Oktober sama dengan awal November. Basis audit adalah komposit sampai30November dengan master COA yang mencakup cutoff tersebut; screenshot sampel memakai November. Ini pemeriksaan publikasi/perhitungan, bukan laporan SAP independen atau HTTP browser acceptance.

|Perusahaan|Periode|Saldo awal IDR|Arus kas bersih IDR|Saldo akhir IDR|
|---|---|---:|---:|---:|
|MAP|2026-10|-7.245.938.978,61|-1.065.771.991,30|-8.311.710.969,91|
|MAP|2026-11|-8.311.710.969,91|-1.063.656.406,91|-9.375.367.376,82|
|PMI|2026-10|1.177.675.252,32|97.211.378,72|1.274.886.631,04|
|PMI|2026-11|1.274.886.631,04|-241.773.065,19|1.033.113.565,85|
|SMA|2026-10|248.042.293,35|17.001.187,66|265.043.481,01|
|SMA|2026-11|265.043.481,01|-42.530.373,14|222.513.107,87|

PTI tetap SOURCE_MISSING/diproses pengguna belakangan. Konsolidasi empat perusahaan tidak diklaim lengkap.

|Perusahaan|November Unallocated IDR|Jurnal belum teralokasi|
|---|---:|---:|
|MAP|-247.599.031,91|119|
|PMI|-153.743.249,19|522|
|SMA|-205.177.533,14|526|

Unallocated tetap material; detail alasan mapping/relation tidak pasti dipertahankan untuk Finance. Klasifikasi belum dinyatakan lengkap. P&L UNMAPPED dan akses otomatis laporan/template resmi SAP tetap terbuka.

Untuk menutup rekonsiliasi independen, diperlukan identitas template/parameter dan endpoint atau existing read-only query resmi SAP yang dapat diakses untuk Cash Flow/P&L serta GL/COA SMA, PMI, MAP Oktober-November2026: posting date, IDR/local currency, SBU perCompanyDB, P&L exclude closing entries. FinancialReportTemplates tidak terpapar dan SQLQueries accessible kosong pada audit sebelumnya. Tidak diminta export manual atau pembuatan query/config SAP baru. Matriks faros-vs-sap-official-status.csv membiarkan nilai SAP/selisih kosong dan status DATA NOT AVAILABLE/UNMAPPED sampai bukti resmi tersedia.

Perusahaan dan durasi audit ulang (seluruh laporan/detail dalam satu proses): MAP 75.884detik, PMI 1875.467detik, SMA 666.682detik. Ini bukan waktu respons browser. Capture READY MAP/SMA/PMI dan57checks presentasi terdapat pada `*-completed-browser.json`; PMI terakhir5,726detik adalah pembacaan hasil yang sudah disiapkan. Cold preparation masih dapat memerlukan beberapa menit dan publikasi historis relevan tetap membatalkan hasil agar tidak tertinggal.

Audit indeks MAP/SMA (`indexed-other-companies.json`, c53b4064-6be8-46cf-b76b-0c00f22f05fa) membuktikan count, report_total, filtered_total dan page_subtotal kedua detail saldo November sama dengan original stream sebelum indeks. Baseline code disimpan pada ownership-before-cash-index.json/owned-before-cash-index.patch. Setelah optimasi query key, drill-down PMI melalui existing managed worker READY 271.295detik termasuk antrean/autentikasi, 65811baris dan total Rp1.033.113.565,85; seluruh total/subtotal cocok. Audit ae9460f6-652f-47c7-ac81-b6c9ae1e6a0c. Ini sampel pengukuran, bukan SLA.

ClosingCashJournalIndex menyimpan asosiasi ID jurnal/akun saja, terenkripsi dan disposable, tanpa nominal/PII. Pemakaian wajib setelah full original authentication dan ledger/rule yang sama. Miss memvalidasi seluruh jurnal termasuk noncash; partial/failed stream tidak menerbitkan cache. Hit mengambil original maksimal500source keys memakai unique index existing dan tetap memeriksa missing/conflicting/foreign rows. EXPLAIN100key memperkirakan100selected rows dibanding5.898rows pada scan index lama. Tidak ada schema/index baru. Rollback optimasi melalui closing.balance_journal_index=false, dengan original authentication tetap wajib. Dictionary/proof gating di CLOSING_AUTOMATIC_SYNC.md.

Log Kernel-Power mencatat standby akibat lid18.21.59, masuk Modern Standby18.28.43, resume20.28.58WIB. Durasi7.997detik observer PREPARING dan audit MAP yang melewati standby tidak boleh dipakai sebagai benchmark. Probe PREPARING lama tetap bukti belum selesai, bukan PASS; sebagian sebelumnya juga melintasi perubahan kode. Observer terbaru memeriksa code hashes. Batas worker/pool/memori tidak berubah.

Audit capacity-24 juga menunjukkan pekerjaan lama masih menghitung setelah publikasi November berubah; observer key-index904detik tetap PREPARING dan tidak diklaim PASS. Closing sekarang memeriksa versi secara kooperatif pada batas pembacaan, maksimal tiap30detik: hasil kedaluwarsa berhenti sebagai SUPERSEDED tanpa menerbitkan READY/FAILED. Budget kooperatif480detik mengembalikan FAILED dengan CLOSING_PREPARATION_TIMEOUT, tanpa menaikkan limit worker. Context/lock selalu dilepas; interupsi tidak disamarkan menjadi data perusahaan hilang. Tes mencakup kedua batas tersebut dan propagasi kehilangan lease. Single SQL yang sedang berjalan selesai dahulu; ini bukan pembunuhan proses atau timeout jaringan keras.

Probe guard-final sebelumnya berakhir FAILED/CLOSING_PREPARATION_TIMEOUT; hal itu dipertahankan, bukan dianggap selesai. Perbaikan berikutnya ClosingPublicationIntegrity memakai kembali verdict autentikasi penuh hanya bila SEMUA ordered row identities (termasuk SHA256 raw ciphertext/pointer), signed coverage/completion, namespace, source/run, cutoff, code, key revision dan runtime tetap sama. Gated oleh kontrak migrasi immutable shared-payload/audit existing; bila kontrak tidak terbukti atau closing.integrity_cache=false, selalu full original scan. Cache terenkripsi hanya digest/coverage, tidak berisi nominal/approval. Perubahan baris noncash/source/metadata memicu original full validation lagi; tes warm-hit dan unsigned append/source-version/fallback lulus. Ini mengoreksi deskripsi iterasi awal yang menyebut full decrypt ulang setiap load: identitas seluruh original tetap diperiksa setiap load, dekripsi/hash plaintext penuh dapat dipakai ulang hanya pada bytes dan bukti yang identik serta immutable. Audit-only CLI menyiapkan verdict per publikasi; proses profil CLI read-only milik task sendiri dihentikan setelah identitasnya diverifikasi dan diganti helper berprogress. Tidak ada worker SAP/display dihentikan. Lihat owned-profile-cancellation.json dan original-integrity-prepared.json.

HTTP lokal8871 telah diperiksa ulang setelah pengguna mengonfirmasi URL: login/aset200 dan Closing anonim302 ke login. Percobaan listener8872 yang ditolak automatic review hanya riwayat dan tidak diperlukan. Lihat [bukti runtime dan tindakan](../evidence/closing/2026-12-18/balances-01/web-runtime-readiness.json). Alamat aktual pengguna telah dikonfirmasi; tidak diperlukan penggantian layanan. Pemeriksaan ini tetap bukan login browser berizin/businessUAT. Tidak ada klaim financial ready, UAT pass atau phase advance.

File perubahan, preimages dan reverse-check: ownership.json/owned.patch. Bukti syntax/201tes/1717assertions serta275artefak lama diverifikasi ulang. Manifest dan audit penutupan engineering dibuat terpisah setelah pemeriksaan akhir; no schema change, no SAP business/configuration writes.
<!-- /CLOSING_BALANCES_FINAL_RESULTS -->
