# Panduan Closing — FAROS V2

Menu **Closing** mempunyai tab **Cash Flow**, **Profit & Loss**, dan **Tren COA**. Ini laporan baca-saja atas snapshot SAP yang tersimpan di FAROS. Membuka laporan, detail, atau jurnal tidak melakukan sync/posting SAP dan tidak memberikan approval finansial.

Pada branch `merging`, gunakan prosedur migrasi Laravel internal untuk schema yang disetujui. Sinkronisasi Closing memakai scheduler FAROS dan antrean SAP. Persiapan tampilan memakai antrean `closing_display`, dengan nama yang dapat diatur lewat `FAROS_CLOSING_QUEUE`. Referensi skrip loopback 3307 serta catatan pelaksanaan di bagian historis di bawah berasal dari lingkungan `main`.

Update terbaru 17 Desember: lihat [implementasi otomatis](../reviews/CLOSING_AUTOMATIC_20261217.md) dan [daftar review Finance](../reviews/CLOSING_FINANCE_REVIEW_20261217.md), serta bagian Operasi otomatis/Aturan terbaru di bawah. Bagian lama tentang native assignment dan export adalah riwayat pendekatan sebelumnya; operasi terbaru memakai Service Layer otomatis dan U_GROUP_CASHFLOW, tanpa syarat export manual. P&L dan acceptance resmi tetap mengikuti kendala yang tercatat.

## Setup akses

Dari `faros-app`, jalankan `php artisan faros:closing:install-permissions`. Perintah ini sudah dijalankan di instalasi lokal pada 17 Desember 2026. Hanya lima definisi permission yang ditambahkan; role dan Company Access existing tidak berubah. Jangan menjalankan ulang `faros:security:install` untuk setup Closing karena perintah lama menyinkronkan katalog role secara lebih luas.

Di Administrasi, gunakan role kustom untuk memberikan `closing.view`, lalu permission tab yang dibutuhkan: `closing.cash_flow.view`, `closing.profit_loss.view`, `closing.coa_trend.view`. Untuk detail dan jurnal tambahkan `closing.detail.view`. Pengguna tetap harus mempunyai Company Access `can_view` untuk setiap SBU. Administrator konfigurasi tidak otomatis mendapat akses angka keuangan. Permission tab/detail memerlukan `closing.view` dalam role yang sama. Menu muncul sesudah hak ini diberikan; tidak ada grant otomatis kepada akun existing.

Pilih sumber global operasional. Untuk laporan beberapa SBU, gunakan **FAROS · Testing/Production · semua sumber** dan semua perusahaan yang diizinkan. Pilihan satu SAP/CompanyDB tetap membatasi filter Closing pada company tersebut. Source yang ambigu dalam company/environment yang sama harus dipilih secara eksplisit. SBU berasal dari master aktif dan hak pengguna, bukan daftar ilustrasi 13 company.

## Sumber dan persiapan

Gunakan alur existing **Koneksi SAP & Sync → Sync Periode**, dengan permission sync yang terpisah, untuk menarik **JournalEntries + COA** pada rentang tanggal yang benar. Closing tidak menambah endpoint SAP. Snapshot harus lengkap untuk periode laporan, sumber/version/CompanyDB/environment yang sama, dan mempunyai bukti publikasi/coverage autentik. Mode pengambilan open-items AR/AP saja bukan bukti lengkap company ledger.

Default bulan adalah bulan penuh terakhir yang tersedia menurut snapshot terpilih. Bulan yang dipilih secara eksplisit tidak dipendekkan secara diam-diam. Snapshot sampai 12 Desember belum membuktikan laporan sebulan Desember. Tidak tersedia berbeda dari saldo nol.

Persiapan menggunakan antrean existing `reconciliation_display`, worker display FAROS, dan cache file terenkripsi selama maksimal 900 detik. GET awal memvalidasi hak akses dan prasyarat metadata. Statement dengan salah satu SBU belum memenuhi sumber/periode/mata uang/mapping langsung menampilkan kebutuhan data per SBU, tanpa antrean dan tanpa membaca payload keuangan. Jika prasyarat metadata lengkap, barulah versi diperiksa dan persiapan berat diantrekan dengan status loading. Tren tetap menggunakan proses async untuk sumber yang tersedia; bila seluruh sumber tidak memenuhi prasyarat, alasan langsung ditampilkan. Persiapan pertama bisa memerlukan beberapa menit. Browser memeriksa status tiap 5 detik, maksimal 120 kali, berhenti ketika halaman berubah dan jeda ketika tab browser tersembunyi. Gunakan **Periksa kembali** bila masih menunggu. Jika persiapan gagal, worker tidak tersedia, atau batas polling tercapai, animasi berhenti dan label berubah menjadi laporan belum dapat ditampilkan; tidak terus menyatakan sedang menyiapkan. Queue `sync` ditolak dengan `WORKER_REQUIRED`; perhitungan besar tidak dijalankan di GET web secara diam-diam. `FAROS_CLOSING_ASYNC_DISPLAY=false` hanya untuk diagnosis terkontrol/fixture kecil, bukan solusi latency data besar.

Cache dipisahkan berdasarkan database runtime, actor, izin, company, source/environment, filter, mapping/currency/configuration, identitas seluruh snapshot/run/publication, dan generation storage SAP yang dilindungi migrasi existing. Schema lama memakai fingerprint payload penuh. Reader asli tetap memverifikasi seluruh publikasi sebelum hasil disimpan. Cache adalah hasil tampilan yang dapat dibangun ulang, bukan bukti SAP/approval. Detail/jurnal disiapkan terpisah dengan scope dan filter yang sama. Tidak ada tabel baru.

## Jika hasil masih N/A

N/A menyatakan dasar angka belum lengkap. Buka **Kebutuhan data per SBU**, yang kini langsung terbuka. Pemeriksaan konteks Production/semua empat SBU/Oktober2026 pada 17 Desember menemukan:

| SBU | Penyebab | Langkah berikut |
|---|---|---|
| SMA, PMI | Mapping Cash Flow belum lengkap | Lengkapi akun kas dan definisi alokasi/assignment per sumber, lalu bandingkan dengan report SAP. Metode langsung sudah tersimpan. |
| PTI | Sumber SAP Production aktif belum tersedia | Pengelola sumber menyiapkan sumber Production dan snapshot periode lengkap melalui alur existing. Tidak dibuat otomatis ketika membuka laporan. |
| MAP | Mata uang lokal company belum terverifikasi | Konfirmasi mata uang company terhadap bukti SAP; jangan menyimpulkannya hanya dari rekening bank tertentu. |

Memilih satu SBU mempersempit cakupan, tetapi tidak mengganti mapping/mata uang yang belum tersedia pada SBU tersebut. Semua-SBU tidak boleh menampilkan saldo sebagian sebagai total lengkap. Konfirmasi UDF Pendapatan/HPP dan metode langsung belum melengkapi group P&L lainnya, akun kas, field/ID/tanda alokasi, atau pembanding laporan resmi SAP. Pengelola dapat melengkapi konfigurasi menurut bagian di bawah; tidak ada angka yang diisi berdasarkan tebakan.

Pemeriksaan metadata yang menyatakan incomplete belum memverifikasi isi seluruh snapshot. Label **Sumber terverifikasi & kelengkapan** menghitung sumber report yang sudah lolos pemeriksaan, bukan jumlah konfigurasi koneksi yang tersimpan. Setelah metadata lengkap, validasi publikasi dan perhitungan tetap dijalankan oleh reader/worker asli.

## Mapping laporan yang wajib dibuktikan

Ketentuan terbaru pengguna pada 17 Desember 2026 sudah diterapkan sebagai **aturan sementara** di `faros-app/config/closing.php`, bagian `defaults`: `AA_LB_PROFIT=Y` menjadi Pendapatan, `AA_LB_COST=Y` menjadi HPP, dan metode Cash Flow `direct` (langsung). Nilai N/kosong tidak ditafsirkan sebagai kelompok beban lain. Konflik dua flag Y ditolak supaya akun tidak dihitung dua kali. Label **Aturan laporan & status konfigurasi** pada laporan menunjukkan revisi, status sementara, dan aturan aktif.

Pengaturan saat ini melalui konfigurasi deployment oleh pengelola aplikasi, belum berupa form administrasi. Ini tidak menambah permission atau memberi akses data ke pengelola konfigurasi. Bagian `profiles`, dikunci ID sumber, dapat mengganti defaults untuk sumber tertentu. Tidak ada COA contoh yang dipasang ke Production. Profil override berisi:

