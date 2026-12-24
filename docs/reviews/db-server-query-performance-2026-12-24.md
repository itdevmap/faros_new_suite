# Optimasi query dan render dengan DB server - 24 Desember 2026

Status: implementasi query dan render terukur; bukan jaminan seluruh akses pertama selesai dalam satu detik.

## Cakupan dan metode

Mengukur koneksi database yang dikonfigurasi, SQL, controller dan render Blade untuk Dashboard, Dokumen Bank, Matching, Bank-to-GL, Temuan, AR dan AP. Server yang terdeteksi adalah MariaDB 13.0.2; aplikasi berjalan dengan PHP 8.5.12 x64, production dan debug nonaktif. SELECT sederhana yang sudah hangat sekitar 0,62-0,93 ms; hambatan terbesar berasal dari bentuk query dan pembacaan histori.

Profil halaman memakai scope pengguna aktif yang mempunyai seluruh izin modul tersebut. Setiap sampel menggunakan transaksi DB READ ONLY dan selalu rollback. Panggilan HTTP eksternal dicegah, antrean dibuat fake, audit append serta launcher worker dinonaktifkan hanya dalam proses diagnostik. Cache presentasi dan kompilasi Blade diagnostik berada di direktori sementara terpisah. Ini bukan benchmark HTTP lengkap: bootstrap, middleware autentikasi/sesi, transfer jaringan ke browser, CSS/JS dan paint browser tidak termasuk. Tidak ada perubahan saldo, alokasi, approval, snapshot operasional atau status SAP.

Setiap halaman diukur dua kali: kunjungan pertama dengan cache presentasi/Blade diagnostik kosong, lalu kunjungan hangat. Data server tetap dapat berubah oleh pengguna lain dan waktu dipengaruhi beban/I/O; angka berikut adalah sampel, bukan p95 maupun SLA. Ukuran HTML hangat sebelum/sesudah sama pada kedelapan halaman; kesamaan hasil data dibuktikan terpisah oleh perbandingan query dan tes.

## Perubahan

1. `BoundedEvidenceQuery` menempatkan filter run/result di dalam kedua cabang UNION, sebelum materialisasi logical records. Join origin/context tetap memeriksa namespace, versi sumber, mata uang atau rekening sesuai view asal. Legacy rows tetap didukung.
2. `DocumentResultBuilder` memilih bentuk query tersebut hanya ketika ada pembatas parent yang pasti diperlukan. Root OR, kondisi yang tidak dikenali, subquery parent atau daftar berlebihan memakai jalur semula. Builder diperiksa ulang setelah dipakai; menambahkan OR sesudah count/get tidak meninggalkan pembatas lama.
3. Digest metadata dashboard memilih identitas, run, family dan source_key saja. Proyeksi kecil dari indeks identitas fisik yang sudah ada menghindari pembacaan acak halaman payload terenkripsi. Hint indeks diterapkan pada tabel fisik, bukan logical view. Jalur metadata ini membaca indeks identitas; biayanya masih bertambah mengikuti histori.
4. Pemeriksaan workflow audit memisahkan lingkup perusahaan dan entity ke UNION DISTINCT atas sequence unik. Indeks audit existing dipakai untuk pembacaan yang mencakup kolom filter. Bukti yang memenuhi beberapa lingkup tetap dihitung sekali. Jalur ini hanya dipakai pada schema dengan kontrak append-only audit; schema lama tetap memakai digest lengkap. Verifikasi bukti keuangan tetap dilakukan pembaca asli.
5. Izin menu dibaca dalam dua query untuk semua permission terkait. Hasil hanya dipakai untuk presentasi navigasi, tidak disimpan antar-request. Command authorization, lock dan pemeriksaan pencabutan hak tetap membaca keadaan saat ini.
6. Metadata kolom untuk bounded query dibatasi pada lifecycle request/job dan dibersihkan saat DDL terdeteksi. Tidak menambah migrasi atau indeks, tidak menambah dependensi, dan tidak menaruh data keuangan di cache Chrome.
7. `php artisan view:cache` dijalankan pada checkout aplikasi ini untuk menyiapkan Blade. Hasilnya sukses. Proses deployment berikutnya perlu menjalankan ulang kompilasi setelah template diperbarui.

## Sampel halaman hangat

| Halaman | Sebelum | Sesudah | Query sebelum / sesudah | Fase sampel sesudah |
|---|---:|---:|---:|---|
| Dashboard | 5.592,88 ms | 452,41 ms | 99 / 90 | ready |
| Dokumen - Inbox | 116,91 ms | 148,75 ms | 69 / 59 | ready |
| Dokumen - Review & Approval | 89,18 ms | 84,95 ms | 60 / 50 | ready |
| Bank - Matching | 1.074,22 ms | 422,78 ms | 200 / 190 | preparing |
| Bank-to-GL | 147,87 ms | 154,83 ms | 77 / 67 | preparing |
| Temuan | 525,79 ms | 100,04 ms | 60 / 50 | ready |
| Dashboard AR | 257,35 ms | 198,79 ms | 62 / 52 | ready |
| Dashboard AP | 184,65 ms | 158,48 ms | 62 / 52 | ready |

