> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Panduan terbaru ? Report Center

Mulai dari **sidebar Laporan**, lalu pilih tab laporan. Ikuti [panduan Report Center dan Dynamic Roles](user-manual-report-center-roles.md) untuk akses, filter, snapshot, Excel/PDF/cetak, serta Approval Matrix. Hak granular baru tidak otomatis diberikan ke akun existing. Panduan di bawah khusus laporan legacy Phase10 dan snapshot MGMT10.1; backend dan hak penuh legacy dipertahankan.

## Panduan legacy yang dipertahankan

# Panduan Laporan & Management — Phase10

Gunakan aplikasi FAROS existing dan menu profil ? Laporan Management Operasional untuk laporan legacy. Dashboard contoh lokal tetap tersedia melalui menu Dashboard; label SIMULASI tidak boleh dianggap data SAP. Di Production hanya data operasional berizin yang ditampilkan. Tidak ada data dummy finansial yang ditambahkan ke database lokal pengguna.

## Hak akses

Admin konfigurasi tidak otomatis mempunyai akses laporan atau approval keuangan. Melalui Administrasi existing, tetapkan role finansial/read yang sesuai dan company view grants untuk petugas yang sah. Laporan perlu reports.view serta bank.match.view, bank.statement.view, ar.view, ap.view untuk seluruh perusahaan dipilih. Ekspor perlu reports.export (Manager/Business Control/Management) serta seluruh company rights terkait. Persetujuan laporan tidak membuat user berhak menyetujui pekerjaannya sendiri. Jangan reset akun/password atau memberi Admin approval demi membuka laporan.

## Membaca laporan

1. Buka Dashboard operasional, atau menu profil → Laporan Management Operasional jika mempunyai reports.view.
2. Pilih perusahaan yang memang boleh dilihat (multiple select), Testing/Production, satu currency, tanggal mulai/cut-off. Maksimal366hari; cut-off tidak mendatang menurut kalender Asia/Jakarta, termasuk sebelum07:00pagi; timestamp audit/capture tetapUTC. Isi kode control account AR dan AP yang memang akan dilaporkan. Kosong berarti cakupan belum dipilih, bukan outstanding0.
3. Klik Terapkan Filter. Tombol memuat/disabled selama permintaan; tunggu hasil atau perbaiki pesan error. Tidak ada progress simulasi. Tanggal keuangan berbeda dari waktu pengambilan workflow saat ini.
4. Ringkasan menampilkan saldo bank terbukti, AR/AP outstanding dalam scope dan jumlah perusahaan yang memenuhi seluruh pemeriksaan terpilih. Subset diketahui tidak sama dengan total grup lengkap.
5. Bank: baca VERIFIED/PROVISIONAL/MISSING/INVALID_MASTER, coverage periode, jumlah mutasi belum fully matched, saldo/selisih GL dan mutasi masuk/keluar terbukti. Klik Periksa Bank untuk investigasi di workspace existing. Approval statement atau Bank Matched saja tidak membuktikan AR/AP Settled.
6. AR/AP: baca company/source/CompanyDB/control/review dan outstanding/selisih/unknown. Hanya review approved whole-control terbaru dengan bukti sumber current dan cutoff/currency sama yang eligible. Review per BP tidak dijumlahkan menjadi seluruh control. Setelah resync, review lama dapat menjadi stale: lakukan review baru lewat alur existing, bukan ubah snapshot lama.
7. Exceptions: lengkapi bukti yang ditunjukkan melalui workspace terkait. Laporan tidak membuat koreksi SAP. Perubahan ERP dilakukan di SAP oleh petugas berwenang, lalu baca ulang melalui Service Layer read-only.
8. SLA: threshold jam adalah ambang analisis yang Anda pilih (default48jam), bukan SLA kontrak otomatis. Durasi dari signed creation ke approval atau waktu pengambilan untuk workflow terbuka. Workflow lama yang belum selesai tetap menahan readiness.
9. Closing Readiness: READY_IN_SELECTED_SCOPE hanya berlaku pada rekening aktif dengan currency terpilih dan control AR/AP yang Anda pilih per sumber aktif. Bukan approval closing seluruh perusahaan/statutory. Perlu bukti lengkap/balanced dan tidak ada workflow/exception relevan. Missing/unknown tidak pernah dianggap0atauReady.

## Menyimpan dan mengekspor

Klik Simpan Snapshot untuk menyimpan parameter, identitas/hash bukti, nilai, exception, SLA dan waktu pengambilan. Ini capture laporan, bukan approval finansial. Double-submit/retry dengan request yang sama tidak membuat duplikat; perubahan parameter perlu request baru. Sukses hanya ditampilkan setelah transaksi dan audit tersimpan. Snapshot immutable; jangan menghapus/mengedit tabel untuk koreksi, buat capture baru.

Buka Riwayat Snapshot Laporan → Buka snapshot. Nilai yang telah disimpan tidak dihitung ulang meskipun SAP disinkronisasi lagi. Hak akses sekarang tetap diperiksa untuk semua member/peer terkait; pencabutan akses dapat menutup laporan lama. Ekspor CSV privat hanya muncul bila semua hak reports.export masih valid. File memuat ringkasan company/currency/cutoff/status/bank/AR/AP/exception, UNKNOWN untuk nilai belum tersedia; formula spreadsheet dinetralkan. Tidak ada tautan publik atau email keluar.

## Batas dan pemecahan masalah

- Laporan satu currency, tanpa konversi FX otomatis; subset bank/periode/control wajib diperhatikan. Tidak menjumlahkan ulang transfer Holding sebagai kas atau AP Paid.
- Cut-off yang verified tetap membutuhkan coverage mutasi periode dan matching lengkap untuk arus kas lengkap. Periode lengkap tanpa transaksi benar-benar0; bukti tidak ada tetap Belum tersedia.
- Batas100perusahaan/rekening/sumber,100statement per rekening,1000versi review per modul/sumber dan workflow,10000mutasi total. Jika melampaui batas, kurangi scope/periode, jangan menganggap hasil terpotong sudah lengkap.
- 403: periksa role, underlying module permissions, company grant dan peer terkait melalui Admin existing. Loading gagal: muat ulang setelah memperbaiki konfigurasi. Sumber stale/integritas gagal: periksa audit dan bukti asli; jangan bypass checks.
- SAP Testing belum tersedia; Gmail OAuth consent/scanner/queue/UAT nyata tetap memerlukan konfigurasi eksternal. Screenshot/test memakai kontrak sintetis di schema Testing terpisah, bukan hasil SAP live atau sertifikasi produksi.

Detail [arsitektur/ERD](../reviews/phase-10-architecture.md), [laporan delivery](../reviews/phase-10-delivery.md). Referensi pengalaman [Odoo Reporting resmi](https://www.odoo.com/documentation/19.0/applications/finance/accounting/reporting.html) dipakai untuk filter/drilldown/laporan; identitas FAROS mint tetap dipertahankan.

Catatan scope control: satu permintaan memakai satu kode control AR dan satu kode control AP yang diterapkan ke setiap source terpilih. Jika kode akun antar-company berbeda atau perlu beberapa control, buat laporan terpisah per kelompok/kode; nilai source yang tidak memiliki review control tersebut tetap belum tersedia. Tidak ada pemetaan akun konsolidasi/FX otomatis.