| Field | Arti / syarat |
|---|---|
| `company_id`, `source_version`, `environment`, `company_db` | Harus persis identitas sumber existing; perubahan sumber menolak profil lama |
| `evidence_reference` | Lokasi bukti definisi report/source yang sudah diverifikasi; bukan sekadar nama mockup |
| `local_currency` | Opsional, hanya mata uang lokal yang dibuktikan; konfigurasi `sap.local_currencies` existing mempunyai prioritas |
| `pl_reference` | Referensi dasar aturan P&L; saat ini konfirmasi sementara pengguna, bukan bukti report resmi SAP |
| `revision`, `status` | Revisi wajib; status `provisional` atau `configured` (bukan approval/verifikasi resmi) |
| `pl_rules` | Aturan flag ke group dan sign; array per profil mengganti seluruh aturan bawaan, `[]` menonaktifkannya |
| `accounts[Code].basis` | `movement` untuk mutasi periode atau `closing` untuk saldo akhir dengan bukti sejarah lengkap |
| `accounts[Code].sign` | `1`: debit − kredit; `-1`: kredit − debit, untuk Tren COA |
| `accounts[Code].pl_group` | `revenue`, `cogs`, `operating_income`, `operating_expense`, `nonoperating`, atau `tax` |
| `accounts[Code].pl_sign` | Kontribusi pada statement; default `-1` (kredit − debit), sehingga beban debit tampil negatif |
| `accounts[Code].consolidation_key` | Identitas COA konsolidasi yang disetujui; tanpa ini identitas tetap khusus source, walau nama akun sama |

Posting akun P&L native `at_Revenues`/`at_Expenses` yang belum dipetakan membuat P&L incomplete. Jangan menebak HPP, operating/nonoperating, atau pajak hanya dari prefix/nama akun. Parent `FatherAccountKey` yang berada dalam group mapping sama dapat diperluas/dilipat; nilai parent mencakup posting sendiri dan keturunannya, dengan detail yang sama. Konflik hierarki/basis antar-source ditolak.

Tren native `at_Revenues` menggunakan mutasi kredit − debit, `at_Expenses` mutasi debit − kredit. Ini mutasi akun, bukan klaim sudah cocok dengan template P&L. Akun tipe lain tanpa basis/sign terverifikasi tetap N/A. Debit/kredit negatif pada jurnal pembalik SAP dipertahankan sebagai nilai bertanda. Presisi agregasi DECIMAL(20,4); pembulatan hanya saat ditampilkan.

Metode Cash Flow yang dikonfirmasi adalah **langsung**, disimpan terpisah dari basis alokasi. Profil `cash_flow` memuat `method=direct`, `allocation=native_assignments`, `method_reference` untuk konfirmasi metode, `evidence_reference` untuk bukti rincian alokasi, daftar `cash_accounts`, `id_field`, `amount_field`, opsional `sign` (`1`/`-1`), dan `items[ID]` dengan `group` (`operating`, `investing`, `financing`, `adjustment`) serta `label`. Nama adapter lama `method=native_assignments` tetap dibaca untuk kompatibilitas konfigurasi lokal pertama. Metode/adapter yang belum didukung ditolak secara eksplisit. Tidak ada alokasi berdasarkan tebakan counter-account atau pembagian proporsional. Nama field/arti tanda harus dibuktikan terhadap assignment SAP actual sebelum dipasang. Setiap baris akun kas harus mempunyai total assignment yang sama dengan mutasi kas baris itu; selisih/assignment tak dikenal menolak report. ID item diberi identitas source agar ID yang sama dari dua CompanyDB tidak tercampur.

Saldo awal/akhir hanya tersedia apabila snapshot mencakup semua jurnal sejak tanggal jurnal pertama yang dibuktikan. Tanpa bukti tersebut, mutasi yang terklasifikasi dapat tersedia, sementara saldo tetap N/A. Rincian saldo menampilkan jurnal pembentuk saldo sampai batas yang benar. Bukti opening khusus rekening bank tidak dianggap mewakili semua akun kas company.

Pengguna mengonfirmasi `TableID=AACT` dan `OACT`, dengan AliasID `AA_CF_OPERASIONAL`, `AA_CF_INVESTASI`, `AA_CF_PENDANAAN`, `AA_LB_PROFIT`, `AA_LB_COST` pada 17 Desember 2026. Lima properti `U_` tersebut ditemukan pada COA tersimpan untuk keempat sumber aktif, dengan nilai Y/N. Identitas alias kini tercatat pada config dan flag ditampilkan pada pilihan COA sebagai fakta master, terpisah dari rumus report. `U_AA_GROUP_CF` juga berisi kode group yang bervariasi antarsumber; nama/arti kode tidak ditebak. AACT tidak diubah menjadi resource Service Layer dan tidak di-query secara langsung. Inventory: `docs/evidence/closing/2026-12-17/source-inspection.json`.

Konfirmasi terbaru menggantikan gap makna Profit/Cost dan metode: Profit berarti Pendapatan, Cost berarti HPP, Cash Flow langsung. Rincian template, akun operasional/nonoperasional/pajak, daftar akun kas dan hubungan assignment SAP tetap perlu dilengkapi. Flag CF pada COA saja belum menetapkan alokasi setiap transaksi kas. P&L yang masih mempunyai akun native pendapatan/beban dengan posting belum dipetakan tetap incomplete, walau Pendapatan/HPP sudah diklasifikasikan. Ini mencegah margin laba operasi/neto menjadi angka seolah lengkap. Enum pendapatan actual pada source adalah `at_Revenues`; fixture dan reader telah disesuaikan dengan enum yang benar tersebut.

## Mengubah pengaturan kemudian

1. Simpan preimage konfigurasi. Untuk mengubah semua sumber, edit `defaults`; untuk satu sumber gunakan `profiles[source_id]` beserta empat identitas sumber persis dan `evidence_reference`. Validasi source-version tetap berlaku sebelum defaults digabungkan.
2. Atur `pl_rules`, misalnya `pl_cost => [group => cogs, sign => -1]`. `sign` di aturan adalah sign kontribusi P&L: `-1` berarti kredit minus debit; HPP debit menjadi kontribusi negatif. Basis Tren dari aturan P&L adalah mutasi, dengan biaya debit-positif dan pendapatan kredit-positif.
3. Untuk pengecualian akun, isi `accounts[Code]` dengan `basis`, `sign`, `pl_group`, opsional `pl_sign`, dan opsional `consolidation_key`. `pl_group` eksplisit mengalahkan aturan UDF termasuk konflik dua flag. Aturan berlaku hanya pada sumber bersangkutan; kode/nama akun sama tidak otomatis dikonsolidasi. Gunakan keenam group pada tabel di atas, bukan asumsi berdasarkan nama akun.
4. Ubah `revision` dan referensi bukti, pertahankan `status=provisional` selama pendalaman. `configured` berarti diset, tidak menyatakan cocok dengan SAP. Lengkapi rincian direct Cash Flow setelah diketahui; mengganti metode saja tidak membuat assignment tersedia.
5. Jalankan pengujian Closing dan bandingkan laporan/detail terhadap report SAP untuk company/periode sama. Terapkan melalui prosedur deployment existing, termasuk pembaruan cache konfigurasi dan reload worker aplikasi yang relevan bila diperlukan. Jangan flush cache/queue seluruh modul. Versi cache Closing mengikat konfigurasi lengkap dan hash resolver; hasil lama tidak dipakai setelah aturan baru terbaca oleh proses.
6. Catat checksum sebelum/sesudah, revisi, alasan, operator dan bukti pengujian dalam handover/audit engineering existing. Audit akses Closing mengikat checksum definisi efektif per sumber. Riwayat ini tidak menjadi approval finansial. Tidak ada endpoint web untuk menulis aturan atau SAP.

Rollback follow-up hanya konfigurasi/resolver/UI/test Closing dari `docs/evidence/closing/2026-12-17/provisional/preimages`. Laporan lengkap pengujian tindak lanjut ada di `docs/reviews/CLOSING_PROVISIONAL_20261217.md`; bukti delivery awal tetap disimpan terpisah.

## Memakai laporan

