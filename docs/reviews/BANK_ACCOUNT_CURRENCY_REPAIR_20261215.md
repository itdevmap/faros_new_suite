# Perbaikan currency berdasarkan Akun Bank & Identitas

15 Desember 2026. Permintaan pengguna mengoreksi acuan currency: gunakan mata uang rekening yang didaftarkan, tidak meminta isian konfigurasi duplikat untuk rekening dengan GL bermata uang tetap yang sudah sesuai. Diagnosis lama MAP pada pagi hari tetap merupakan riwayat perilaku sebelum perbaikan; rekomendasi menambah registry source-local currency untuk kasus fixed GL tersebut digantikan implementasi ini.

## Hasil aktual MAP

Empat run baru selesai pada 14:05:54-14:06:06 WIB, sekitar 20 detik dari permintaan empat rekening. Semua memakai snapshot MAP Production tersimpan `b61078dc-dbaa-4681-a623-96f8b8325132`, cutoff rekening koran 10 Desember 2026, dan engine bank-v2.6. Seluruh 33 mutasi sudah mempunyai hasil evaluasi yang diautentikasi; error_code seluruh run null.

| Rekening | Diproses | Matched sementara | Perlu Review | Unmatched | Belum dianalisis |
|---|---:|---:|---:|---:|---:|
| BCA ******490511 | 7/7 | 4 | 3 | 0 | 0 |
| BCA ******403535 | 4/4 | 2 | 2 | 0 | 0 |
| CIMB ******610300 | 2/2 | 1 | 0 | 1 | 0 |
| PANIN ******070059 | 20/20 | 9 | 11 | 0 | 0 |
| **Total** | **33/33** | **16** | **16** | **1** | **0** |

Perlu Review terdiri dari 11 MULTIPLE_EXACT_CANDIDATES dan lima HARD_CONSTRAINT_REVIEW. Pada kelima kasus hard review, kandidat teratas tidak memenuhi exact_residual_amount: satu BCA akun 12 dan empat PANIN akun 15. Satu CIMB NO_RELIABLE_CANDIDATE tetap Unmatched. Ini hasil analisis yang telah selesai, bukan kegagalan currency atau alasan untuk memaksa pencocokan.

Registry mata uang lokal source 4 tetap null; tidak ada perubahan .env atau konfigurasi sumber. Identitas keempat rekening tetap IDR dan sesuai fixed GL SAP IDR. Hasil di atas diverifikasi kembali melalui BankMatchingWorkbench original dalam database transaction read-only pada 14:06 WIB, bukan sekadar menghitung job antrean atau mengganti teks label.

Tidak ada permintaan financial automation untuk keempat run kandidat ini. Jumlah kasus rekonsiliasi dan final bank allocations MAP tetap 0 sebelum/sesudah pemrosesan ulang. Matched adalah provisional/reservasi, belum approval final. Workflow dan kebijakan otomatis existing tetap berlaku apabila kemudian diminta melalui alur berwenang. Tidak ada SAP HTTP/posting dari helper pemulihan.

## Perubahan sistem

- BankCurrencyBasis membaca currency identitas rekening dan bukti COA SAP yang telah diautentikasi. Jika konfigurasi local currency belum ada, fixed GL dengan currency yang sama cukup untuk basis rekening tersebut; sistem tidak mengisi atau mengasumsikan currency perusahaan/sumber lain.
- BankReconciliation tetap memeriksa keberadaan GL, kesamaan currency dan konflik field COA. FCCurrency kosong pada fixed GL yang sesuai menggunakan Debit/Credit; explicit FCCurrency harus sesuai rekening dan memakai FCDebit/FCCredit. GL multivaluta tanpa bukti basis tetap ditolak. Konfigurasi LC yang diketahui bertentangan dan nominal FC tak nol tanpa label juga tetap ditolak.
- Verified GL line membawa amount_basis=local/foreign. BankCandidateGraph memakai basis yang sama untuk nominal pembayaran. BankAllocationDocuments memakai basis tersebut untuk aplikasi invoice; nominal dokumen standalone mengikuti bukti basis rekening dan tetap tidak menciptakan cash leg.
- SmartBankMatching engine bank-v2.5 -> bank-v2.6 menghasilkan konteks/request baru melalui idempotency original. Riwayat run gagal lama, signed results, approvals dan allocations tidak diubah. Cache tampilan existing mengikat hash consumer yang berubah dan diregenerasi normal.
- Pendaftaran rekening, parser, StatementValidation, permission/source isolation dan workflow approval tidak diganti. Currency file tetap dibandingkan dengan identitas rekening; file berbeda tidak dapat mengubah currency master. AR/AP dan formal historical GL closing bukan scope perubahan.

## Verifikasi dan provenance

Scope, ownership, acceptance dan rollback ditulis sebelum coding di BANK_ACCOUNT_CURRENCY_SCOPE_20261215.md. Preimage sepuluh file existing yang dimiliki disimpan sebelum edit. Lima file runtime dimiliki: BankReconciliation, SmartBankMatching, BankCandidateGraph, BankAllocationDocuments dan BankCurrencyBasis baru; delapan file test dimiliki: BankPhase06, BankCandidateGraphV2, BankAllocationDocuments, BankAccountCurrency, BankAccountCurrencyMatching, BankScopedSourceRead, BankSnapshotCapacity dan BankGlAnalysis. File dirty awal-access recovery dan diagnosis MAP sebelumnya dipertahankan.

