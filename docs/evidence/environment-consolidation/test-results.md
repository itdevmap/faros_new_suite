# Hasil verifikasi FAROS, 10 Desember 2026

PHP 8.5.11, PHPUnit 12.5.44 dan MySQL QA loopback port 3306. Hasil terakhir per kasus berjumlah 505 lulus dari 508 kasus unik. Tiga tes proses ClamAV aktual dilewati karena memerlukan opt-in integrasi langsung.

| Eksekusi | Kasus | Assertion | Hasil |
|---|---:|---:|---|
| Fokus UI, SAP dan otorisasi | 75 | 2.436 | Lulus |
| Regresi gabungan | 486 | 5.789 | 481 lulus, 5 gagal pada saat eksekusi |
| Uji ulang tiga kasus dashboard dan parser | 3 | 39 | Lulus |
| Uji ulang penolakan DDL dan bootstrap pertama pada schema stabilisasi QA | 2 | 16 | Lulus |
| Regresi tambahan pada schema stabilisasi QA | 68 | 607 | 64 lulus, 1 gagal pada label tampilan admin, 3 dilewati |
| Uji ulang seluruh kasus Administrasi | 7 | 163 | Lulus |

Pada regresi gabungan, satu hasil mengungkap jalur dashboard monitoring perlu menerima kembali filter cut-off tunggal. Dua pengujian parser masih memeriksa pengecualian sintetis dan respons partisi lama. Dua pemeriksaan keamanan memerlukan schema QA kosong dengan pengguna runtime berhak CRUD dan lulus pada schema stabilisasi. Uji admin menyesuaikan pemeriksaan dengan label MySQL pada tampilan kanonis. Seluruh kasus tersebut lulus pada uji ulang yang tercantum di tabel.

Browser Chrome memeriksa urutan tab, tab default, akses responsif, dan klik Kartu Kredit pada respons Blade dari schema QA. [Hasil browser](browser-results.json).