1. Pilih bulan/rentang, SBU, dan mata uang; klik **Terapkan**. Pilihan semua SBU memakai master berhak dalam source global yang aktif.
2. Cash Flow dan P&L: buka/tutup group/parent COA, klik nominal terverifikasi untuk panel kanan. Penutupan panel tidak mengubah filter.
3. Tren: cari kode/nama COA, centang beberapa akun, hapus pilihan lewat tag. Mode Konsolidasi menampilkan satu seri per COA; Per SBU menampilkan COA × SBU. Klik legenda untuk menampilkan/menyembunyikan seri. Jika >12 seri, 12 pertama ditampilkan dan seri lainnya tetap dapat dipilih lewat legenda. Semua SBU berhak tetap terlihat di matriks; yang di luar filter diberi label.
4. Klik titik atau sel matriks membuka COA, bulan, SBU, mata uang, dan basis nilai yang tepat. Panel Per SBU dapat mempersempit rincian ke satu SBU; kembali ke Per SBU mengembalikan scope seluruh SBU terpilih.
5. Cari jurnal/dokumen/partner/referensi di panel. Pencarian dan pagination diproses server. Total laporan, total seluruh hasil pencarian, dan subtotal halaman ditampilkan terpisah. **Lihat Jurnal** membuka jurnal sumber tersimpan secara read-only; tidak membuat tautan SAP yang belum diverifikasi.

Pendapatan, laba kotor, laba operasi, dan laba bersih memakai total konsolidasi yang sama. Laba kotor = pendapatan + kontribusi HPP bertanda; laba operasi = laba kotor + pendapatan/beban operasional; laba bersih menambahkan nonoperasional dan pajak. Ketiga margin = laba terkait / pendapatan bersih × 100%, bukan rata-rata margin SBU. Pendapatan nol/tidak diketahui menghasilkan N/A. Perubahan margin menggunakan percentage point terhadap bulan sebelumnya yang tercakup.

Mata uang berbeda tidak dijumlahkan dan tidak dikonversi dengan kurs perkiraan. Konsolidasi di sini agregasi manajemen berdasarkan mapping eksplisit; belum mencakup eliminasi intercompany/konsolidasi legal. Sumber/periode/basis yang tidak lengkap tidak berubah menjadi 0.

## Status verifikasi 17 Desember 2026

Lihat [laporan delivery](../reviews/CLOSING_DELIVERY_20261217.md) untuk angka pengujian terbaru dan screenshot. Tiga referensi PNG dibuka langsung sebelum coding. Screenshot pengujian diberi label fixture teknis sintetis; bukan SAP live atau business UAT.

Pemeriksaan snapshot SMA/source2/Production tersimpan, Oktober–November 2026, membandingkan enam nilai dari tiga akun native dengan penjumlahan jurnal independen. Semua sama pada presisi empat desimal. Ini membuktikan aritmetika sumber tersimpan saja. Definisi sementara Pendapatan/HPP dan metode langsung sudah tersedia; rincian template/assignment dan perbandingan laporan resmi SAP belum tersedia. P&L/Cash Flow actual tetap incomplete sampai mapping posting yang tersisa lengkap. Tidak ada live SAP HTTP dalam pekerjaan ini.

## Rollback

Gunakan manifest, preimages, dan patch milik Closing di `docs/evidence/closing/2026-12-17/`. Balikkan hanya hunk/file milik Closing, termasuk link sidebar dan import JS. Pertahankan perubahan Working Capital yang berjalan paralel. Jangan reset database, menjalankan fresh/seed, menghapus audit/snapshot, flush seluruh cache, atau menghentikan worker sehat. Job Closing tidak melakukan transaksi finansial; hentikan penambahan permintaan baru sebelum mencabut kode job yang masih mengantre. Tunggu job tersebut selesai atau tangani melalui kontrol worker existing, tanpa menghapus antrean modul lain. Permission yang sudah dirujuk role/audit tetap dipertahankan; perubahan hak dilakukan lewat Administrasi yang diaudit.


## Actual validation ? 17 Desember 2026 (revision 2)

Status penerimaan dan kebutuhan file terbaru ada pada [audit actual](../reviews/CLOSING_ACTUAL_VALIDATION_20261217.md). Pengguna mengonfirmasi P&L tanpa closing entries dan SBU per CompanyDB. Profil FAROS sekarang memakai `pl_journals.excluded_original_types` dengan referensi konfirmasi, diterapkan bersama pada laporan dan detail. GL/tren dan CF tetap memakai basis masing-masing. Tipe jurnal NULL yang relevan membuat P&L incomplete; angka parsial bukan laba yang siap dipakai.

Mapping Closing saat ini dikelola pengelola aplikasi di `faros-app/config/closing.php`, bagian `profiles[<sap_data_source_id>]`; panel Aturan adalah informasi, belum form penyuntingan mapping. Finance perlu menyahkan daftar kas, mapping seluruh COA ke kelompok, basis/sign, item CF, template dan bukti pembanding. Pengelola memasukkan identity company_id/source_version/environment/company_db dan evidence_reference yang cocok, kemudian menguji ulang. Jangan mengisi daftar kas/AmountLC/LineItemID hanya karena nama field cocok: semua native assignment actual yang diperiksa kosong. Jangan mengubah UDF/configuration SAP untuk memaksa angka tampil.

Administrasi: buka Menu Permissions, pilih role khusus yang boleh mengakses keuangan, aktifkan `closing.view` dan tab yang dibutuhkan (`closing.cash_flow.view`, `closing.profit_loss.view`, `closing.coa_trend.view`), serta `closing.detail.view` bila perlu rincian. Simpan melalui admin berwenang yang berbeda, lalu pastikan Company Access dan source global benar. Hak konfigurasi admin tidak otomatis menjadi hak keuangan. Lima permission telah tersedia; audit ini tidak memberi grant pengguna lokal.

CLI audit lokal untuk pengelola memerlukan actor berwenang, bukan impersonasi browser: `php scripts/closing-live-metadata.php <actor-id> <source-id>`, `closing-live-definitions.php <actor-id> <source-id>`, `closing-audit-actual.php <actor-id> <source-id> <YYYY-MM> <YYYY-MM>`, lalu `closing-engine-actual.php <actor-id> <source-id>`. Helper evidence bertanggal ini menolak tujuan yang sudah ada; buat direktori/versi evidence baru sebelum audit berikutnya. Tidak memanggil sync/posting atau mengubah source. Pemeriksaan local retained memakai transaksi read-only; hanya audit engineering ditambahkan sesudahnya.

Kontrak `ClosingReportComparison` menerima normalisasi export resmi plus byte file asli, hash SHA256 dan referensi Finance. Cocokkan seluruh context termasuk template/cutoff/snapshot, LC/precision/sign, posting date, filter closing/reversal dan dimensi. Mapping atau parameter belum terbukti tetap UNMAPPED/NEED CONFIRMATION; SAP/file tidak tersedia tetap DATA NOT AVAILABLE. Tidak ada halaman upload pembanding resmi yang ditambahkan dalam delivery ini.


<!-- CLOSING_AUTOMATIC_20261217 -->
## Operasi otomatis melalui Service Layer (17 Desember 2026)

Bagian ini menggantikan persyaratan export/upload manual pada panduan validasi sebelumnya. Pengguna tetap membuka **Closing**, memilih perusahaan, periode, mata uang dan COA. UI Green Premium tidak berubah. Halaman dan drill-down membaca publikasi lokal FAROS; membuka halaman tidak memulai full sync SAP. Nilai tanpa dasar tetap N/A.

Administrator FAROS mengonfigurasi sekali dengan actor yang memiliki `sap.connection.manage`, `sap.sync.execute`, seluruh permission Closing dan akses company terkait. Tidak ada pemberian role otomatis. Contoh berikut memakai placeholder, bukan konfigurasi perusahaan/dummy actual:

```powershell
php artisan faros:closing:sync --actor=<actor-id> --sap-environment=Production --mode=full --enable --run-now
php artisan faros:closing:sync --actor=<actor-id> --source=<source-id> --sap-environment=Production --mode=resync --start=<YYYY-MM-DD> --end=<YYYY-MM-DD> --enable
php artisan faros:closing:validate --actor=<actor-id> --sap-environment=Production --start=<YYYY-MM-DD> --end=<YYYY-MM-DD>
```

