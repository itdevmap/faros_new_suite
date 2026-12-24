# Pemulihan baca bukti GL setelah relokasi database

Scope: Bank-to-GL, kartu selisih Matching dan ringkasan bank Dashboard. Database aktif berpindah host/port/nama; key proses/cache tetap terisolasi, tetapi bukti immutable lama harus tetap dapat dibaca dari storage yang dipulihkan. Tidak ada matching/analisis ulang, perubahan nominal/approval, migrasi schema atau request SAP untuk verifikasi operasional.

Implementasi: resolver arsip lokal yang menemukan exact run UUID + checksum dari audit terautentikasi, hanya di direktori hash `sap-bank-gl`. Isi proof harus menunjuk arsip dalam direktori aslinya; reader existing tetap memeriksa seluruh namespace, hash snapshot, versi sumber, mata uang, batas tanggal dan checksum arsip. File current yang rusak tetap ditolak dan tidak diganti fallback. Tidak ada perubahan APP_KEY, audit, proof atau archive asli. File statement yang benar-benar hilang hanya dipulihkan dari salinan lokal yang checksum-nya sama.

Acceptance: fixture relokasi berhasil; tamper/current corruption/wrong source/hash/date/permission tetap ditolak; HTTP Bank-to-GL menampilkan data dan Matching menampilkan cakupan aktual tanpa menganggap parsial sebagai lengkap. Hasil server hanya dapat diklaim setelah runtime server diperiksa; CI/CD source tidak mentransfer private storage dengan sendirinya.

Backup: `%TEMP%/faros-gl-relocation-before-d5c33fa851d54aa9b810e054fcd21d2f`. Rollback hanya hunk task dan class/test baru. Pertahankan file finansial asli dan seluruh hasil; pemulihan pembacaan tidak memerlukan rollback database.
