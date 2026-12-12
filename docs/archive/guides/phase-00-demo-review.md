> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Panduan evaluasi lokal Phase 00

Ini panduan prototype sintetis, bukan manual aplikasi Laravel/SAP operasional. Manual masing-masing modul menjelaskan target implementasi; tombol pada demo hanya simulasi, tanpa penyimpanan budget/approval.

1. Periksa apakah demo sudah berjalan di `http://127.0.0.1:8765`. Jika belum, dari root FAROS jalankan `powershell -ExecutionPolicy Bypass -File .\START_FAROS.ps1`. PHP tersedia pada sesi review; Node fallback tidak diuji. Hentikan server yang Anda jalankan dengan Ctrl+C setelah selesai. Server review otomatis sesi ini sudah dihentikan; pemeriksaan akhir menemukan proses demo lain yang dibiarkan berjalan.
2. Tinjau Dashboard, Rekening Koran (termasuk PDF OCR Review), Bank, AR, AP, Working Capital, SAP, Administrasi. Pastikan workspace mint, sidebar forest-green dan tombol utama hijau. Acuan warna `docs/UI_DESIGN_TOKENS.md`; gambar 08/09 acuan visual terbaru, gambar 01–07 hanya layout.
3. Working Capital → Budget Mingguan: bandingkan W46 (9–15 Nov 2026) dan W47 (16–22 Nov 2026). W46 mempunyai actual sintetis, W47–W50 “Belum tersedia”. Jangan mengisi nol agar terlihat lengkap. Budget saat ini tampilan statis, belum editable.
4. Budget vs Actual: W46 budget AR 1,2 miliar, actual 1,0 miliar, variance −200 juta. Budget AP 1,6 miliar, actual 1,4 miliar, variance +200 juta. AP favorable secara rumus belum membuktikan tidak ada pembayaran overdue. Net budget dan actual sama-sama −400 juta.
5. Saldo Cut-off: PMO BCA 5,45 miliar + Mandiri 3 miliar = 8,45 miliar fixture. Company B provisional dan Company C missing tidak menjadi saldo verified atau nol. INVALID_MASTER belum didemokan.
6. Rencana AR dan Rencana AP: lihat dokumen/tanggal rencana W47, masing-masing total 1,2 dan 1,6 miliar. Ini salinan contoh, tanpa pemilihan/persistensi/validasi outstanding sungguhan. Probability AR tersedia di JSON tetapi belum di layar; aturan weighted vs nominal belum diimplementasikan.
7. Forecast W47: 8,45 + 1,2 − 1,6 = 8,05 miliar. Funding Holding 500 juta W48 masih Draft dan tidak ditambahkan ke forecast dasar. Forecast contoh minggu berikutnya 7,70; 7,25; 6,95 miliar. Minimum reserve dan consolidated 13-company eligibility belum diterapkan.
8. Klik Ajukan Approval Budget hanya untuk melihat loader/toast simulasi. Tidak ada approval sebenarnya, snapshot atau audit event tersimpan. Badge Matched/Review pada tabel budget adalah defect yang sudah dicatat; status fixture sebenarnya Approved/Draft/Review.
9. Pada mobile, tabel budget bergeser horizontal dalam container. Cek juga keyboard, label form dan pencarian; review menemukan label file upload hilang serta fokus pencarian hilang setelah satu input. Jangan menganggap accessibility sudah lulus penuh.
10. Tinjau `docs/reviews/PHASE_00_REVIEW_2026-11-16.md`, `docs/evidence/phase-00/2026-11-16/review-results.json` dan 17 screenshot. Catat ID temuan yang harus diperbaiki atau boleh didefer. Persetujuan visual tidak membuktikan integrasi/hasil SAP.

Pemeriksaan ulang struktur: `py scripts/validate_package.py`. Ini memeriksa file, jumlah katalog dan rumus fixture; bukan 150 pengujian engine rekonsiliasi. Uji runtime MySQL, SAP, negative permissions, double count, cutoff dan approval tetap diperlukan pada fase implementasi terkait.

Phase tetap 0 sampai ada penerimaan tertulis. Jangan menjalankan migrasi Laravel referensi, memasukkan kredensial riil, mengambil email, atau menghubungkan SAP dari review ini.