Gunakan CLI memory_limit=512M untuk validasi actual besar, sama dengan worker SAP managed. `--source` dapat diulang; tanpa opsi ini semua sumber aktif pada environment tersebut dipilih dari master. `full` memulai histori dari tanggal jurnal pertama terverifikasi. `backfill` menerima jendela tanggal; `resync` wajib menyertakan kedua tanggal. Keduanya menerbitkan ulang bulan lengkap dalam rentang yang diminta; rentang parsial disimpan sebagai cakupan parsial dan tidak menggantikan bukti bulan penuh. `incremental` sesudah initial backfill memeriksa journal-ID baru, termasuk posting mundur, menyegarkan bulan berjalan/sebelumnya dan merotasi bulan histori. Koreksi jurnal lama terdeteksi saat bulan tersebut disegarkan; belum ada klaim CDC/realtime atau SLA semua histori karena update-watermark SAP belum terbukti tersedia. Gunakan resync periode bila koreksi historis diketahui.

Jalankan ulang konfigurasi hanya bila tidak ada pending run. Konfigurasi menolak source version berubah, actor dicabut atau company di luar hak akses. `--enable` wajib untuk konfigurasi collection baru; tanpa itu konfigurasi disimpan nonaktif. Untuk jeda/lanjutkan gunakan `faros:closing:sync --actor=<actor-id> --sap-environment=Production --pause` atau `--resume` (opsional `--source=<id>`). Kedua opsi ini mempertahankan plan, pending run, cursor dan bukti; job SAP yang sudah berjalan boleh selesai. Publikasi lokal tetap dapat dibaca saat collection dijeda. Jangan menghapus audit/snapshot/job pending atau memakai rollback database untuk sekadar menghentikan sync. Deaktivasi source/revokasi hak tetap menolak pembacaan pada reauthorization berikutnya.

Laravel mendaftarkan `faros:closing:sync --due` setiap lima menit. Pada mesin Windows lokal, `scripts/install-closing-schedule.ps1` memasang task terpisah `FAROS-Local-Closing-Automatic-3307`; wrapper `scripts/run-closing-schedule.ps1` hanya mengantrekan Closing dan memakai supervisor SAP existing. Task berjalan sebagai pengguna interaktif dengan hak Limited, tanpa password tersimpan; mesin dan sesi pengguna harus aktif. Deployment server memerlukan cron/Task Scheduler yang menjalankan scheduler Laravel dan supervisor sesuai lingkungan. Scheduler lokal ini tidak mengaktifkan Testing. Jangan menjalankan dua scheduler berbeda tanpa mempertahankan kunci unik job dan lock per source.

Periksa `faros:sap:health`, `closing_automatic_sources.status/reason_code/next_attempt_at` dan hasil `faros:closing:validate`. Status sumber, kalkulasi dan pembanding resmi dipisahkan: `SOURCE DATA VERIFIED`, `CALCULATION VERIFIED`, `SAP OFFICIAL REPORT MATCHED`, `MISMATCH`, `UNMAPPED`, `DATA INCOMPLETE`, `VALIDATION BLOCKED`. Status teknis tidak merupakan persetujuan Finance atau eliminasi intercompany. Saldo pembuka mensyaratkan cakupan kontigu dari jurnal pertama; saldo COA saat ini tidak dipakai sebagai saldo historis. Setiap perubahan snapshot/fakta/konfigurasi membatalkan ketergantungan cache Closing.

Kontrak laporan resmi otomatis disimpan pada `closing.official_queries.<source-id>.<tab>` setelah query **existing** dan otoritas hasilnya ditinjau Finance/SAP administrator. Kontrak memuat identitas company/environment/CompanyDB/source-version yang tepat, `evidence_reference`, kode dan SHA256 SQL SELECT yang telah didaftarkan, daftar relasi yang diperbolehkan, parameter tanggal bertipe date/integer tetap, report/template ID, Finance reference, basis posting/local-currency, dimensi kosong (SBU per CompanyDB), pengecualian P&L yang identik, nama field hasil dan pemetaan key kelompok/KPI/COA. Persentase ditandai `units.<key>=percent` dan dibandingkan pada 8 desimal; uang 4 desimal. Jangan menamai query ledger internal sebagai laporan SAP resmi. Tanpa sumber otoritatif, status resmi tetap VALIDATION BLOCKED. Collector tidak membuat atau mengubah SQLQueries maupun view.

Hasil API resmi disimpan terenkripsi pada private storage `closing-official-api/<uuid>.enc`, diikat hash dan signed audit, identitas sumber, kontrak dan publikasi ledger. Perubahan source/template/kontrak/snapshot mengharuskan pengambilan ulang; bukti lama tetap dipertahankan. Metadata/fakta SAP tersimpan terenkripsi pada tabel Closing, bukan pada log aplikasi. FinancialReportTemplates mentah hanya katalog sampai struktur/formula/mapping dan pilihan template perusahaan benar-benar terverifikasi. Flag Profit/Cost sementara dan grup custom Cash Flow tidak otomatis diangkat menjadi mapping Finance lengkap.

Kontrak `pnl_exclusions` hanya berisi aturan pengecualian pada tab profit-loss. Untuk cash-flow dan coa-trend nilainya `[]`; pengecualian closing entries P&L tidak diterapkan pada GL/tren atau saldo kas.

Migrasi additive `2026_12_17_000001_create_closing_automatic_sources.php` menambah dua tabel orchestration/facts, tanpa mengubah jurnal/master SAP atau tabel keuangan existing. Pakai `scripts/migrate-closing-automatic.php` untuk migrasi loopback existing; runtime DB user tetap tanpa DDL. Helper rollback hanya menerima Testing dan kedua tabel kosong. Untuk rollback deployment, nonaktifkan task Closing yang persis dimiliki deployment ini, biarkan job berjalan selesai, arsipkan facts/state/audit/bukti private, lalu rollback hanya hunk/task/tabel Closing setelah menilai FK. Jangan drop bukti populated secara otomatis.

Migrasi kedua `2026_12_17_000002_isolate_closing_publications.php` menambah satu tabel metadata append-only `closing_operational_generations` dan lima trigger lokal FAROS. Jalankan helper yang sama dengan `--purpose-isolation`; deployment memerlukan kedua migrasi. Trigger keutuhan dan generation existing dipertahankan. Bank/AR/AP/Working Capital memakai publikasi native, Closing opt-in ke publikasinya; perubahan native dan storage tetap membatalkan cache, progres/publikasi Closing tidak membatalkan cache native. Tidak ada DDL di SAP. Setelah kode siap, worker lokal memuat ulang secara kooperatif setelah job aktif selesai melalui supervisor existing.

Rollback data-preserving wajib mempertahankan shim pemisahan purpose (model/reader/helper dan dependency filter) selama publikasi `closing_period` masih disimpan. Jangan menjalankan reverse patch seluruhnya secara buta: patch adalah bahan review hunk, bukan izin menghapus kompatibilitas atau data. Nonaktifkan collector/fitur dan pertahankan fakta/audit/snapshot; generation table populated menolak down. Pelepasan shim membutuhkan rencana arsip/migrasi publikasi yang ditinjau terpisah.
<!-- /CLOSING_AUTOMATIC_20261217 -->

## Aturan terbaru Finance: Cash Flow dan kandidat P&L

Bagian ini memperbarui keterangan native-assignment sebelumnya. Cash Flow otomatis memakai master **U_GROUP_CASHFLOW** dan COA **U_AA_GROUP_CF** masing-masing company. Kelompok O/I/P dan label penerimaan/pengeluaran mengikuti master SAP. Daftar kas/bank ditarik dari **CashAccount=tYES**; 22 akun SMA, 27 PMI dan 20 MAP ditemukan pada audit 17 Desember. Daftar ini masih perlu ditinjau Finance terhadap kelengkapan seluruh akun kas perusahaan; bukan hardcode aplikasi. PTI belum memiliki source aktif sehingga belum dapat diaudit langsung.

Di **Koneksi SAP & Sync → Sync Periode → Master Cash Flow**, pilih sumber dan klik **Tarik master**. FAROS memakai grup dan COA lokal yang sudah terverifikasi serta hanya meminta data yang belum tersedia ke SAP. Daftar grup dan akun dapat dibuka tanpa koneksi baru. Master disimpan terenkripsi bersama referensi audit, satu record per sumber, dan berlaku selama versi koneksi tersebut masih aktif. Gunakan **Perbarui master** jika grup atau COA berubah di SAP. Hasil yang sama memakai record yang sudah ada.

Sync Periode tetap mengambil jurnal dan data pendukung periode sesuai objek yang dipilih. Closing memakai grup dari Master Cash Flow dan membaca penanda akun kas serta mapping COA dari bukti periode yang sedang dilaporkan. Panel master menampilkan mapping native SAP. Pemetaan tambahan yang sudah divalidasi di FAROS tetap mengikuti aturan Closing per sumber.