Pengujian memakai TestDatabaseGuard/schema faros_phase01_testing, bukan database operasional. **153 kasus unik terbaru / 1.018 assertions lulus, nol kegagalan tersisa; 17 syntax checks dan sembilan pemeriksaan bukti aktual juga lulus.** Penghitungan menggabungkan kasus terbaru per identitas test, bukan menjumlahkan rerun yang tumpang tindih. Rincian terdapat di tests-summary.json serta JUnit XML dalam direktori bukti. Bukti awal yang gagal tidak dihapus:

- Initial 47 kasus/245 assertions lulus sebelum dependency nominal pembayaran/aplikasi ditemukan; angka ini bukan tambahan kasus unik terhadap run berikutnya.
- Delapan pure unit fixture sudah gagal pada implementasi awal: snapshot metadata hilang dan model account nonpersistent melewati lookup partner berbasis database. Error yang sama direproduksi dengan ketiga preimage consumer original di isolated baseline-bootstrap.php. Fixture dilengkapi metadata window dan lookup unit diisolasi; semua assertion original dipertahankan. Real account/partner/source guard tetap diuji pada feature tests.
- Positive integration fixture awal memakai window mulai 31 Oktober untuk mutasi 1 November. Gate original dengan benar menghasilkan SEARCH_WINDOW_INCOMPLETE. Positive fixture diubah menjadi mulai 20 Oktober; gate coverage tidak diubah.
- Final pure unit currency/candidate/document suite: 33 kasus/104 assertions lulus. JUnit berikutnya memverifikasi integrasi, approval, capacity, source/cutoff dan GL terkait; tidak ada full application sweep atau penggantian business UAT.
- Related-flows awal: 97 kasus, 89 lulus/8 gagal. Dua ekspektasi currency lama diganti dengan fixed-GL positive plus unknown-multicurrency negative, tanpa mengisi registry global. Dua assertion tampilan disesuaikan terhadap metadata freshness/class HTML existing. Tiga clone payload fixture diikat kembali ke source_key baru sebelum enkripsi agar benar-benar menguji hash/canonical negative, bukan berhenti pada pointer namespace. Satu fixture ingestion tahunan diuji dengan 512MiB sesuai worker existing; batas projection 32KB dan semua guard tetap berlaku. Delapan retest tersebut lulus/49 assertions; runtime guard tidak diubah untuk menyesuaikan fixture.
- Final positive matching integration dengan window lengkap lulus/21 assertions, termasuk satu unique exact provisional dan pemeriksaan bahwa file USD tidak mengubah identitas rekening IDR. Jumlah assertion initial/retest dan penggantian nama contract test tercatat dalam provenance agregat.
- Preview MAP sebelum pemrosesan ulang berhasil memverifikasi 33 canonical bank rows dan seluruh snapshot pada empat rekening. Terdapat 1.081 GL lines pada window 1 Januari-10 Desember; ini bukan jumlah mutasi rekening koran 1-10 Desember. Semua amount basis local sesuai registered IDR. Preview setelah pemrosesan ulang membaca label final tabel di atas.

Runtime supervisor/worker direload kooperatif melalui command original saat antrean matching/batch kosong. Tidak ada force kill/unlock atau penghapusan job. Empat kandidat diminta melalui SmartBankMatching.refresh original dengan hak existing executor dan namespace MAP Production; tidak ada publisher alternatif atau bypass approval. Worker kembali healthy.

Tidak ada UI/layout/teks produk yang diubah; screenshot visual baru dan penerimaan browser berlogin tidak diklaim. Acuan UI tetap tabel Akun Bank & Identitas yang diberikan pengguna. Label hasil aktual diperiksa melalui pembaca original aplikasi. Canonical UAT checklist tidak diubah.

## Artefak, audit dan rollback

Direktori bukti: docs/evidence/bank-account-currency/2026-12-15. Preview JSON, candidate-request/status, signed proof checks, JUnit dan manifest/checksum disimpan di sana. Engineering audit sistem mengikat manifest final; bukan tanda tangan login pengguna atau approval finansial. Audit permintaan kandidat `34a4515c-9202-43c5-b068-0a6b88930a28` terautentikasi. Reload request audit `ce745f15-2c4e-4847-99aa-29faec59686d` memakai metadata engineering sistem. Run/result/current proofs original tetap dipakai.

Tidak ada migration, tabel, kolom atau hubungan yang berubah; 38 migrations existing. [Arsitektur dan relasi](../architecture/BANK_ACCOUNT_CURRENCY.md), [panduan pengguna](../guides/BANK_ACCOUNT_CURRENCY.md). Rollback hanya owned source hunks menggunakan preimages/owned.patch; jangan restore whole shared files, menghapus run baru, atau membatalkan immutable finance/audit. Jika engine dibalik, rekomendasi mengikuti mekanisme stale/version existing. Ini maintenance menu existing, tidak membuka fase bisnis baru atau meminta approval implementasi berulang.

Keterbatasan: hasil berasal dari bukti snapshot Production tersimpan, bukan pengambilan SAP live baru. Sisa review/Unmatched memerlukan penilaian pasangan/bukti, bukan pengubahan currency atau status secara paksa. Status otomatisasi queued pada riwayat run gagal lama tidak diubah oleh perbaikan currency ini.
