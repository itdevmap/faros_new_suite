> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- FAROS_V2_VPN_CURRENT -->
Current19November2026: [updated guide](vpn-continuation-guide.md). Earlier evidence and manifests below are historical; VPN/SAP readiness and implementation have advanced.
<!-- /FAROS_V2_VPN_CURRENT -->

# Panduan operasional FAROS V2

Gunakan sumber **SMA Testing** di pemilih sumber global. Semua tab dalam sesi browser yang sama mengikuti pilihan tersebut. Untuk dua sumber berbeda secara bersamaan, gunakan sesi browser terpisah. Halaman lama akan menolak penyimpanan setelah sumber diganti; muat ulang halaman tersebut.

## Impor rekening koran

1. Unggah CSV/XLSX melalui Rekening Koran. Scan, parse, validasi, review, dan approval tetap terpisah.
2. Setelah parse V2 selesai, buka **Inventaris Baris**. Accepted + Rejected + Duplicate + Unresolved harus sama dengan seluruh baris transaksi yang diidentifikasi. Header, konteks dan baris kosong ditampilkan sebagai non-transaksi.
3. Baris dengan tanggal/nominal rusak tetap tersimpan dengan nomor baris asal dan alasan. Perbaiki file sumber lalu unggah ulang; CSV terstruktur tidak dikoreksi diam-diam.
4. File yang gagal total karena encoding/format/header ambigu belum memiliki inventaris lengkap. File asli tetap disimpan. Jangan menyatakan 100% berhasil untuk file tersebut.
5. Batas per file tetap 10.000 transaksi; volume bulanan 15.000 dapat berasal dari beberapa file/rekening. Unggahan harian dan bulanan dapat dipakai pada semua rekening; duplikasi dan overlap tetap diperiksa sebelum canonical import.

## Command Center dan Dashboard

Dashboard operasional membuka monitoring rekonsiliasi. Tab **Kas & Laporan Keuangan** membuka Dashboard keuangan yang sudah ada. Command Center juga berada dalam Rekonsiliasi Bank.

Enam kartu menunjukkan rekening aktif, statement diterima, statement lewat tenggat, transaksi, matched auto/manual, dan transaksi perlu tindakan. Expected/missing hanya dapat dihitung jika kalender kewajiban rekening sudah dikonfigurasi. `NOT_CONFIGURED` atau `PARTIALLY_CONFIGURED` berarti belum diketahui, bukan nol kewajiban.

Filter periode, perusahaan, rekening, status tugas, prioritas dan usia tugas berlaku di server. Grafik/tabel menggunakan transaksi pada periode yang sama. Status matched belum berarti disetujui. Matriks rekening memisahkan cakupan statement, transaksi dan ketersediaan snapshot SAP. Antrean tugas dapat diambil, ditinjau, ditahan, dieskalasi atau dibuka kembali sesuai izin. Hold memblokir penerimaan saran dan kelanjutan kasus sampai reviewer membukanya kembali.

## Smart Matching

1. Buka tab **Matching**, pilih rekening, snapshot dan cut-off. Klik **Cari Kandidat ±7 Hari**. Worker memproses di belakang layar; progres berasal dari baris yang selesai, bukan animasi perkiraan.
2. Pilih transaksi di kiri; periksa dokumen, JE bank leg, referensi, nominal, selisih, hubungan IP/OP dan confidence di tengah.
3. Exact amount residual, referensi kuat, arah/currency/namespace, hubungan dokumen, kapasitas dan cakupan pencarian wajib terpenuhi. Satu kandidat yang memenuhi semuanya menjadi `MATCHED / READY_FOR_REVIEW`, dengan reservasi kapasitas FAROS. Beberapa kandidat exact menjadi `AMBIGUOUS`. Skor tinggi tidak melewati syarat wajib.
4. **Terima Saran ke Draft** membuat kasus FAROS. Lanjutkan submit → review → approve dengan hak dan pemisahan tugas yang berlaku. Tidak ada posting SAP. Mode single actor hanya mengikuti opt-in Testing yang sudah tersedia; Production tetap terpisah.
5. **Tolak Saran / Lepas Cadangan** hanya melepaskan proposal yang belum dimiliki kasus. Bukti lama tetap tersimpan. Proposal yang sudah menjadi kasus harus mengikuti return/review kasus.
6. **Tolak Kasus** tersedia untuk reviewer independen pada kasus submitted/reviewed. Penolakan bersifat terminal; reservasi milik kasus dilepas. Pencarian otomatis tidak membatalkan penolakan. Ajukan draft manual baru setelah alasan penolakan diperiksa. Kasus yang sudah disetujui tidak dapat ditolak kembali.
7. Usulan grup exact reference/sum ditampilkan untuk pemeriksaan manual, maksimal 10 bagian. **Review Grup ke Draft** memeriksa ulang seluruh alokasi. Alokasi manual/grup memakai mesin yang sama dan kapasitas yang sama; tidak dapat mengambil reservasi milik kasus lain.