Pada jurnal yang relasinya pasti, kontribusi dihitung dari nominal akun lawan secara tepat. Transfer murni antar akun kas dalam company yang sama dikeluarkan. Jurnal campuran dengan hubungan tidak pasti atau mapping kosong masuk **Unallocated Cash Flow**. Nilainya tetap termasuk arus kas bersih. Buka nominal Unallocated untuk melihat jurnal dan akun lawan.

Saldo awal dan akhir memerlukan histori kontigu sejak jurnal pertama atau bukti saldo akhir untuk setiap akun kas pada bulan tersebut. Bukti saldo akhir membaca saldo lokal COA SAP, mencocokkan hash jurnal periode, lalu mengurangi mutasi setelah cut-off. Jurnal tambahan dalam periode menggugurkan saldo akun yang disentuh karena mutasinya belum masuk laporan. Jika satu akun kas kehilangan bukti, saldo kas gabungan tetap N/A.

P&L memakai Pendapatan/HPP yang telah dikonfirmasi, dan mengecualikan ttClosingBalance. Finance belum mengonfirmasi template P&L maupun kelompok lain. Pengelola dapat membuat daftar review otomatis dari publikasi SAP lokal yang diautentikasi:

```powershell
php -d memory_limit=512M artisan faros:closing:mapping-candidates --actor=<actor-id> --sap-environment=Production
```

Daftar memuat kode/nama COA, parent, root/ancestry, level/type/group yang tersedia, UDF relevan, mapping terbukti dan rekomendasi kategori. **UNMAPPED tetap UNMAPPED** walaupun rekomendasi nama terlihat masuk akal. Contoh akun bertipe pendapatan dengan nama uang muka tidak boleh dipromosikan otomatis. Tidak semua company memakai hierarki yang sama. Finance perlu memutuskan kategori akun pada daftar ini; pengelola memasang keputusan yang disahkan pada profil khusus source beserta identity, revisi dan bukti melalui prosedur konfigurasi FAROS sebelumnya. File CSV review bukan fasilitas impor konfigurasi dan tidak mengubah SAP.

Daftar audit dan sampel aktual terkini: [review Finance](../reviews/CLOSING_FINANCE_REVIEW_20261217.md). Perbandingan resmi tetap otomatis lewat API/query existing yang otoritatif apabila tersedia, tanpa persyaratan export manual. Jika akses belum cukup, [usulan administrator SAP](../reviews/CLOSING_SAP_READONLY_PROPOSALS_20261217.md) menjelaskan kebutuhan; semua SQL di sana adalah draft yang tidak dieksekusi atau dibuat di SAP oleh FAROS.

Untuk memeriksa data yang sudah tersedia, pilih SBU **SMA, PMI atau MAP** secara eksplisit dan periode Oktober/November 2026. Memilih semua empat perusahaan tetap menampilkan kebutuhan PTI karena source-nya belum ada; FAROS tidak menghilangkannya diam-diam dari konsolidasi. CF dapat menampilkan mutasi kas dan Unallocated sementara saldo masih N/A. P&L tetap N/A selama origin jurnal atau mapping belum lengkap. Tren hanya memberi nilai untuk basis/sign akun yang terbukti; saldo historis memerlukan histori lengkap.

Penghitung progres backfill tidak lagi membatalkan hasil periode yang sudah diterbitkan. Snapshot selesai baru, perubahan source/mapping/fakta atau hak akses tetap membatalkan cache. Bukti actual lokal MAP Oktober: display READY 3.86 detik, controller/Blade READY HTTP200 4.45 detik, 148 jurnal Unallocated dengan total detail sama; ini benchmark satu pembacaan CLI berwenang, bukan SLA browser, UAT atau kecocokan report resmi SAP. Bukti `automatic-01/actual-display-probe.json`.

Kapasitas host lokal saat audit sekitar 8GB RAM dan 4,47GB disk kosong. `closing.automatic_min_free_bytes` menahan pengambilan histori berikutnya di bawah cadangan default 2GiB; alasan `CLOSING_STORAGE_RESERVE_REQUIRED`/`CLOSING_STORAGE_CAPACITY_UNPROVEN` mempertahankan plan dan retry. Pekerjaan SAP yang sudah mengantre dapat selesai. Tambahkan kapasitas volume penyimpanan/database melalui prosedur administrator bila diperlukan; jangan menghapus audit/snapshot atau menurunkan batas untuk memaksa backfill. Untuk deployment database di volume/server lain, kapasitas database juga wajib dipantau terpisah.


<!-- CLOSING_GLOBAL_LOADING_20261218 -->
## Perbaikan Terapkan Global dan pemeriksaan status (18 Desember)

Muat ulang dengan Ctrl+F5 sekali untuk mengambil JavaScript terbaru. Terapkan Global dari Closing kini kembali ke Closing dan mempertahankan tab yang sah; pilihan rekening/COA/filter sumber lama tetap direset. Sumber sama dapat memakai hasil cache yang masih valid; nonce revisi sesi tetap diperiksa untuk operasi yang memerlukannya.

Ketika hasil READY, halaman membuka filter persis yang disiapkan. Status sesi/sumber/izin berubah menghentikan animasi dengan petunjuk. Tiga kegagalan pemeriksaan berurutan atau sekitar dua menit polling aktif menghentikan animasi; worker tetap dapat menyelesaikan pekerjaan. Gunakan Periksa kembali setelah layanan siap. Jangan menafsirkan berhentinya animasi sebagai bukti laporan finansial lengkap.

Uji lokal MAP November2026: cold READY sekitar29detik termasuk antrean, penerapan ulang sekitar1,3detik; bukan SLA browser. Semua SBU Production selesai memeriksa prasyarat sekitar2,5detik, tetapi PTI/SOURCE_MISSING membuat konsolidasi tetapN/A. Pilih MAP Production dan Oktober/November2026 untuk mutasi kas yang sudah tersedia. Saldo awal/akhir masih memerlukan histori lengkap; mapping dan official SAP reconciliation belum diterima.

Lihat [laporan perbaikan, tes, screenshot dan rollback](../reviews/CLOSING_GLOBAL_LOADING_20261218.md). Tidak ada perubahan desain, schema, permission atau data SAP.
<!-- /CLOSING_GLOBAL_LOADING_20261218 -->


## Saldo awal/akhir N/A ? pemeriksaan dan pemulihan 18 Desember 2026

Saldo awal/akhir membutuhkan cakupan jurnal yang tersambung sejak jurnal pertama SAP, bukan hanya mutasi bulan pilihan. Pada pemulihan ini MAP/PMI terhenti karena nominal sah SAP hingga6desimal ditolak jalur4desimal. Closing kini memakai perhitungan string tepat hingga6desimal; tampilan Green Premium tetap2desimal dan modul lain tetap memakai aturan sebelumnya. Tidak ada pembulatan jurnal agar lolos validasi.

Backfill melanjutkan periode berikut setelah publikasi selesai dan audit terverifikasi; tidak harus menunggu jadwal5menit untuk setiap bulan. Hanya satu run per sumber. Periode gagal, akses dicabut, identitas sumber berubah, pause atau ruang penyimpanan tidak cukup tetap menghentikan kemajuan dengan alasan yang diaudit. Setelah histori selesai, proses kembali ke incremental terjadwal. Jangan mengonfigurasi ulang full sync untuk mencoba melanjutkan, karena itu membuat rencana baru; gunakan mekanisme resume/checkpoint existing.

Untuk memeriksa hasil, pilih sumber Production/perusahaan yang tepat di filter global, buka Closing ? Cash Flow, pilih bulan lalu Terapkan. Periksa sumber/cakupan pada detail kelengkapan. Saat histori lengkap, saldo awal + arus kas bersih + penyesuaian harus sama dengan saldo akhir; drill-down memakai nominal tepat yang sama. Unallocated tetap terlihat dan tidak berarti saldonya nol. Kecocokan aritmetika tidak berarti sudah cocok dengan laporan resmi SAP.

PTI belum mempunyai koneksi SAP aktif pada master yang diaudit. Pengguna mengonfirmasi pada sesi ini bahwa PTI diproses belakangan; pemulihan sekarang berfokus MAP/PMI/SMA. Admin perlu melengkapi sumber CompanyDB PTI beserta koneksi read-only melalui Koneksi SAP & Sync. Memilih seluruh perusahaan akan tetap N/A apabila PTI belum tersedia; jumlah tiga perusahaan tidak ditampilkan sebagai konsolidasi lengkap empat perusahaan. P&L UNMAPPED dan pembanding resmi SAP tetap mempunyai kebutuhan validasi tersendiri.