Dashboard turun sekitar 91,9% pada sampel hangat ini. Inbox dan Bank-to-GL tidak menunjukkan penurunan waktu pada sampel ini walaupun query berkurang. Matching dan Bank-to-GL masih mempunyai komponen persiapan bukti; waktunya tidak membuktikan seluruh proses/hasil sudah siap. Tahap rendering tidak menggantikan pekerjaan matching/sync/analisis.

Pembacaan pertama dengan cache presentasi dan Blade diagnostik kosong masih dapat memerlukan beberapa detik: Dashboard sekitar 19,55 detik, Matching 5,77 detik, Temuan 5,53 detik, AR 3,38 detik, AP 1,52 detik pada pengukuran terakhir. Kompilasi produksi sudah disiapkan sesudah sampel ini, tetapi dampaknya terhadap first-hit HTTP penuh belum diukur. Jangan menyatakan seluruh kondisi sudah memenuhi batas 1 detik. Verifikasi snapshot dingin dan pembacaan payload besar masih menjadi biaya yang nyata.

## Verifikasi

Perbandingan SELECT langsung pada server memakai empat run terbaru per modul, tanpa mengekspor identitas atau isi dokumen. Seluruh 2.369 baris AR dan 551 baris AP menghasilkan metadata identik pada tiga pengulangan masing-masing. Transaksi tetap READ ONLY. Tes fixture memeriksa kesamaan seluruh fakta, count/sum, metadata tanpa payload, OR sesudah reuse builder, parent kosong/kontradiktif, namespace asing, izin global/company serta pencabutan grant. Tes audit membandingkan himpunan sequence dan COUNT/MAX, termasuk scope yang bertumpang tindih dan aksi yang dikecualikan.

Hasil akhir: **123 tes regresi lulus, 1.377 assertions**, 4 menit 7,924 detik pada schema QA terisolasi. [XML regresi](../evidence/db-server-performance/2026-12-24/regression-tests.xml) mencakup shared records, navigasi, akses, matching biasa/grup, temuan dan dashboard. Pint lulus pada sembilan file yang diformat; lint sepuluh file PHP lulus. `git diff --check` tidak menemukan error whitespace. Tidak menjalankan browser UAT/SAP live. Tidak ada konfigurasi PHPStan atau pipeline npm pada aplikasi yang diperiksa; aset frontend tidak berubah dalam delta ini. Dua ekspektasi tes lama disesuaikan dengan shared publication seals: pemeriksaan fallback menerima pembacaan melalui membership, dan percobaan menyisipkan baris ke publikasi tersegel harus ditolak, bukan berhasil mengubah versi.

Evidence: [scope dan rollback](../evidence/db-server-performance/2026-12-24/scope.json), [koneksi](../evidence/db-server-performance/2026-12-24/connection-before.json), [sebelum](../evidence/db-server-performance/2026-12-24/before.json), [sesudah](../evidence/db-server-performance/2026-12-24/after.json), [rencana SQL awal](../evidence/db-server-performance/2026-12-24/explain.json), [paritas data dan rencana SQL metadata](../evidence/db-server-performance/2026-12-24/query-parity.json).

## Operasi dan batas lanjutan

Gunakan metrik request existing `Server-Timing`, `X-Faros-View-Budget-Ms` dan log `view_over_budget` untuk mengukur traffic nyata, membedakan preparing/ready serta cache dingin/hangat. Evaluasi p95 per modul/periode dan ukuran snapshot, bukan satu angka dari halaman kosong. PHP web sebaiknya memakai runtime x64 dan OPcache pada web server produksi yang sesuai; perubahan konfigurasi PHP/web server tidak dilakukan dalam pekerjaan ini.

Tidak melakukan `OPTIMIZE TABLE`, purge histori, perubahan buffer pool, pelebaran hak DB, persistent PDO atau perubahan storage tanpa ukuran beban dan rencana operasi. Untuk first-hit besar, tindak lanjut yang diperlukan adalah read model ringkasan/payload-size yang diterbitkan bersama evidence serta persiapan display setelah publikasi, dengan pengujian freshness dan batas memori. Ini belum diimplementasikan oleh delta query ini.

Rollback mengembalikan hanya file milik delta pada scope.json dari backup sebelum edit. Karena tidak ada perubahan schema atau data bisnis, tidak menjalankan rollback migrasi ataupun menghapus histori. Pekerjaan dirty sebelumnya tentang workerless display, aset dan fingerprint source dipertahankan.