Confidence merupakan ranking aturan, bukan probabilitas. BP tidak mendapat poin jika sumber bank tidak membuktikannya. Pencarian sangat luas dibatasi; `CANDIDATE_LIMIT_REVIEW` meminta review dan tidak melakukan auto-match. Pencarian terbatas tidak boleh dianggap sebagai semua kandidat SAP telah diperiksa.

Hold tetap berlaku ketika kasus dikembalikan atau ditolak dan saat pencarian diulang. Pelepasan reservasi kasus tidak membuka hold; reviewer harus memilih buka kembali tugas secara eksplisit. Pemilik proposal atau reviewer dapat melepas saran yang belum menjadi kasus setelah snapshot/versi koneksi berubah, selama namespace sumber tetap sama dan tidak ada hold. Ini hanya melepas kapasitas FAROS; saran lama tetap tidak dapat diterima dengan bukti stale. Reviewer tidak memerlukan izin membuat draft untuk menolak saran tersebut.

## Aturan dan kewajiban statement

Link **Aturan & versi confidence** membuka bobot sumber. Admin role membuat draft dengan total 100; publisher yang memiliki izin approve bank dan berbeda dari pembuat mempublikasikannya. Versi berlaku untuk run baru; hasil lama mempertahankan versi awal. Toleransi ±7 hari dan exact unique tetap wajib.

Admin perusahaan dapat mengatur kewajiban harian/bulanan, tanggal efektif, hari wajib dan tenggat WIB dari rekening di Matching. Kebijakan tidak menutup jenis unggahan lain. Kewajiban bulanan memerlukan cakupan seluruh hari wajib bulan tersebut, meskipun filter hanya sebagian bulan. Kalender hari libur hanya berlaku jika secara eksplisit dikonfigurasi; aplikasi tidak menebaknya.

## Individual dan batch

Tindakan individual tetap ada di panel kasus. Untuk beberapa kasus, buka **Proses beberapa kasus** pada riwayat Bank/AR/AP, pilih kasus dan aksi. Maksimal 100 kasus satu modul dan sumber. Batch menggunakan versi yang terlihat saat permintaan dibuat.

Halaman hasil membedakan succeeded/failed/pending setiap kasus. `completed` berarti pemrosesan selesai; sebagian kasus masih bisa gagal. Aksi batch juga mendukung penolakan oleh reviewer. Kasus stale, izin dicabut, bukti berubah, pemisahan tugas, hold dan kapasitas diperiksa sendiri-sendiri. Ulangi kasus yang gagal dari modul setelah bukti/versinya ditinjau ulang. Jangan menyamakan batch approval dengan bukti pelunasan SAP.

## AR/AP, Working Capital dan Funding

Invoice dengan drawn downpayment yang belum terbukti menampilkan exposure/open amount tidak diketahui beserta alasan. DocTotal neto tidak dipakai sebagai gross invoice lalu dikurangi ulang. Dokumen biasa tetap menolak overapplication. Riwayat terpotong, pembayaran setelah cut-off, currency/BP tidak cocok, diskon/withholding/IR yang belum terbukti tetap meminta bukti.

Budget Mingguan, Budget vs Actual, Rencana AR/AP, Forecast, dan Funding Holding mempertahankan alur dan approval yang sudah ada. Reservasi pencocokan tidak dihitung sebagai actual. Rencana maupun funding approved bukan kas tersedia. Cut-off terverifikasi dan snapshot finansial yang selesai tetap diwajibkan. Bukti yang belum ada tetap ditampilkan belum tersedia.

## Worker, gangguan dan pemulihan

Startup lokal menjalankan antrean `bank_matching,reconciliation_batches` secara terpisah dari `intake,parsing`. Periksa `php artisan faros:reconciliation:health`. Job gagal tidak menghapus hasil atau melepaskan kapasitas secara diam-diam.

Jika worker berhenti lebih dari 15 menit, operator dapat menjalankan `faros:reconciliation:recover-stale`; command menolak recovery saat worker aktif. Matching gagal dapat dibuat ulang; proposal lama yang masih mencadangkan kapasitas harus ditinjau/dismiss secara sah. Batch interrupted dapat diantrekan ulang dengan `faros:reconciliation:resume-batch UUID`; hanya item pending dijalankan kembali dan izin/versi diperiksa ulang.

Pengujian teknis sintetis dan screenshot bukan business UAT atau verifikasi SAP langsung. Timeout metadata SAP masih memerlukan koneksi yang berhasil sebelum kontrak uang muka/deposit baru dapat dinyatakan terbukti.

Batas rekomendasi: maksimal 20 kandidat tersimpan per transaksi. Pencarian yang mencapai batas identitas hanya menampilkan sampel terbatas untuk review dan tidak melakukan auto-match. Ringkasan monitoring memakai agregat bertanda tangan dengan waktu verifikasi terlihat; cache tersebut tidak dipakai untuk keputusan finansial. Status awal transaksi lama bukan hasil pencocokan.