Batas loading browser saat ini sekitar120detik halaman aktif/24polling, bukan lama seluruh backfill. Pekerjaan SAP/worker dapat berlanjut setelah pesan tunggu berhenti; Periksa kembali membuka hasil yang sudah selesai. Bukti hasil, status setiap perusahaan dan batasan aktual pemulihan dicatat di docs/reviews/CLOSING_BALANCES_20261218.md.

Finance kemudian menyetujui batas selisih absolut debit-kredit maksimalRp0,01 per jurnal untuk PMI setelah Service Layer dua kali mengirim selisihRp0,000001 pada jurnal4462 tanggal15Februari2018. Ini toleransi validasi, bukan pembulatan nominal seluruh laporan menjadi2desimal. Nominal asli hingga6desimal tetap utuh; selisih di atas batas, baris cacat dan bukti/source berbeda tetap ditolak. Perusahaan lain tetap persis tanpa toleransi. Aturan FAROS terikat identitas sumber/versi/mata uang dan audit bertanda tangan; tidak ada perubahan konfigurasi SAP. Batas ditampilkan pada Aturan laporan & status konfigurasi. Mengubah versi sumber atau mencabut aturan memerlukan review ulang dan dapat memblokir kembali histori PMI yang mengandung selisih tersebut; jangan menghapus bukti agar laporan terlihat lengkap.


Histori awal MAP, PMI dan SMA kini sudah selesai ditarik dan kembali ke incremental (monitor04). Hasil pemulihan layar/perhitungan akhir dicatat pada laporan review, terpisah dari status backfill. Publikasi otomatis yang dimulai setelah cutoff tidak lagi membatalkan laporan bulan sebelumnya. Perubahan publikasi bulan yang sama tetap menyiapkan ulang hasil agar angka tidak tertinggal.

Saldo MAP dapat negatif walaupun perhitungannya tersedia. Basis awal CashAccount=tYES mencakup akun Hutang Bank Panin Pokok KMK; Finance perlu mengonfirmasi perlakuannya dalam definisi kas/setara kas resmi. Jangan menghapus akun berdasarkan nama untuk memaksa saldo positif. Gunakan detail per COA dan Unallocated untuk review. Original SAP tidak diubah.


Riwayat pemeriksaan lokal18Desember: port8871 sempat timeout dan percobaan listener8872 ditolak automatic review, sehingga tidak dijalankan. Setelah pengguna mengonfirmasi URL aktual, pemeriksaan ulang login/aset8871 merespons200 dan Closing anonim302 ke login. Tidak diperlukan layanan baru atau restart worker. Pemeriksaan endpoint publik dan screenshot HTML controller bukan bukti authenticated browser login/businessUAT.

Untuk Cash Flow/P&L, bulan awal tersembunyi kini mengikuti bulan laporan agar filter sepadan tidak menyiapkan pekerjaan terpisah. Rentang TrenCOA tetap mengikuti pilihan awal-akhir.


Hasil hitung/detail Oktober-November MAP/PMI/SMA sudah diperiksa pada audit b1176a62-e19a-4490-bb46-93a81b117a2d. Contoh saldo akhir November: MAP Rp-9.375.367.376,82, PMI Rp1.033.113.565,85, SMA Rp222.513.107,87. Detail saldo berindeks tetap membaca original setelah autentikasi penuh; count, total dan subtotal sama dengan baseline. Ini belum merupakan kecocokan laporan resmi SAP; Unallocated/Finance mapping dan PTI tetap terbuka. Port8871 sudah merespons. Hindari standby ketika server lokal memproses; standby laptop18.22-20.29WIB menunda pemeriksaan dan bukan ukuran durasi normal.

<!-- CLOSING_DISPLAY_RECOVERY_20261221 -->
## Perbaikan pemantauan hasil — 21 Desember 2026

Ketentuan pemantauan120detik di atas digantikan: halaman Closing kini memeriksa hasil sampai maksimal10menit halaman aktif, setiap5detik pada2menit pertama kemudian15detik. Hasil READY membuka ulang filter yang sama secara otomatis. Ini batas pemantauan browser, bukan jaminan durasi proses. Batas worker540detik dan validasi sumber tetap. Kegagalan worker menampilkan alasan/kode; perubahan sesi/hak akses atau3kegagalan koneksi menghentikan pemantauan dengan pesan. Jangan mengulang klik Terapkan berkali-kali.

Muat ulang penuh sekali dengan Ctrl+F5 untuk mengambil komponen baru. Pilih MAP / SAP MAP · Production, buka Closing → Cash Flow, pilih Oktober atau November2026 lalu Terapkan. Hasil lokal yang diperiksa21Desember: saldo akhir OktoberRp−8.311.710.969,91 dan NovemberRp−9.375.367.376,82. Nominal negatif mengikuti cakupan CashAccount SAP yang telah dijelaskan di atas. Memilih seluruh perusahaan tetap memerlukan sumber PTI yang masih ditunda.

N/A pada P&L mempunyai sebab terpisah: klasifikasi COA dan sebagian tipe jurnal MAP belum terbukti. Buka kebutuhan data perSBU; Finance perlu mengonfirmasi kandidat kategori serta basis pengecualian jurnal bertipe tidak diketahui. Keberhasilan Cash Flow tidak menyelesaikan mapping P&L atau rekonsiliasi laporan resmi SAP. Lihat [hasil pemeriksaan dan batasannya](../reviews/CLOSING_DISPLAY_RECOVERY_20261221.md).
<!-- /CLOSING_DISPLAY_RECOVERY_20261221 -->

<!-- CLOSING_ALL_COMPANIES_20261222 -->
## Pemeriksaan semua perusahaan - 22 Desember 2026

Perbaikan berlaku untuk seluruh sumber Closing, bukan khusus MAP. Muat ulang penuh sekali (Ctrl+F5), pilih perusahaan dan sumber Production yang sama pada filter global, lalu buka Closing dan Terapkan periode laporan. Cash Flow November 2026 dan sampel Tren COA Oktober-November telah dihitung dari snapshot Service Layer SMA, PMI dan MAP. Bukti angka dan batasannya ada pada [review seluruh perusahaan](../reviews/CLOSING_ALL_COMPANIES_20261222.md).

Histori yang belum siap kini dikerjakan bertahap dengan jumlah publikasi yang telah diperiksa. Hindari klik Terapkan berulang. Jika progres terus bertambah, halaman dapat mengamati sampai 30 menit; bila tidak ada kemajuan selama 10 menit, halaman berhenti menunggu dan menyediakan Periksa kembali. Ini batas pemantauan, bukan janji durasi. Pemeriksaan pertama setelah perubahan versi validasi dapat membangun ulang cache histori; pembacaan berikutnya memakai hasil terverifikasi selama sumber/versi/filter tetap sesuai. Kegagalan dan sumber tidak lengkap tetap ditampilkan.

Untuk melihat total tiga sumber yang tersedia, pilih hanya SMA, PMI dan MAP dengan mata uang yang sesuai. Pilihan seluruh perusahaan masih mencakup PTI yang belum mempunyai sumber; hasil itu tidak dapat disebut konsolidasi lengkap. PTI tetap menunggu penyiapan koneksi oleh pengguna. Belum ada eliminasi intercompany yang dibuktikan.

P&L N/A tetap berlaku ketika kategori atau tipe jurnal belum terbukti. Register review Finance berada di `faros-app/storage/app/private/closing-all-companies/finance-mapping-candidates.csv`: 207 kandidat SMA, 207 PMI dan 122 MAP. Admin yang berwenang dapat membuka file lokal ini; file tidak dipublikasikan sebagai unduhan tanpa izin. Finance mengisi kategori yang disetujui beserta referensi persetujuan; konfigurasi FAROS kemudian ditinjau dan diuji ulang. Rekomendasi pada file bukan mapping yang sudah disetujui. Seluruh nominal SAP dan aturan pengecualian closing entries tetap dipertahankan.

