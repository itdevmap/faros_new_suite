> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Matriks pengujian rekonsiliasi FAROS

## Cakupan otomatis

| Skenario | Bukti |
|---|---|
| Snapshot Bank, AR atau AP dengan waktu tangkap identik, publikasi parsial lebih baru, pilihan eksplisit, currency, cut-off, dan scope | `ReconciliationSnapshotSelectionTest`, `ArPhase07Test`, `DashboardDocumentPortfolioTest` |
| Kandidat dari sisi bank dan dari sisi GL, nominal dan tanggal, transfer, kandidat ambigu, kapasitas, dan pembalikan approved | `BankReconciliationCompletionTest`, `BankCandidateGraphV2Test`, `BankPhase06Test`, `BankMultipleAllocationTest`, `BankTransferPhase06Test`, `BankGlAnalysisTest` |
| Invoice, CM, IR, DP native, kasus unknown, currency, pembayaran parsial dan alokasi ganda | `ArPhase07Test`, `ApPhase08Test`, `ArPortfolioTest`, `ApPortfolioTest`, `DownPaymentEvidenceTest`, `ArWorkspaceV2Test`, `ApWorkspaceV2Test` |
| Mutasi Bank ke AR/AP, isolasi tipe, scope dan satu link aktif | `BankDocumentHandoffTest` |

## Bukti settlement dan batas data

