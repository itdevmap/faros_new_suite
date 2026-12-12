> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Panduan Working Capital — Phase09 operasional

17 November 2026. Laravel/MySQL existing; tidak mengubah SAP atau membuat transfer bank. Preview UI06 yang sudah diterima tetap tersedia di local/testing dan tetap berlabel sintetis. Fitur di bawah memakai database FAROS operasional; screenshot pengujian berasal dari schema Testing dengan sumber/scanner kontrak sintetis, bukan SAP live.

## Masuk dan prasyarat

Jalankan `powershell -ExecutionPolicy Bypass -File .\START_FAROS_APP.ps1` dari root, buka http://127.0.0.1:8871, gunakan akun/password existing. Buka `/workspace/working-capital?mode=operational`. Akun existing adalah configuration Admin, tidak otomatis punya WC/approval. Admin mengatur company, bank/source, role dan grant untuk pengguna finance/reviewer/approver yang berbeda; jangan memakai akun QA atau membuat data contoh di local/production.

SAP Testing belum tersedia. Agar ada angka berbukti, perlu source read-only yang benar, currency bank/GL dan riwayat snapshot lengkap, dokumen bank clean hasil scanner nyata, parsing dan approval statement, Bank Matching, serta review AR/AP untuk invoice yang akan direncanakan. Data kosong, source tidak lengkap atau izin kurang memang menghasilkan empty state/403/“Belum tersedia”, bukan angka0 atau status Connected.

## Filter dan cakupan

Satu menu dengan sembilan tab: Ringkasan, Saldo Cut-off, Budget Mingguan, Rencana AR, Rencana AP, Forecast, Funding Holding, Budget vs Actual, Laporan. Pilih perusahaan atau semua yang diizinkan, currency dan rekening; cut-off hari Minggu, as-of tidak melebihi hari ini,1–13minggu berikutnya. Minggu ISO Senin–Minggu Asia/Jakarta. Semua13perusahaan dapat dipilih jika sudah dikonfigurasi dan diberi akses; aplikasi tidak membuat13company atau menganggap semua sudah lengkap. Currency terpisah, tidak ada konversi FX otomatis.

## Saldo Cut-off

VERIFIED berarti statement approved tepat cut-off dan saldo GL historis lengkap cocok, dengan provenance scan/parse/approval sah. Saldo COA sekarang tidak dipakai sebagai saldo masa lalu. PROVISIONAL menampilkan saldo terakhir dan tanggal buktinya secara terpisah. Checkbox skenario provisional memerlukan permission khusus dan tercatat audit; hasil tetap skenario. MISSING berarti bukti tidak ada/tidak memenuhi; INVALID_MASTER berarti mapping/currency/source bermasalah, termasuk beberapa rekening aktif menunjuk satu bank GL tanpa pembeda. Jangan mengisi0 untuk menutupi bukti hilang. Riwayat di luar batas sync tidak otomatis dianggap lengkap.

## Budget dan rencana AR/AP

1. Pada Budget Mingguan pilih rekening dan Senin minggu target. Input budget penerimaan AR, budget pembayaran AP, minimum cash jika sudah ditetapkan, dan alasan. Nilai tanpa pemisah ribuan, maksimal4desimal; kosong reserve berarti belum diketahui. Budget0 eksplisit sah.
2. Tambahkan invoice dari review AR/AP approved sesuai source/currency/cut-off. Hanya outstanding positif yang terbukti dapat dipilih; Unknown/settled tidak menjadi rencana kas. Tentukan nominal parsial/penuh, tanggal dalam minggu, probabilitas AR0–100%, prioritas. AP selalu100%. Total lintas bank/minggu/versi aktif tidak boleh melebihi outstanding. Masukkan ulang pilihan dari source/cut-off lain melalui filter; server menolak kombinasi salah meskipun form dimanipulasi.
3. Rencana invoice terpisah dari angka budget. Tidak memilih invoice berarti rencana0 yang dikonfirmasi; bukan menyalin nominal budget ke forecast. AR forecast memakai nominal×probabilitas (dibatasi4desimal ke bawah), AP nominal penuh. Rencana hanya salinan FAROS, tidak menulis SAP.
4. Konfirmasi kelengkapan rencana dan Simpan Draft Versi Baru. Native pending menonaktifkan action dan request idempotence mencegah duplikasi.
5. Maker Ajukan Review; supervisor lain Review Bukti; manager ketiga Setujui FAROS. Permission, company grant, version, sumber/capacity diperiksa kembali. Reviewer/pembuat tidak boleh menyetujui pekerjaan sendiri. Kembalikan meminta perubahan; gunakan Salin ke revisi baru untuk perubahan input, jangan mengedit snapshot lama.
6. Revisi approved pertama adalah baseline Budget vs Actual. Versi approved terbaru adalah reforecast. Draft revisi tidak mengganti forecast aktif. Riwayat/alasan/aktor dan seluruh nominal versi terdahulu tetap tersedia; approved tidak dapat ditimpa atau dihapus.

Rencana AR/AP menampilkan invoice, review sumber, tanggal, nominal penuh/probabilitas/prioritas dan nominal forecast. Sumber berubah setelah sync dapat membuat rencana perlu review ulang; buat review source dan revisi baru. Tidak ada asumsi “Bank Matched = invoice lunas”.

## Actual dan Budget vs Actual