Cash Flow yang sudah tersedia masih menampilkan Unallocated untuk hubungan akun lawan atau mapping yang belum pasti. Saldo negatif MAP perlu review definisi kas/setara kas Finance. Keberhasilan hitung dan kesamaan detail bukan bukti MATCHED terhadap laporan resmi SAP. Pembanding resmi otomatis belum tersedia melalui kapabilitas Service Layer yang dapat diakses; tidak ada permintaan export manual baru atau perubahan SAP.
<!-- /CLOSING_ALL_COMPANIES_20261222 -->

<!-- CLOSING_DETAIL_TIMEOUT_20261222 -->
## Detail transaksi Cash Flow - 22 Desember 2026

Jika klik COA/item menampilkan "Waktu tunggu habis", muat ulang penuh sekali dengan Ctrl+F5 untuk mengambil perbaikan komponen detail. Klik kembali nilai item. Permintaan detail sekarang memakai batas 25 detik per GET dan maksimal tiga kegagalan koneksi berturut-turut; respons 202 berarti worker masih menyiapkan hasil dan akan diperiksa lagi otomatis. Pencarian/pagination tetap memakai filter sumber, perusahaan, periode dan item yang sama. Tidak perlu klik Cari berulang saat loading.

Mengganti item, mencari lagi atau menutup panel membatalkan permintaan sebelumnya. Hasil lama tidak boleh mengisi panel baru. Setelah tiga kegagalan koneksi, sesi/hak akses berubah, atau worker gagal, panel berhenti dengan pesan yang sesuai. Batas menunggu persiapan tetap 10 menit tanpa kemajuan; sampai 30 menit hanya ketika progres sumber yang sah terus bertambah. Ini bukan janji durasi. Klik Cari setelah penyebab koneksi/worker pulih; perubahan sumber memerlukan muat ulang laporan.

Pemeriksaan histori, hak akses, total detail, nominal asli dan aturan Cash Flow tetap berlaku. Item tidak dipetakan tetap Unallocated. Hasil pemeriksaan aktual dan batasannya dicatat pada [perbaikan timeout detail](../reviews/CLOSING_DETAIL_TIMEOUT_20261222.md).
<!-- /CLOSING_DETAIL_TIMEOUT_20261222 -->


<!-- CLOSING_PMI_PNL_20261223 -->
## PMI P&L: rincian tersedia, kategori belum lengkap (23 Desember 2026)

Pilih PMI Production > Closing > Profit & Loss > November2026. Ketika bukti sumber lengkap namun kategori/jenis jurnal belum lengkap, panel Rincian akun P&L dari jurnal SAP menampilkan debit, kredit, kredit-minus-debit dan pembanding per COA. Ini mutasi mentah sebelum pengecualian jurnal penutup, bukan laba bersih final. Akun dengan aktivitas pembanding saja memiliki N/A pada kolom periode berjalan. Tabel dapat digeser horizontal pada desktop/mobile; nominal tidak dipotong. Telusuri jurnal membuka Tren COA dengan perusahaan, akun, currency dan bulan yang sama jika berhak.

COA belum dipetakan berarti kategori P&L belum dibuktikan pada aturan sumber, bukan data SAP hilang. Pemeriksaan PMI November/October:66 akun posted belum dipetakan dan ada OriginalJournal yang belum terbukti. Data84 akun ditampilkan tanpa mengubah mapping/approval/source. Finance perlu memberi kategori resmi per COA, dan pemilik SAP perlu membuktikan jenis jurnal untuk pengecualian penutup; pengelola kemudian mengikuti kontrak profiles di atas. Jangan menebak klasifikasi dari nama akun atau menyalin profil perusahaan lain. KPI resmi tetap N/A hingga lengkap.

Hasil, bukti, batas kinerja dan rollback: docs/reviews/CLOSING_PMI_PNL_20261223.md. Tidak ada SAP write-back atau perubahan approval.
<!-- /CLOSING_PMI_PNL_20261223 -->


<!-- CLOSING_DETAIL_FAST_20261223 -->
## Detail Cash Flow yang dipercepat ? 23 Desember 2026

Buka Closing > Cash Flow, pilih periode dan SBU, lalu Terapkan. Setelah laporan siap, klik item/kelompok arus kas. Baris bulanan sekarang disiapkan bersama laporan, sehingga klik item lain, Cari, halaman berikutnya, dan Lihat Jurnal memakai hasil terverifikasi yang sama. Total Nilai Laporan tetap terpisah dari total pencarian dan subtotal halaman. Tampilan Green Premium serta klasifikasi Unallocated tidak berubah.

Pemeriksaan source, perusahaan, environment, versi, mapping dan permission tetap dilakukan setiap permintaan. Jika data sumber berubah, izin dicabut, atau bagian data tersimpan rusak/kedaluwarsa, FAROS menyiapkan ulang data dan tidak menampilkan nominal lama. Persiapan sumber pertama kali tetap dapat memerlukan waktu; target lima detik diuji untuk isi detail setelah laporan/periode selesai disiapkan. Detail saldo historis, P&L dan Tren COA masih memakai persiapan kanonis sebelumnya. Scope yang melampaui batas penyimpanan detail juga memakai jalur kanonis; batas tersebut bukan alasan memotong transaksi.

Pengelola lokal menggunakan migrator khusus `php scripts/migrate-closing-read-generations.php` (opsi `--testing` untuk database uji). Migrasi hanya menambah log perubahan lokal FAROS; jangan menambah query/konfigurasi atau menulis data SAP. Worker display existing tetap satu dan memuat kode baru secara kooperatif. PTI masih menunggu sumber SAP yang akan diproses pengguna. Kesiapan data/laporan tetap memerlukan ketentuan validasi Finance yang sudah dicatat; percepatan ini bukan status MATCHED terhadap laporan resmi SAP.
<!-- /CLOSING_DETAIL_FAST_20261223 -->

Pencatatan akses Closing yang berhasil kini masuk ke antrean database terenkripsi sebelum respons tampil. Worker display existing mencatatkannya ke rantai audit dengan ID permintaan dan waktu akses asli. Karena itu, entri akses dapat muncul sesaat kemudian pada Otorisasi & Audit. Jika terlambat, periksa worker display dan antrean gagal di Sistem; jangan menghapus antrean. Audit penolakan akses dan transaksi finansial tetap mengikuti proses sebelumnya.


<!-- CLOSING_PMI_NAME_MAPPING_20261223 -->
## PMI: pemetaan berdasarkan nama telah diaktifkan

Konfirmasi pengguna23Desember2026 mengesahkan nama akun sebagai dasar mapping PMI. Aturan P&L PMI kini menggunakan nama akun dan hierarki COA sumbernya sendiri; HPP diprioritaskan sebelum kata Penjualan, PPh21/pajak daerah berbeda dari pajak penghasilan, dan bunga/kurs/kelompok lain-lain dibedakan dari operasional. Override COA eksplisit tetap lebih tinggi. Aturan dua flag lama tidak menjadi fallback untuk PMI; perusahaan lain tidak berubah. Aturan dibatasi PMI/source3/Production/CompanyDBPMI/version4 dengan audit1bfc7693-3400-4a54-9d19-7ea4874ca082 dan referensiUSER_PMI_ACCOUNT_NAMES_VALID_20261223.

November2026/pembandingOctober: seluruh84 akun beraktivitas sudah berkategori, nol blocker COA.343 master finansial terklasifikasi; satu master bernama Hutang Konsinyasi dengan AccountType finansial tidak dipaksakan menjadi beban dan tidak memiliki aktivitas terkait.80 kategori aktivitas berubah, termasuk pengisian yang kosong dan koreksi klasifikasi lama. Nominal debit/kredit/mutasi tidak berubah. Cari label P&L berdasarkan nama akun dan hierarki sumber pada aturan laporan; periksa kategori setiap baris melalui rincian dan Trend.

P&L final masih diblokir oleh18 jurnal akhirbulan yang tidak menyertakan OriginalJournal. Dua sampel dicek melalui GET koleksi SAP yang diizinkan dan jenis tetap tidak tersedia. Jangan menebak bahwa semuanya jurnal biasa atau menonaktifkan pengecualian jurnal penutup. Nama akun valid tidak menetapkan jenis jurnal. P&L final memerlukan bukti jenis dari sumber SAP/Finance; rincian mutasi tetap dapat dibaca.

Setting privat FAROS_CLOSING_PNL_NAME_RULES memuat identitas sumber, algoritma, referensi dan audit; tidak memuat salinan dokumen. Perubahan sourceversion/CompanyDB/environment menolak aturan lama. Pengelola berizin perlu reassessment/audit untuk perubahan tersebut. Rollback hanya setting/hunk milik tugas, bukan keseluruhan.env, database, histori approval atau cache bersama. Rincian hasil/tes/known gap: docs/reviews/CLOSING_PMI_NAME_MAPPING_20261223.md.
<!-- /CLOSING_PMI_NAME_MAPPING_20261223 -->


