# Waktu muat view FAROS ? 19 Desember 2026

Target per view adalah 1.000 ms. Pengukuran Chrome memakai satu akun dan dataset sintetis di MySQL Testing dengan Blade yang sudah dikompilasi. Kolom Server mencatat durasi dari middleware hingga respons HTML siap dikirim. TTFB mengukur waktu hingga byte pertama sampai di browser. Tampil mengukur first contentful paint. Kolom Bukti menunjukkan apakah HTML masih meminta persiapan data.

| View | Server (ms) | TTFB (ms) | Tampil (ms) | Bukti |
| --- | ---: | ---: | ---: | --- |
| Dashboard | 1065 | 1216 | 1372 | Diproses |
| Konsolidasi Saldo Bank | 1643 | 1732 | 1932 | Diproses |
| Dokumen Bank ? Inbox Masuk | 184 | 315 | 392 | Halaman siap |
| Dokumen Bank ? Review & Approval | 118 | 186 | 264 | Halaman siap |
| Dokumen Bank ? Riwayat | 192 | 266 | 380 | Halaman siap |
| Dokumen Bank ? Kartu Kredit | 210 | 280 | 420 | Halaman siap |
| Dokumen Bank ? Upload Manual | 171 | 245 | 412 | Halaman siap |
| Dokumen Bank ? PDF OCR Review | 355 | 535 | 932 | Halaman siap |
| Dokumen Bank ? Spreadsheet Mapping | 254 | 328 | 412 | Halaman siap |
| Rekonsiliasi Bank ? Matching | 508 | 598 | 788 | Diproses |
| Rekonsiliasi Bank ? Bank-to-GL | 231 | 356 | 488 | Diproses |
| Rekonsiliasi Bank ? Temuan | 309 | 395 | 496 | Diproses |
| Rekonsiliasi Bank ? Laporan | 150 | 229 | 320 | Halaman siap |
| Rekonsiliasi AR ? Dashboard AR | 330 | 392 | 716 | Halaman siap |
| Rekonsiliasi AR ? Daftar Invoice | 193 | 321 | 480 | Halaman siap |
| Rekonsiliasi AR ? Incoming Payments | 176 | 230 | 328 | Halaman siap |
| Rekonsiliasi AR ? Matching Workspace | 178 | 222 | 340 | Halaman siap |
| Rekonsiliasi AR ? Outstanding AR | 268 | 324 | 480 | Halaman siap |
| Rekonsiliasi AR ? AR Aging | 198 | 298 | 448 | Halaman siap |
| Rekonsiliasi AR ? Exception & Review | 176 | 280 | 352 | Halaman siap |
| Rekonsiliasi AR ? Approval | 182 | 234 | 320 | Halaman siap |
| Rekonsiliasi AR ? Laporan AR | 188 | 240 | 344 | Halaman siap |
| Rekonsiliasi AP ? Dashboard AP | 276 | 351 | 476 | Halaman siap |
| Rekonsiliasi AP ? Daftar Invoice | 192 | 303 | 388 | Halaman siap |
| Rekonsiliasi AP ? Outgoing Payments | 239 | 299 | 400 | Halaman siap |
| Rekonsiliasi AP ? Matching Workspace | 174 | 234 | 404 | Halaman siap |
| Rekonsiliasi AP ? Outstanding AP | 254 | 353 | 468 | Halaman siap |
| Rekonsiliasi AP ? AP Aging | 210 | 319 | 672 | Halaman siap |
| Rekonsiliasi AP ? Exception & Review | 162 | 231 | 328 | Halaman siap |
| Rekonsiliasi AP ? Approval | 162 | 210 | 320 | Halaman siap |
| Rekonsiliasi AP ? Laporan AP | 212 | 294 | 392 | Halaman siap |
| Rekonsiliasi AP ? Pembayaran Holding | 155 | 259 | 368 | Halaman siap |

30 dari 32 view mulai tampil dalam 1 detik pada satu putaran uji. Hasil ini mengikuti data dan beban saat uji. Data bank yang masih diproses bisa selesai setelah tampilan awal muncul.

## Pengukuran ulang Dashboard

| View | Server (ms) | Tampil (ms) | Bukti |
| --- | ---: | ---: | --- |
| Dashboard | 2036 | 2248 | Diproses |
| Konsolidasi Saldo Bank | 2530 | 2764 | Diproses |

Konsolidasi memakai satu pembacaan metadata kolom MySQL untuk menghitung versi bukti. Sampel pengujian mengurangi query dari 168 menjadi 132. Kedua Dashboard masih melewati target satu detik dan angka hasil ulang dipengaruhi beban host.

## Log Production 18?19 Desember

Sampel berasal dari GET HTTP 200 berlabel Production. Log ini sudah ada sebelum pengukuran per tab ditambahkan. Durasi mencakup respons siap dan respons yang masih menunggu bukti.

| Modul | Sampel | Median (ms) | P95 (ms) | Terlama (ms) | Di atas 1.000 ms |
| --- | ---: | ---: | ---: | ---: | ---: |
| Dashboard | 35 | 1695 | 10031 | 13518 | 86% |
| Konsolidasi Saldo Bank | 11 | 532 | 3137 | 3137 | 27% |
| Dokumen Bank | 172 | 496 | 4158 | 13075 | 26% |
| Rekonsiliasi Bank | 355 | 578 | 4637 | 27917 | 23% |
| Rekonsiliasi AR | 66 | 781 | 4914 | 8687 | 39% |
| Rekonsiliasi AP | 50 | 443 | 2088 | 6022 | 18% |

Notifikasi melewati satu detik diuji menggunakan respons yang sengaja diperlambat. Browser tetap memasang halaman saat respons lengkap diterima.
