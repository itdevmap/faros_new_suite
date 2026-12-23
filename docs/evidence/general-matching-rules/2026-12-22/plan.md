# Aturan Matching umum

Scope: profil versi existing BankMatchingRules dan halaman Aturan Matching, mesin proposal grouping umum, integrasi worker SmartBankMatching, tes dan dokumentasi. Pertahankan perubahan lokal lain. Tidak ada schema baru atau perubahan approval/permission/alokasi final.

Acceptance: bentuk 1:N, N:1 dan N:M dapat diatur melalui draft/publish existing; berlaku untuk kedua arah kas dan seluruh keluarga dokumen tanpa daftar perusahaan, rekening, nama, penerbit kartu atau nominal khusus. Jumlah memakai Decimal, pencarian kombinasi deterministik dan dibatasi anggaran. Batas tercapai, opsi bersaing, atau hubungan yang belum terbukti menghasilkan review. Auto-match grup memerlukan referensi bersama yang terbukti, kapasitas penuh dan tanpa konflik; N:M tetap review karena total tidak menentukan matriks alokasi tunggal. Scope, cut-off, hold, pemisahan tugas dan approval existing dipertahankan.

Kompatibilitas: policy run lama tetap menggunakan evaluator legacy yang terekam. Run baru menyimpan profil grouping umum; publikasi profil tidak menulis ulang histori. Profil global berlaku bila belum ada pengaturan umum khusus sumber. Tidak membuat atau memublikasikan aturan atas nama pengguna.

Verifikasi: unit konfigurasi/mesin, feature worker dan UI, kasus negatif ambiguitas/kapasitas/source/cutoff, regresi legacy terlabel, browser pada HTML QA terisolasi, lint/Pint file milik perubahan. Rollback: delta code/config/view, mempertahankan pembacaan hasil dan run versi lama; tidak ada rollback data finansial.
