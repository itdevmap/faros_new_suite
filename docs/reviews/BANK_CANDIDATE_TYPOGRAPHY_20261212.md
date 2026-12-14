# Teks informasi kandidat Bank — 12 Desember 2026

## Scope sebelum coding

Permintaan user: perbesar dan beri warna merah pada tanggal/nominal, JE, serta jenis/nama/kode mitra dalam kartu rekomendasi kandidat SAP Rekonsiliasi Bank. Berlaku untuk seluruh kandidat vendor/customer pada workbench. Ownership runtime: `faros-app/resources/views/workspace/pages/bank-workbench.blade.php` dan `faros-app/public/css/bank-workbench.css`. Pertahankan dirty changes sebelumnya; simpan preimage kedua file sebelum perubahan.

Acceptance: ketiga baris menjadi 14px, semibold, merah gelap #b42332; judul dokumen, skor/status, penjelasan dan kontrol tetap memakai gaya existing. Nama panjang membungkus tanpa overflow desktop/mobile. Uji browser terisolasi Testing untuk kandidat customer/vendor, computed styles, responsivitas, serta tidak adanya error JavaScript. Tidak ada perubahan service, matching, source, permission, approval, atau data SAP. Menu terdampak langsung: Bank > Matching > Rekomendasi Kandidat SAP; AR/AP hanya label pihak di kartu Bank, tidak ada perubahan menu AR/AP. Tidak perlu sweep aplikasi.

Rollback: reverse hanya class dua baris metadata dan aturan CSS khusus task ini setelah memeriksa perubahan bersama terbaru; jangan restore seluruh Blade yang sudah dirty. Preimage dan delta task disimpan di `docs/evidence/bank-candidate-typography/2026-12-12/`. Tidak ada migrasi/tabel/relasi baru; 33 migrasi existing Ran diperiksa sebelum coding. Relasi display tetap: kandidat SAP -> metadata dokumen + label business partner -> kartu workbench. Tidak membuka fase/gate baru. Audit perubahan melalui review, delta, hashes dan handover; tidak ada mutasi bisnis yang memerlukan audit finansial.

## Verifikasi dan panduan

Selesai: dua class metadata pada Blade dan satu aturan CSS scoped ke metadata serta label BP. Ukuran 14px, weight600, #b42332. Kontras 6,51:1 pada putih dan 6,05:1 pada latar kandidat mint. Runtime hanya dua file tersebut; helper QA dan dokumentasi terpisah. Tidak ada perubahan tabel, ERD/data dictionary, service atau logika finansial.

18 pemeriksaan browser synthetic Testing PASS pada run terakhir: ketiga baris customer/vendor 14px/merah/600, wrap, judul tetap11px, penjelasan tetap kecil/muted (computed10px/#607765), desktop1672 dan mobile390 tanpa overflow, tidak ada JS exception dan tidak menambah final case/allocation. Semua QA identity retired, browser/server milik QA berhenti. Screenshot desktop/mobile diperiksa visual. `git diff --check` untuk dua runtime file PASS. Tidak menjalankan suite backend/modul lain karena perubahan terbatas presentasi. Ini bukan business UAT atau verifikasi SAP live.

Provenance: attempt1 membaca style saat stylesheet masih dimuat setelah auto refresh; helper kini menunggu stylesheet terpasang. Attempt2/3 salah mengasumsikan penjelasan9px; style operations existing menetapkan10px. Runtime tidak diubah selama koreksi helper. Semua failure result/screenshot/log dipertahankan dengan prefix attempt1/2/3; run terakhir terpisah. Jangan menjumlahkan attempt sebagai pengujian unik.

Panduan: buka Rekonsiliasi Bank > Matching lalu Ctrl+F5. Tiga baris informasi kandidat tampil lebih besar dan merah; tetap gunakan skor dan penjelasan bukti existing untuk review. [Panduan pengguna](../guides/BANK_CANDIDATE_TYPOGRAPHY.md).

Bukti dan audit perubahan: [hasil browser](../evidence/bank-candidate-typography/2026-12-12/browser/results.json), [desktop](../evidence/bank-candidate-typography/2026-12-12/browser/vendor-desktop.png), [mobile](../evidence/bank-candidate-typography/2026-12-12/browser/vendor-mobile.png), [delta task](../evidence/bank-candidate-typography/2026-12-12/owned.patch), preimages dan runtime hashes di folder yang sama. Tidak ada mutasi bisnis Production atau permintaan SAP; audit finansial tidak diperlukan untuk CSS. Limitasi: actual SMA tidak dibuka dalam sesi browser QA ini; screenshot menggunakan fixture customer/vendor Testing. Tidak ada approval gate/fase baru.