Test DP memeriksa `GrossAmountToDraw` atau `GrossAmountToDrawFC`, besaran paid saat snapshot, cancellation, dan batas kapasitas. `AmountToDraw` bersifat neto dan tidak dipakai sebagai pengganti gross. Angka DP tidak masuk arus kas tambahan. Histori lengkap refund DP, remaining drawable lintas dokumen, IR lengkap, dan realized FX memerlukan kontrak dan bukti tambahan. [SAP DownPaymentsToDraw](https://help.sap.com/doc/089315d8d0f8475a9fc84fb919b501a3/10.0/en-US/SDKhelp/SAPbobsCOM~DownPaymentsToDraw_members.html), [SAP DownPaymentType](https://help.sap.com/doc/089315d8d0f8475a9fc84fb919b501a3/10.0/en-US/SDKhelp/SAPbobsCOM~Enumerations~DownPaymentTypeEnum_EN.html)

## Skenario penerimaan

| # | Skenario | Status dan bukti |
|---:|---|---|
| 1 | Mutasi dengan payment existing | WORKING pada fixture `BankAllocationDocumentsTest` dan `BankCandidateGraphV2Test`. Satu cash leg untuk payment, journal dan invoice terkait |
| 2 | Mutasi tanpa payment | WORKING pada `BankDocumentHandoffTest`, jika pencarian bertanda tangan mencakup semua objek wajib |
| 3 | Kandidat ambigu | WORKING pada `SmartBankMatchingV2Test` dan `BankWorkbenchAutomationTest`, dengan pengalihan ke review |
| 4 | Bank → SAP | WORKING pada `BankCandidateGraphV2Test` dan `BankPhase06Test` |
| 5 | SAP → Bank | WORKING untuk kandidat tersimpan dan route dari GL pada `BankReconciliationCompletionTest`. Paritas pencarian grup PARTIAL |
| 6 | Alokasi ganda dari dua arah | PARTIAL. Kedua UI menuju engine yang sama. `BankMultipleAllocationTest` menguji konsumsi kas ganda, dan `BankReconciliationCompletionTest` menguji identitas kandidat kedua arah |
| 7–8 | Handoff Bank → AR/AP | WORKING pada `BankDocumentHandoffTest` untuk cash direction, scope dan larangan dua kasus aktif |
| 9 | Invoice + CM | WORKING untuk relasi yang terbukti pada `ArPhase07Test` dan `ApPhase08Test` |
| 10 | Invoice + DP | PARTIAL. `DownPaymentEvidenceTest`, `ApPhase08Test` dan portfolio membuktikan gross draw, kasus native tertentu dan fail-closed historis |
| 11–12 | Invoice + CM + DP, dengan atau tanpa cash parsial | PARTIAL. Validasi native dan guard historis diuji. Cakupan end-to-end kombinasi kompleks belum terbukti |
| 13 | Banyak invoice dalam satu payment | WORKING untuk aplikasi sumber existing pada `ArPhase07Test` dan `BankMultipleAllocationTest`. Posting mock multi-invoice belum diverifikasi sebagai satu skenario end-to-end |
| 14 | Banyak payment dalam satu invoice | PARTIAL. `ArPhase07Test` dan `ApPhase08Test` menguji kapasitas aplikasi, deduplikasi, overapplication dan kasus parsial. Belum ada closed loop dari beberapa posting |
| 15 | Payment on account existing | WORKING untuk klasifikasi bukti yang eksplisit pada `BankCandidateGraphV2Test`. Subsequent clearing terbatas pada relasi invoice/IR yang dapat dibuktikan |
| 16 | Percobaan posting konkuren | WORKING pada mock untuk klaim kedua yang terjadi saat klaim pertama aktif di `PaymentPostingMockTest`. Uji dua proses worker posting belum tersedia |
| 17 | Duplikat transaction ID | WORKING untuk identitas yang sama, klaim tunggal dan lookup sebelum submit pada `PaymentPostingMockTest` |
| 18–19 | Timeout sebelum dan sesudah create | WORKING pada mock. `PaymentPostingMockTest` membuktikan outcome unknown, pemulihan lookup, serta satu submit |
| 20 | Respons gagal | WORKING pada mock untuk rejection, dengan attempt dan status persisten |
| 21 | Success dengan verifikasi gagal | WORKING pada mock untuk lookup dengan payload hash yang tidak cocok, yang tetap unknown |
| 22 | Posting SAP sukses dan sync gagal | BLOCKED. Membutuhkan konfirmasi provider dan targeted sync live/sandbox yang sah |
| 23 | Invoice menjadi Closed | PARTIAL. Portfolio dan settlement menangani status snapshot. Transisi akibat posting dan refresh belum tersedia |
| 24 | Payment dibatalkan | PARTIAL. `ArPhase07Test`, `ApPhase08Test` dan graph menguji guard cancellation. Korelasi pembatalan pembayaran FAROS di SAP belum tersedia |
| 25 | Refresh kandidat | WORKING pada `BankWorkbenchAutomationTest` dan `SmartBankMatchingV2Test` untuk publikasi dan recency yang diuji |
| 26 | Reversal approved | WORKING pada `BankReconciliationCompletionTest` untuk approval independen, histori, pelepasan kapasitas dan rematch |
| 27–28 | Posting tanpa izin dan lintas company | WORKING pada mock untuk penolakan sebelum gateway dan sebelum klaim di `PaymentPostingMockTest` |
| 29 | Posting lintas environment | PARTIAL. Guard mock hanya Testing pada QA dan kebijakan SAP write ditolak pada `SapPhase03Test`. Percobaan deployment live lintas environment belum dijalankan |
| 30–31 | Source stale dan approval invalidated | WORKING pada `PaymentPostingMockTest` dengan versi sumber berubah sebelum eksekusi |
| 32 | Tie waktu capture | WORKING pada `ReconciliationSnapshotSelectionTest` untuk AR dan AP |
| 33 | Settlement kartu | WORKING untuk tautan read-only pembayaran kartu exact yang approved pada `BankReconciliationCompletionTest`. Kas tidak dikonsumsi oleh tautan. Settlement parsial/agregat PARTIAL |
| 34 | Payment dari aplikasi lain | PARTIAL. Existing cash leg dapat direkonsiliasi. Atribusi pembuat pembayaran belum dapat dibuktikan tanpa provenance |
| 35 | Fingerprint ditemukan pada SAP | BLOCKED. Lookup mock berfungsi, round trip metadata/UDF SAP belum diotorisasi |
| 36 | Amount atau fingerprint mismatch | WORKING pada mock untuk mismatch identity yang diverifikasi sebagai satu payload. SAP live belum diuji |
| 37 | Rekonsiliasi Bank selesai | WORKING pada `BankPhase06Test` untuk bukti existing dan approval FAROS. Closed loop pasca-posting live BLOCKED |

## Lingkungan dan pemisahan bukti

PHPUnit pada MySQL QA loopback menggunakan fixture sintetis. Unit tests menguji graph, decimal dan proyeksi dokumen. Feature tests mencakup workflow, izin, database dan respons Blade lewat HTTP Laravel. Mock integration menguji fixture SAP read dan simulator IP/OP yang tidak mengirim HTTP. UAT SAP read live dan sandbox write belum dijalankan. Dokumen SAP aktual serta data produksi tidak digunakan untuk eksekusi pengujian.

Chrome headless memuat tiga respons Blade sintetis dari feature test Laravel melalui server aset loopback. Keenam kombinasi halaman dan viewport lulus pemeriksaan CSS, shell, penanda konten dan lebar halaman. Bank menampilkan kandidat mulai dari GL, dan AR/AP menampilkan konteks handoff dalam viewport 390 px dan 1.440 px. Feature test HTTP memverifikasi workflow dan izin.

## Catatan eksekusi QA

| Run | Hasil pada revisi yang diuji |
|---|---|
| Selector awal dan konfirmasi | 144 tes, 978 assertion. Dua gagal pada scope fixture dan stale-source dashboard. Uji ulang terfokus setelah koreksi lulus 15 tes dan 177 assertion |
| Bank | 60 tes, 427 assertion lulus pada uji fase 01 |
| AR/AP dan DP | 107 tes, 728 assertion lulus pada uji fase 02 |
| Handoff awal | 15 tes dan 273 assertion lulus setelah koreksi widget Blade pada retest |
| Mock dan policy SAP | 25 tes dan 303 assertion lulus pada uji fase 04–06 |
| Skenario Bank/kartu | 20 tes dan 307 assertion lulus pada uji fase 07 |
| Gabungan pertama | 299 tes, 2.297 assertion, 10 failure dan 3 error pada saat route workspace dan fixture berubah di working tree |
| Gabungan kedua | 299 tes, 2.338 assertion, 13 failure dan 6 error. Tercatat ekspektasi lama preview/auto-approval, fixture statement, kebutuhan worker pada endpoint dokumen Bank, pembatasan partisi dan dua kasus reservasi Bank |
| Fokus rekonsiliasi sesudah gabungan | 122 tes, 931 assertion, satu failure route pembatalan draft dan tiga error bukti rekening koran pada fixture transfer. Route allowlist diperbaiki dan fixture transfer diuji kembali pada run akhir |
| Uji ulang inti | **50 tes dan 485 assertion lulus.** Cakupan selector, kasus Bank, reversal, pembatalan draft stale, transfer, otomasi hingga review, handoff, dan posting mock |
| Gabungan ketiga | 299 tes, 2.314 assertion, 4 failure dan 10 error. Delapan error simulator muncul saat permission mock dipindahkan ke katalog fixture QA. Retest terkait kemudian meluluskan seluruh skenario simulator dan menyisakan dua kasus kontrol workbench serta dua fixture pada Dokumen Bank dan Working Capital |
| Gabungan akhir | **299 tes dan 2.496 assertion lulus dalam 3 menit 50,209 detik.** 59 unit test dengan 253 assertion, dan 240 feature test dengan 2.243 assertion. Skenario simulator IP/OP lulus di dalam feature suite. Lookup identitas yang sudah ada, pelepasan draft stale, kedua aksi workbench, isolasi partisi dan penolakan GL ganda termasuk dalam putaran akhir |

Perintah migrasi, `migrate:status`, `route:list`, kompilasi semua Blade ke storage QA tersendiri, `php -l` pada file terkait dan Pint terfokus berhasil. Hasil dari putaran berbeda tidak dijumlahkan karena kasus uji saling tumpang tindih.
