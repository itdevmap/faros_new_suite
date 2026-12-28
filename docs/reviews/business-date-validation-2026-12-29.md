# Penolakan tanggal WIB pada Bank dan Closing

## Temuan

Pengguna melaporkan Rekonsiliasi Bank dan Closing gagal dimuat pada server `192.168.1.248:81`. Pemeriksaan HTTP terautentikasi mereproduksi HTTP 422 pada kedua halaman, bukan kegagalan komponen JavaScript: Bank menolak `period_end`, Closing dengan satu BU dan periode eksplisit menolak `cutoff`.

Pada pemeriksaan pagi 29 Desember 2026 WIB, kalender aplikasi/validasi default UTC masih 28 Desember. Header/default periode sudah memakai `Asia/Jakarta`. Rule `before_or_equal:today` memakai UTC, sehingga tanggal yang dibuat oleh halaman sendiri dianggap masa depan. Closing memvalidasi parameter utamanya dalam WIB, tetapi pembaca portfolio/progres di dalam pemeriksaan masih memakai batas UTC. Perbaikan sesi sebelumnya bukan penyebab HTTP 422 ini.

## Perubahan dan scope

`BusinessDate::notAfterToday()` menghasilkan batas tanggal WIB secara dinamis. Dipakai pada filter periode Bank, cutoff/rekap/detail/katalog/ekspor Bank, validasi controller matching dan konsolidasi, serta pembaca Bank Difference, progres Bank dan portfolio AR/AP yang digunakan Closing. Besok menurut WIB tetap ditolak; format tanggal, urutan rentang, izin, sumber dan pemeriksaan bukti tetap berlaku.

Tidak mengubah timezone global/timestamp database, layout, route, schema, algoritma pasangan, hasil analisis atau keputusan Closing. Tidak mengubah engine matching/analisis maupun seluruh validasi kalender di modul lain dalam scope ini. Tanggal dan periode tidak di-hardcode. Source hanya pada FAROS utama lokal; tidak commit, push atau deploy.

File: `app/Support/BusinessDate.php`, `app/Http/BankMatchingPeriod.php`, controller `BankReconciliationController`, `BankMatchingController`, `BankConsolidationController`, serta reader `DashboardBankDifference`, `DashboardBankProgress`, `DashboardDocumentPortfolio`. Tes baru `tests/Unit/BusinessDateValidationTest.php`.

## Verifikasi aktual

- Server sebelum patch: GET Matching HTTP 422 (`period_end`), GET Closing dengan satu BU dan cutoff WIB HTTP 422 (`cutoff`). Pemeriksaan melalui sesi diagnostik sendiri, tanpa tindakan finansial.
- Tujuh belas tes tanggal menguji validator asli pada awal hari WIB, sebelum/sesudah tengah malam UTC, pergantian bulan/tahun, penolakan besok, format/rentang invalid dan izin pembaca Closing. Tidak memakai database.
- Digabung suite sesi paralel, pemuatan Bank/Dashboard, reader, temuan dan Closing: **89 tes / 331 assertion lulus**. Pint helper/tes baru dan lint sembilan file PHP terkait lulus; diff tanpa kesalahan whitespace.
- Native controller/Blade lokal terhadap database aktif dalam transaksi READ ONLY: Matching HTTP 200, panel awal native; Closing HTTP 200 dengan panel pemeriksaan/bukti lengkap, tanpa banner kegagalan atau empty pemeriksaan. Antrean fake, HTTP eksternal dicegah, audit append dan launcher worker dinonaktifkan hanya pada harness. Tidak menjalankan matching, analisis, closing/simpan atau mengakses DB QA.
- Waktu sampel lokal pertama: Matching 4.331,56 ms (SQL 34,14 ms); Closing 5.238,65 ms (SQL 115,92 ms). Ini verifikasi pemulihan validasi/render, bukan klaim SLA atau pengukuran HTTP server sesudah deployment.

Server belum menerima source perbaikan. UAT HTTP sesudah CI/CD tetap perlu. Pembacaan Matching penuh setelah panel awal tidak dijalankan ulang dalam pemeriksaan ini. Rollback hanya delta tujuh pemakai rule dan helper/tes baru; tidak memerlukan perubahan atau reset database.