Mutasi harus dari statement approved dan full Bank Matching. Di Budget vs Actual, pilih mutasi rekening fokus, klasifikasikan AR/AP/penerimaan lain/pembayaran lain atau fee beserta alasan, lalu jalankan tiga pelaku. Ini klasifikasi cash, bukan pelunasan invoice. Transfer berpasangan dari Bank otomatis dipisahkan dari AR/AP. Koreksi klasifikasi membuat versi baru dengan lineage, bukan update/delete; hanya versi approved terakhir dihitung. Duplikasi kategori yang sama ditolak.

Actual final memerlukan minggu historis selesai, seluruh7hari tercover statement sah, saldo akhir verified dan semua mutasi matched/terklasifikasi. Overlap statement memakai canonical transaction ID, tidak dijumlah dua kali. Minggu berjalan/future dan bukti parsial tetap “Belum tersedia”; subset terklasifikasi dan coverage ditampilkan terpisah. Statement lengkap tanpa transaksi dapat membuktikan actual0. Variance AR=actual−baseline; AP=baseline−actual. AP positif juga dapat berarti pembayaran tertunda, bukan otomatis efisiensi.

## Forecast, minimum cash dan shortfall

Minggu historis memakai net actual lengkap, termasuk fee/transfer. Minggu berjalan/future memakai rencana approved tanpa menambahkan actual parsial lagi. Saldo akhir=saldo awal eligible+AR berbobot−AP+funding eligible masuk−keluar. Berikutnya memakai saldo akhir minggu sebelumnya; jika operand/bukti hilang, nilai berikutnya tetap unknown. Reserve belum ditetapkan membuat free cash/shortfall belum tersedia, bukan0. Free cash=ending−reserve; shortfall=max(reserve−ending,0). Provisional tetap diberi label skenario. Group sum memerlukan semua akun/perusahaan terpilih lengkap dalam satu currency.

## Funding Holding

1. Pilih rekening Holding pengirim, rekening anak perusahaan berbeda, tanggal rencana>=hari ini dalam horizon13minggu, nominal positif dan alasan. Simpan Draft Funding; draft tidak masuk forecast.
2. Lengkapi budget approved/reserve dan cut-off verified kedua bank. Reviewer dan manager ketiga harus memiliki hak kedua company. Approval ditolak jika melebihi shortfall penerima atau kapasitas konservatif Holding: saldo verified−reserve−rencana AP−semua proposal keluar yang belum ditutup. Future AR tidak menjadi uang yang dapat didanai. Dua proses bersamaan tetap diperiksa di server.
3. Approved adalah proposal FAROS, bukan transfer atau kas bank tersedia. Forecast mengurangi pengirim dan menambah penerima satu kali; bila kedua sisi dipilih dalam grup kontribusi internal dieliminasi. Single-company view memerlukan akses peer untuk bukti funding yang dipakai. Jika hak counterpart dicabut, hasil perhitungan ditahan dengan pesan akses terkait; funding tidak diam-diam dianggap0.
4. Proposal hanya dipakai pada basis cut-off dan tanggal yang eligible; expired/rebase tidak diam-diam menjadi kas. Proposal lama yang masih terbuka tetap memakai kapasitas; batalkan sisa secara eksplisit sebelum membuat pengganti agar tidak overcommit.
5. Setelah transfer bank sebenarnya diproses di luar FAROS, import/match kedua mutasi dan setujui pasangan Transfer di Bank. Pada Realisasi/Pembatalan Proposal, pilih proposal, pasangan transfer, nilai parsial/penuh dan alasan. Jalankan tiga pelaku. Tanggal transfer harus setelah basis proposal, arah/account/currency sesuai, kapasitas proposal dan bank pair tidak boleh terpakai dua kali. Link tidak menambah bank allocation atau melunasi AP. Realisasi cash muncul pada tanggal asli, sisa proposal terpisah.
6. Jika dibatalkan, pilih Batalkan sisa proposal, nilai dan alasan; tiga pelaku membekukan pembatalan, tanpa mutasi bank. Riwayat proposal asli tetap utuh. Ini berbeda dari atribusi pembayaran AP/Holding Phase08.

## Laporan dan ekspor

Tab Laporan → Simpan Snapshot Laporan membekukan parameter/member/source/baseline/reforecast/actual coverage/as-of/captured_at/calculationWC09.1. Buka snapshot untuk hasil saat itu; tidak otomatis berubah sesudah resync. Ekspor CSV privat membutuhkan permission export pada setiap anggota termasuk peer yang dipakai. Unknown tetap “Belum tersedia”, formula spreadsheet di-escape. View/save/export/override/action tercatat audit. Snapshot laporan tidak otomatis menjadi laporan keuangan verified atau bukti SAP live.

## Kendala dan langkah pemulihan

403: periksa role serta company can_view/can_approve yang terpisah. Stale/version: muat ulang lalu revisi sumber terbaru. Funding ditolak: lengkapi verified cutoff, reserve/budget, kurangi nominal atau tutup proposal lama secara sah. Missing baseline/history: lengkapi dokumen dan source evidence; jangan bypass status. Data di atas batas100rekening/100plan lines/100statements peraccount/10ktransactions peraccount/50kreport/1000versions atau funding ditolak dan perlu window/scope lebih sempit. Tidak ada production/P95 atau100kapproval throughput claim.

Manual memakai pola grouped workflow dan revisi/monitoring budget yang diinspirasi [dokumentasi resmi Odoo Budgets](https://www.odoo.com/documentation/19.0/applications/finance/accounting/reporting/budget.html), dengan aturan FAROS sendiri. Laravel, auth, preview dan matching engine existing dipertahankan. SAP/Gmail/scanner nyata serta UAT/deployment tetap memerlukan konfigurasi eksternal. Phase10+ tidak dijalankan oleh Phase09.
