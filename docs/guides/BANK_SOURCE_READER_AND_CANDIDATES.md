# Pembacaan SAP dan analisis kandidat Bank

Perbaikan12Desember2026. Menu utama: Rekonsiliasi Bank → Matching. Gunakan sumber dan environment yang benar pada pemilih global.

Untuk SMA Production, pilih sumber SMA/Production dan rekening yang sesuai. Mutasi1–10Desember2026 menggunakan snapshot SAP2026 yang mencakup tanggal tersebut. Snapshot2025 tidak mencakup mutasi ini.

Sistem memverifikasi seluruh isi snapshot, lalu mempertahankan jurnal rekening terpilih beserta dokumen pendukung untuk analisis. Tidak perlu mengunggah ulang rekening koran atau mengulangi sinkronisasi2026 yang sudah completed hanya karena snapshot tahunan sebelumnya ditolak pembaca.

- **Belum dianalisis:** transaksi canonical belum mempunyai hasil pencarian. Ini bukan bukti bahwa transaksi tidak ada di SAP.
- **Analisis Kandidat SAP:** mencari kandidat dengan aturan existing, izin dan pemeriksaan sumber terkini. Aksi ini terpisah dari review/approval. Tombol hanya tampil untuk hak pembuatan matching; Production harus aktif pada deployment.
- **queued/running:** tunggu worker rekonsiliasi dan gunakan **Perbarui Status**. Jangan menekan analisis berulang kali untuk run yang masih berjalan. Saat pengiriman, tombol menampilkan status pending dan saat run aktif tombol dinonaktifkan.
- **Matched / READY_FOR_REVIEW:** kandidat exact provisional dengan kapasitas yang dicadangkan, belum alokasi final atau approval keuangan.
- **Perlu Review / AMBIGUOUS:** bandingkan kandidat, tanggal, nominal, kapasitas dan bukti pembayaran. Jangan memilih kandidat semata-mata karena confidence tertinggi.
- **Unmatched setelah analisis:** tidak ada kandidat andal pada jendela pencarian yang terverifikasi; periksa alasan hasil dan cakupan sumber sebelum menyimpulkan dokumen SAP belum ada.

Production tetap menggunakan maker, reviewer dan approver independen. Kebijakan Testing satu akun tidak dipakai untuk melompati aturan Production. FAROS tidak mem-posting dokumen SAP.

Hasil aktual perbaikan SMA/source2, cutoff10Desember: seluruh137transaksi sudah dianalisis,113kandidat exact provisional,12multiple candidates dan12hard-constraint review. Finalisasi tetap menunggu tindakan pengguna yang berwenang.

Worker SAP berbeda dari worker rekonsiliasi. Panel Aktifkan Worker pada menu SAP hanya mengaktifkan worker SAP. Worker rekonsiliasi existing sudah dipulihkan pada task ini; startup berikutnya menggunakan START_FAROS_APP.ps1. Jangan menjalankan server web saja dan menganggap seluruh worker ikut aktif.

Mata uang lokal SMA Production dikonfirmasi pengguna IDR dan dikonfigurasi hanya pada source2. Sistem tetap menolak nominal lokal yang mata uangnya belum terbukti untuk sumber lain. Dokumen Testing/Production tetap terpisah.

Batas: pembacaan pertama masih memverifikasi seluruh34.268record sehingga cold read yang terukur sekitar28–31detik per rekening. Display existing memakai cache terenkripsi/background preparation; ini bukan klaim SLA. Pencarian bukan persetujuan, closing, laporan statutory atau bukti lengkap semua saldo historis.

Panduan teknis, scope, tests, screenshot dan rollback: [BANK_SOURCE_READER_FIX_20261212.md](../reviews/BANK_SOURCE_READER_FIX_20261212.md).
