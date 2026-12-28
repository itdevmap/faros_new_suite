# Query latency Bank, AR dan AP - 28 Desember 2026

Scope: mengurangi query berulang pada Matching Bank dan validasi fingerprint AR/AP. Tidak mengubah layout, filter, nominal, aturan pencocokan, relasi, approval, database/schema atau konfigurasi worker. Target 100-200 ms dibedakan antara waktu SQL dan keseluruhan controller/Blade.

## Implementasi

- `MatchingEvidence::event` memakai record audit yang telah dimuat dalam transaksi tampilan konsisten. HMAC, checksum, action dan entity tetap diperiksa pada setiap pemanggilan. Model diklon melalui hidrasi baru sehingga perubahan oleh pemanggil tidak mengubah memo. Tidak ada trust cache lintas request; scope existing membuang memo saat write/rollback/pergantian koneksi. Di luar scope, bukti tetap dibaca fresh.
- `BankMatchingWorkbench` mengambil link urutan kandidat secara batch sebelum memvalidasi masing-masing hasil. Pemeriksaan urutan, jumlah kandidat dan signature tidak dilewati.
- `DocumentWorkspaceDisplay` mengambil lima kelompok hak akses dengan satu `companyScopes` daripada enam query terpisah. `AccessControl`, otorisasi tindakan dan lock mutation tidak diubah.

## Hasil

Semua jalur asli mengembalikan HTTP 200 / READY. Angka berikut median dari tiga pembacaan ulang dengan cache sumber yang sudah tersedia, pada DB remote yang sama. Pengukuran awal setiap halaman, rentang dan outlier disimpan lengkap di JSON; tidak dilakukan flush buffer DB. Ini belum menjamin cold start atau seluruh request selesai 100-200 ms.

| Halaman | Query sebelum / sesudah | SQL sebelum / sesudah | Controller + Blade sebelum / sesudah |
|---|---:|---:|---:|
| bank / Matching | 224 / 207 | 231.97 / 188.41 ms | 515.89 / 479.1 ms |
| bank / Bank-to-GL | 146 / 146 | 174.79 / 154.21 ms | 500.18 / 475.21 ms |
| bank / Selisih & Issue | 52 / 52 | 53.15 / 43.89 ms | 92.77 / 83.8 ms |
| ar / Dashboard AR | 64 / 59 | 54.77 / 45.66 ms | 175.82 / 199.41 ms |
| ap / Dashboard AP | 61 / 56 | 51.3 / 39.51 ms | 173.55 / 166.65 ms |

Matching Bank memiliki satu outlier pembacaan ulang SQL 1114 ms / halaman 1388 ms; dua pembacaan setelahnya SQL 178-188 ms. Controller/Blade Bank tetap sekitar 450-480 ms pada bacaan stabil. AR/AP berada sekitar 161-211 ms untuk halaman, SQL sekitar 39-48 ms. Pembacaan pertama per halaman tetap bisa beberapa detik sampai puluhan detik karena cache DB/proyeksi dingin. Jangan menganggap hasil median sebagai SLA 200 ms.

DB aktif melaporkan InnoDB buffer pool 128 MiB. Ini hanya temuan konfigurasi, bukan bukti tunggal penyebab seluruh keterlambatan. Pengaturan global server DB tidak diubah karena kapasitas host dan aplikasi lain pada server itu belum diaudit. Tidak menambah RAM worker atau memicu matching/analisis.

## Verifikasi

- 52 unit test / 167 assertion lulus tanpa koneksi DB QA. Kasus baru memeriksa autentikasi ulang record yang dipakai ulang, penolakan signature/proof hilang, isolasi model dan invalidasi memo sesudah write.
- PHP lint lulus pada tiga service yang diubah; Pint lulus pada tambahan unit test.
- Perbandingan read-only kelompok hak akses menunjukkan hasil batch setara dengan reader semula.
- Reader snapshot sebelum/sesudah byte-identik; tidak ada pelonggaran pemeriksaan snapshot atau pemicu scan finansial baru.
- Rollback hanya tiga perubahan service dan tambahan test dalam fase ini; pertahankan perubahan FAROS yang sudah ada sebelumnya. Tidak memerlukan rollback schema atau reset histori.

[Angka mentah dan median](../evidence/query-latency/2026-12-28/measurements.json).
