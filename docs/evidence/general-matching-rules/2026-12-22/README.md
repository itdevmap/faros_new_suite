# Verifikasi Aturan Matching umum

Profil umum berlaku untuk pencarian baru melalui Aturan Matching existing. Tidak ada migrasi. Tidak membuat, memublikasikan, atau menyetujui konfigurasi/keputusan finansial pada data operasional.

| Bukti | Hasil aktual |
|---|---|
| `tests.xml` | 21 tes awal / 92 assertion lulus |
| `regression-before-legacy-pinning.xml` | Regresi awal 97 tes: 12 gagal dan 1 error, seluruhnya fixture yang mengharapkan evaluator naratif lama. Dipertahankan sebagai histori pemeriksaan |
| `regression.xml` | 99 tes / 877 assertion lulus setelah kontrak legacy memilih mode legacy secara eksplisit; assertion dipertahankan |
| `final-general-tests.xml` | Setelah perubahan akhir: 50 tes / 359 assertion lulus, mencakup 27 tes umum dan 23 otomatisasi/workbench |
| `browser.json`, `rules-1440.png`, `rules-390.png` | Native Chrome pada Blade hasil HTTP QA dengan CSS lokal; form tersedia, tanpa overflow, SQLSTATE atau exception JS |
| `read-only-pmi.json` | Mesin umum menemukan satu usulan 1:N berisi dua OP yang menjumlah 504.425; tetap review, tanpa eksekusi matching/approval |

Tes mencakup masuk/keluar, keluarga dokumen arbitrer, subset di antara baris lain, N:M review, ketelitian DECIMAL maksimum, scope sumber/perusahaan/rekening/mata uang, referensi kosong/pendek, batas pencarian, kombinasi bersaing, pasangan tunggal lintas tanggal, rentang tanggal profil, pinning versi, izin draft/publish existing, perubahan kode evaluator, dan kapasitas yang sudah dimiliki kasus manusia. Mode legacy menguji kompatibilitas, bukan membuktikan pola lama dipakai pada profil umum.

Pint lulus pada BankGeneralGrouping dan dua file tes baru. Lint PHP service/config yang berubah lulus. Worker menerima restart graceful. Tidak menjalankan build npm; tidak ada perubahan bundle CSS/JS.

Rerun PHPUnit melalui `scripts/invoke-faros-stabilization-qa.ps1` sesuai panduan pengujian. Untuk UI, set `FAROS_GENERAL_RULES_HTML_DIR` ke `%TEMP%/faros-general-rules-20261222` saat feature test, kemudian jalankan `python scripts/check-general-matching-rules-browser.py`. Browser memakai HTML QA tersanitasi dengan scripts dinonaktifkan; bukan UAT finansial Production atau pengukuran performa matching seluruh perusahaan.