<!-- CLOSING_COMPANY_SWITCH_20261223 -->
## Perpindahan perusahaan Closing ? 23 Desember 2026
Pilih perusahaan pada filter global, pastikan lingkungan/sumber sesuai, lalu Terapkan Global. Closing tetap menggunakan sumber dan hak akses perusahaan yang baru. Perusahaan tanpa koneksi seperti PTI menampilkan kebutuhan sumber; perusahaan itu tidak dihilangkan diam-diam dari konsolidasi.

Laporan yang sudah disiapkan dapat digunakan kembali paling lama empat jam, dengan pemeriksaan ulang hak akses, identitas sumber, publikasi/bukti, konfigurasi dan perubahan seluruh baris asli pada setiap pembukaan. Batas empat jam bukan penundaan pembaruan: publikasi/perubahan yang relevan langsung mengganti versi dan menyiapkan hasil baru. Detail/jurnal tetap memakai batas yang sudah berlaku. Verifikasi pertama atau publikasi baru masih dapat memerlukan persiapan; status PREPARING bukan data selesai. Tidak ada angka simulasi atau pemanggilan sinkronisasi SAP dari halaman ini.

Jika bahkan halaman login atau /up ikut tidak merespons, periksa server lokal dan kesehatan supervisor sebelum mengulang filter. Pemulihan kali ini menunggu pekerjaan worker selesai lalu memuat ulang secara kooperatif; tidak menghapus antrean, mematikan paksa worker, atau mengubah SAP. Bukti dan batas hasil pengukuran: docs/reviews/CLOSING_COMPANY_SWITCH_20261223.md.
Terapkan Global untuk Closing sekarang menyimpan receipt audit terenkripsi secara durable sebelum pengalihan halaman. Worker yang sama kemudian menambahkan event workspace/source_context.changed yang ditandatangani, lengkap dengan identitas perusahaan dan request asli; kegagalan dipertahankan untuk retry. Ini menghindari tunggu kunci actor selama publikasi SAP. Penolakan akses dan perubahan sumber dari menu lain tetap menggunakan audit sinkron. Tidak ada penghapusan audit atau perubahan izin.

Server lokal8871 kini berjalan melalui PHP server detached seperti launcher FAROS, menggantikan proses artisan serve lama yang melakukan reload otomatis saat konfigurasi berubah. Proses web lama saja diganti setelah seluruh worker drain normal; database, sesi, antrean dan snapshot dipertahankan. Untuk rollback, kembalikan hunk kode milik pekerjaan ini; pertahankan processor RecordClosingSourceAudit sampai seluruh receipt tersimpan selesai diproses, serta seluruh bukti/audit/generation yang ada.
<!-- /CLOSING_COMPANY_SWITCH_20261223 -->


## CLOSING_GLOBAL_NAME_POLICY_20261223

P&L name/hierarchy classification now applies to every registered and future company via an authenticated global default. Existing source/per-COA overrides retain precedence; no company-ID whitelist or additional onboarding mapping is needed. Normal source setup, permissions and verified journal evidence remain required. Retained November Production data: SMA 78, PMI 84, MAP 26 activity accounts, each with zero posted-COA mapping blockers. PTI has no source; SMA Testing lacks period coverage. Official P&L remains incomplete pending original SAP journal-type evidence.

82 backend tests / 355 assertions passed, including future-company fixtures, Production, scope isolation, RBAC, tampering and override negatives. No migration, SAP write, financial approval, UI redesign or live-browser claim. Impact: Closing P&L, its account drill-down and consolidated grouping only. Manual use, owned file list, unchanged relationships, rollback and limitations: `docs/reviews/CLOSING_GLOBAL_NAME_POLICY_20261223.md`. Evidence: `docs/evidence/closing/2026-12-23/global-name-policy-01/`.


## CLOSING_PNL_JOURNAL_REFERENCES_20261223

Closing P&L now directly lists source JdtNum, company/CompanyDB/environment, posting date and current/previous period for unproven journal types. Source/journal deduplication and existing scope/read audits retained; N/A and closing exclusions unchanged. 30 focused tests/225 assertions and8 Chrome component-replay checks passed; no authenticated HTTP UAT claim. Actual November:44 journals (SMA16/PMI18/MAP10). No SAP request/write, migration, financial approval or phase change. Manual, owned files, unchanged relationships and rollback: docs/reviews/CLOSING_PNL_JOURNAL_REFERENCES_20261223.md. Evidence: docs/evidence/closing/2026-12-23/pnl-journal-reference-01/.


## CLOSING_PNL_ACCOUNT_JOURNALS_20261223

Corrected journal placement per user: added No. Jurnal SAP (JdtNum) inside Rincian akun P&L dari jurnal SAP, directly on each account row after account name/category. All constituent journal types are included in this raw activity table, not just blocking journals; duplicates within each source/account/period are collapsed. Current month and previous month labels separate references; posting date is available on hover. A bounded-height scroll area preserves all references without unbounded row height. Known closing journals remain visible in raw movements while remaining excluded from official P&L as before. Existing separate blocker table is retained.

Runtime ownership: ClosingReport.php adds journals.current/previous maps during the original source line iteration, pnl-activity.blade.php renders the new escaped column. ClosingPnlActivityTest.php tests exact IDs, account/source isolation, duplicate lines, previous-only and closing-type references, unchanged amounts/N/A and native partial rendering. No migration, new relationship, source write, financial approval, endpoint or SAP call. Existing Company -> source -> verified journal lines -> report/account activity relationship and read audit are reused. Existing ClosingReport code fingerprint invalidates old prepared reports normally; no global cache purge, extra scan or worker capacity increase.

Evidence: 22 focused backend tests/196 assertions passed (unit.xml, feature.xml), plus8 Chrome component-replay checks at1440x900 and390x900; desktop capture visually inspected. Browser replay uses actual authorized retained PMI November data: all84 activity accounts have constituent journal references. No authenticated HTTP/Finance UAT or page latency claim. Screenshots account-journals-1440.png and account-journals-390.png, actual.html/json, preimages and owned.patch in docs/evidence/closing/2026-12-23/pnl-account-journals-01/. Table uses contained scrolling to preserve financial columns on narrow viewports.

Manual: Closing -> Profit & Loss -> Rincian akun P&L dari jurnal SAP -> No. Jurnal SAP (JdtNum) on the relevant COA row. Read Periode laporan or Bulan pembanding, scroll the reference list, copy the journal number into SAP Journal Entry in the matching company/source. Hover shows posting date. Existing Telusuri jurnal link remains available under the original permission. Applies dynamically to all companies/sources with authorized retained data; missing data is not fabricated. Report readiness/closing exclusions are unchanged.

Rollback only the owned hunks in the collector, partial and focused tests using preimages; preserve the prior separate diagnostic table and concurrent source/cache work. No phase advance. Impact limited to Closing P&L, shared calculation/cache identity and existing company/source/route authorization regression coverage. Schema relationships unchanged, no new ERD edge. Existing successful read audit covers access; completion receipt is engineering evidence only.


## CLOSING_CONFIRMED_JOURNALS_20261223

User-confirmed44 exact previously displayed closing journals now excluded from P&L (SMA16/PMI18/MAP10), with signed source/company/version/environment/CompanyDB/JdtNum/date/full-payload hash bindings. No wildcard unknown-type rule; future unconfirmed/changed/conflicting entries still block. SAP OriginalJournal and all raw activity unchanged. Rincian akun retains journal references and labels penutup terkonfirmasi even after READY. Actual November controllers: all3 READY, zero P&L issues;78/84/26 raw activity accounts unchanged, group sums match. MAP margin remains N/A because revenue0; profit/loss nominal is available. Missing source/period states remain missing.

63 tests/427 assertions and15 native Chrome replay checks PASS; not authenticated HTTP/Finance UAT or official SAP report matching. No schema, resource ceiling, financial approval, SAP write, UAT or phase change. Initial observer source-context error corrected in harness without weakening scope guards. Manual, files/relationships/limits/rollback: docs/reviews/CLOSING_CONFIRMED_JOURNALS_20261223.md. Evidence/audits/screenshots: docs/evidence/closing/2026-12-23/confirmed-closing-01/.
