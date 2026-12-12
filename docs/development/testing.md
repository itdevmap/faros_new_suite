# Pengujian, QA, dan UAT

| Bukti | Pemakaian |
|---|---|
| Unit | Kalkulasi, policy dan validasi yang dapat diuji secara mandiri |
| Feature dan mock | Route, role, scoping, evidence, approval dan transaksi Laravel/MySQL. Fake HTTP membuktikan kontrak tertentu |
| Browser QA | Render, navigasi, responsive dan aksi dengan fixture terisolasi |
| UAT bisnis | Provider dan data berizin dengan cakupan dan hasil yang dicatat. Tinjau saldo, approval dan linked evidence pada basis yang sama |

Jalankan hanya pada schema yang diterima [TestDatabaseGuard](../../faros-app/app/Services/TestDatabaseGuard.php). Gunakan [runner stabilisasi](../../scripts/invoke-faros-stabilization-qa.ps1) untuk schema QA yang dikonfigurasi. Jalankan tes terfokus sesuai domain dan negative guard, lalu perluas jika ada dependensi atau kegagalan konkret. Fixture payment menggunakan [autoload-dev](../../faros-app/composer.json) dan [mock provider](../../faros-app/tests/Fixtures/PaymentPosting).

Untuk menjalankan FAROS dari dokumen bank dummy melalui menu yang sama, gunakan [End-to-End Testing Seeder](../testing/faros-e2e-seeder.md) pada schema E2E existing. Panduan tersebut memuat akun, cutoff, referensi, langkah review dan cleanup per batch.

Untuk “checklist pengujian”, baca [JSON canonical](../testing/FAROS_UAT_CHECKLIST.json), [checklist hasil render](../testing/FAROS_UAT_CHECKLIST.md), dan [panduan UAT terdahulu](../archive/guides/faros-uat-end-to-end.md) untuk provenance skenario. Tampilkan revision, status per menu serta kasus gagal atau terblokir. Perbarui hanya ID yang diuji atau dilaporkan secara eksplisit dengan bukti, waktu dan histori, lalu render ulang. Pertahankan perubahan paralel. Gunakan sesi berbeda untuk source scope berbeda.

Sumber [tests](../../faros-app/tests), [PHPUnit](../../faros-app/phpunit.xml), [artefak stabilisasi](../stabilization/verified-cases.csv), [matriks rekonsiliasi terdahulu](../archive/testing/reconciliation-e2e-test-matrix.md).
