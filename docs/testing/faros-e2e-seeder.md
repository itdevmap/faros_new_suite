# FAROS — End-to-End Testing Seeder

## Ringkasan

Seeder Laravel menghasilkan satu batch siap UAT pada schema E2E FAROS yang sudah tersedia. Dataset memakai sumber SAP sintetis, master hasil CoA discovery, dan satu CSV fisik. Parsing, matching, review dan approval dimulai dari menu FAROS. **IP/OP baru belum punya alur posting operasional**. Payload kanonik, fingerprint, kontrol duplikasi dan respons mock untuk IP/OP diperiksa pada suite fixture yang sudah ada. [Audit rekonsiliasi aktual](../../FAROS_CURRENT_RECONCILIATION_PROCESS_AUDIT.md) · [Fixture posting](../../faros-app/tests/Fixtures/PaymentPosting)

## Audit jalur aktual

| Proses | Route, service dan bukti persisten | Kondisi dan status |
|---|---|---|
| Perusahaan, Bank, Rekening dan SAP source | `/workspace/master-data`, `SecurityAdministration`, `SapRegistry`, `SapAccountDiscovery`, `StatementIntake`. `companies`, `banks`, `bank_accounts` dan `sap_data_sources` di-scope oleh company, source, environment dan CompanyDB. | Master terbentuk melalui role dan grant company yang ada. Sumber synthetic memerlukan metadata dan akun bank dengan CoA internal unik. Satu rekening kedua sengaja tanpa GL. |
| Dokumen Bank dan mutasi | `/workspace/statements`, upload intake, `POST /parsing/imports/{import}/request`, `POST /statements/{statement}/{action}`. `statement_imports`, `statement_parse_runs`, `bank_statements`, `approved_statement_snapshots`, `bank_transactions`. | CSV disimpan dalam karantina dan diperiksa scanner. Parsing hanya dari evidence clean. Maker submit, reviewer review, approver approve. Mutasi kanonik lahir setelah approval statement. |
| SAP GL dan CoA balance | `/workspace/sap`, `SapClient`, `SapSync`, `SapSnapshotBuffer`, `SnapshotEvidence`. `sap_sync_runs`, `sap_snapshots`, `sap_snapshot_rows`. | Fixture melalui read adapter dan proses publikasi yang sama. Periode, daftar object, currency dan jurnal pembuka mendasari Bank-to-GL. Snapshot dan audit sendiri **sudah dipublikasikan sebagai input**. |
| Matching Bank | `/workspace/bank?tab=Matching`, `POST /bank/matching-runs`, `SmartBankMatching` dan `BankReconciliation`. `bank_matching_runs`, `bank_match_results`, `bank_match_candidates` dan alokasi/approval lokal. | Bukti jurnal atau existing IP/OP dibandingkan dengan mutasi. Kandidat menunggu review sesuai confidence dan kapasitas. Nominal, tanggal, referensi dan scope dapat mengalihkan transaksi ke review. |
| Handoff Bank, analisis AR/AP | `POST /bank/handoffs`, `/documents/ar/analysis` dan `/documents/ap/analysis`. `BankDocumentHandoff`, `ArAnalysis`, `ApAnalysis`, `DocumentSettlement`. | Handoff manual hanya jika Bank menyatakan eligible. Analisis menampilkan dokumen, applied amount dan open amount berdasarkan bukti. Down payment drawn atau histori kurang lengkap dapat menghasilkan residual unknown. |
| Draft, review dan approval | Tab Approval AR/AP, `POST /documents/{module}/proposals` dan `POST /documents/{module}/cases/{case}/{action}`. `ArProposals`, `ApProposals`, `ReconciliationWorkflow`, `reconciliation_cases` dan `reconciliation_snapshots`. | Case menyimpan review lokal atau atribusi payment yang memenuhi kapasitas. Link handoff tidak mengonsumsi ulang kas Bank. Approval memberi status lokal. |
| IP/OP dan fingerprint | `PaymentIntentPayload` dan fixture posting di `tests/Fixtures/PaymentPosting`. `faros_payment_intents` dan `faros_payment_attempts` digunakan oleh mock. | Hanya fixture yang mengeksekusi mock. UI approval tetap menampilkan posting belum tersedia. Nomor SAP aktual, payload resmi provider, UDF readback dan sync pascaposting belum tersedia. |
| Otorisasi dan audit | Login, selector sumber, `AccessControl`, `ApplyGlobalSource`, approval policy dan `audit_events`. | Tiga akun batch memakai role existing dan company grant terbatas. Dokumen approved dan bukti provider terlindungi. Dua akun bootstrap seeder dinonaktifkan setelah digunakan. |

[Route aktif](../../faros-app/routes/web.php) · [Daftar data di FAROS](../technical/database.md) · [Audit IP/OP dan status](../../FAROS_CURRENT_RECONCILIATION_PROCESS_AUDIT.md)

## Arsitektur, data dan operasi

Registry `faros_uat_batches` mengikat ID batch, perusahaan, bank, source dan aktor. `faros_uat_cleanup_rows` adalah manifest penghapusan yang berumur satu transaksi. `faros_uat_trigger_backups` menyimpan definisi DELETE trigger asal untuk rollback. Ketiga tabel tersedia di schema `faros_stabilization_e2e_testing` yang sudah terdaftar pada `TestDatabaseGuard`. Satu batch aktif diperbolehkan. Runner membuka loopback dan memakai partisi Testing, penyimpanan dan sesi batch di luar public path, serta antrean synchronous untuk menjalankan kelas job existing. Pipeline publikasi CoA berjalan di seeder. Auto-parse, auto-submit dan auto-matching dinonaktifkan khusus runtime ini agar operator memulai tiap tindakan melalui UI.

| Data awal | Jumlah atau kondisi |
|---|---|
| Company, Bank dan paper identity | 1 company, 1 Bank, 2 rekening. Satu mapped `UAT_BANK`, satu manual tanpa GL. |
| Pengguna | 3 operator aktif, maker, reviewer dan approver. 2 akun internal hanya untuk proses provisioning, nonaktif setelah bootstrap. |
| Dokumen fisik | 1 CSV rekening koran dengan 22 mutasi, opening balance, periode, running balance, closing dan referensi. Upload duplikat menggunakan file CSV yang sama. |
| SAP provider dataset | 1 source, 1 snapshot awal dengan 96 baris object. CoA, jurnal, invoice, payment existing, Credit Memo dan Down Payments untuk kedua arah. Customer dan vendor sintetis direpresentasikan oleh `CardCode`, nama dan jurnal control. |
| Awal proses bisnis | Nol hasil parse, mutasi approved, matching run, reconciliation case atau payment intent/attempt. |
| Dimensi SAP tambahan | Distribution Rule dan Project belum direferensikan oleh kontrak builder kanonik ini. Seeder tidak membuat master yang tidak masuk pipeline. |

### Akses, command dan batas write

Dari root FAROS di PowerShell, gunakan runner yang sudah ada. Perubahan schema diperlukan satu kali pada schema E2E, dengan migrator QA yang terpisah dari akun aplikasi DML.

```powershell
php scripts/migrate-faros-local.php --stabilization-e2e
$env:FAROS_QA_KIND = 'e2e'
$env:FAROS_E2E_UAT = '1'
$php = (Get-Command php).Source
$runner = 'scripts/invoke-faros-stabilization-qa.ps1'

& powershell -NoProfile -ExecutionPolicy Bypass -File $runner $php artisan faros:test-seed create
& powershell -NoProfile -ExecutionPolicy Bypass -File $runner $php artisan faros:test-seed list
& powershell -NoProfile -ExecutionPolicy Bypass -File $runner $php artisan faros:test-seed status --batch=FAROS-E2E-ISI-KODE
& powershell -NoProfile -ExecutionPolicy Bypass -File $runner $php artisan serve
```

Runner menampilkan alamat http://127.0.0.1:8874. Buka file `login-private.json` yang path-nya dicetak saat create. Akun bersifat sintetis dan hanya berlaku pada batch itu. Jangan menyalin isi file tersebut ke laporan. Password diacak untuk tiap batch. Untuk verifikasi scanner lewat runtime yang sama, set `FAROS_CLAMSCAN_BINARY` dan `FAROS_CLAMAV_DATABASE` pada proses runner yang mengarah pada executable dan definisi resmi yang lulus `ScannerHealth`. [Konfigurasi scanner FAROS](../operations/configuration.md) · [Unduhan ClamAV](https://www.clamav.net/downloads)

Provider fixture hanya mengizinkan endpoint exact `https://faros-e2e.invalid:50000/b1s/v2` dan operasi baca yang dikenal, serta session Login/Logout sintetis. Runtime UAT menolak HTTP Laravel yang tidak difake, memakai mailer array, menonaktifkan jadwal Gmail dan mempertahankan larangan write SAP `SapPolicy`. Fixture tidak membawa credential atau URL operasional. [UatRuntime](../../faros-app/app/Services/Uat/UatRuntime.php) · [SapPolicy](../../faros-app/app/Services/Sap/SapPolicy.php#L74)

### Langkah UAT

1. Login sebagai **maker**. Pilih sumber `E2E_…` di header. Buka **Dokumen Bank → Email Inbox** untuk melihat nama CSV yang dimulai kode batch. Di **Spreadsheet Mapping**, pilih dokumen berdasarkan awalan `import_id` dari file login. Jika scan diblokir, baca alasan scanner pada riwayat/intake. Setelah scanner siap, jalankan pemeriksaan ulang dari halaman dokumen pada akun yang berwenang.
2. Jalankan **Parsing**. Lihat hasil mapping dan 22 baris mutasi. Submit melalui **Review & Approval**. Logout lalu login sebagai reviewer untuk review. Login sebagai approver untuk approve. Pilih ulang sumber saat berganti akun. Periksa snapshot dan mutasi approved setelahnya.
3. Login sebagai maker. Buka **Rekonsiliasi Bank → Matching**, pilih rekening mapped dan snapshot UAT, isi cutoff akhir bulan yang tercantum pada file login, lalu jalankan cari kandidat. Periksa skor dan alasan per referensi. Cek **Bank-to-GL** dan **Selisih & Issue** untuk item yang sengaja berbeda. **Terima Saran ke Draft** atau gunakan review manual pada kasus yang memenuhi prasyarat. Jalur finalisasi lokal tetap membutuhkan reviewer dan approver.
4. Buka **Rekonsiliasi AR** dan **Rekonsiliasi AP** pada source dan cutoff yang sama. Jalankan analisis; periksa **Daftar Invoice**, **Matching Workspace**, **Outstanding** dan tab payment. Uji partial, grup dan existing payment melalui link dokumen. Periksa CM/DP pada detail evidence, lalu lihat apakah UI menghitung residual atau menahan karena evidence. Bandingkan invoice closed dengan invoice yang masih open.
5. Untuk mutasi TEST-FAROS-AR-NEW dan TEST-FAROS-AP-NEW, gunakan **Proses Rekon AR/AP** hanya jika workbench menawarkan handoff. Browser versi ini tidak menyediakan action kirim IP/OP baru. Jalankan fixture mock yang didokumentasikan di bagian verifikasi untuk memeriksa canonical payload, hash, duplicate attempt dan hasil MOCK.
6. Sebagai reviewer atau approver, buka **Otorisasi & Audit → Audit Trail** untuk memeriksa audit dalam company grant. Lihat status batch melalui command `status`. Jika perlu mensimulasikan refresh, hentikan server UAT dan jalankan `faros:test-seed refresh --batch=KODE --variant=closed`. Varian `failed` mengembalikan 503 dari provider sintetis. Varian `invalid` memasukkan CoA tanpa kode wajib. Kedua kasus gagal mempertahankan snapshot yang sudah terbit.

### Cleanup dan reset

Hentikan server UAT sebelum tindakan perubahan batch. Runner mengunci schema untuk server, test dan lifecycle. Lock koneksi tambahan mengamankan aksi web dan cleanup. Jalankan dry-run dan periksa jumlah per tabel serta file.

```powershell
& powershell -NoProfile -ExecutionPolicy Bypass -File $runner $php artisan faros:test-seed cleanup --batch=FAROS-E2E-ISI-KODE --dry-run
& powershell -NoProfile -ExecutionPolicy Bypass -File $runner $php artisan faros:test-seed cleanup --batch=FAROS-E2E-ISI-KODE
# Reset dapat dijalankan pada batch yang masih aktif dan menerbitkan ID batch baru.
& powershell -NoProfile -ExecutionPolicy Bypass -File $runner $php artisan faros:test-seed reset --batch=FAROS-E2E-ISI-KODE
```

Cleanup menelusuri kepemilikan dari IDs registry dan foreign keys atau scope company/source. Row lintas company/env menghentikan aksi. Penghapusan database berjalan dalam transaksi. Trigger DELETE pada bukti sintetis di schema E2E hanya menerima manifest primary key untuk batch berstatus cleaning dan koneksi pemegang lock. Trigger UPDATE dan trigger audit append-only tetap berlaku. Audit, registry serta aktor dan perusahaan tombstone nonaktif dipertahankan karena audit memiliki foreign key ke identitas tersebut. Files, session dan cache batch dibersihkan hanya dari direktori private terverifikasi. Jika file cleanup gagal setelah commit, ulangi command untuk menyelesaikan tahap file. Data dan histori operasional berada di luar koneksi ini.

## Skenario manual

Kolom **Hasil aktual** dan **Status** membedakan fixture awal, bukti tes dan pekerjaan yang perlu dilalui operator. Status **UAT** berarti dapat diuji dari UI sesuai prasyarat, bukan hasil yang sudah diamati. Kode referensi tanpa prefiks pada tabel ini menggunakan `TEST-FAROS-` pada file.

| ID | Module | Testing Case | Initial Data | Transaction Reference | Expected Result | Actual Result | Testing Status | Issue / Notes |
|---|---|---|---|---|---|---|---|---|
| B01 | Bank | Exact | Credit bank, jurnal dan IP existing | AR-ONE | Kandidat nominal/ref/tanggal tepat, alokasi perlu approval | Cek suite Bank setelah parse | UAT | Existing payment |
| B02 | Bank | Mutasi tanpa GL | Credit/debit tanpa SAP leg | AR-NONE / AP-NONE | Sisa Bank dan kemungkinan handoff | Input tersedia | UAT | Perlu cek scope Bank |
| B03 | Bank | GL tanpa mutasi | Jurnal kas tambahan | BANK-GL-ONLY | Tampil di sisi SAP yang belum dialokasi | Input tersedia | UAT | Cek Bank-to-GL |
| B04 | Bank | Nominal berbeda | 101.000 bank, 102.000 GL | BANK-AMOUNT | Tidak exact | Input tersedia | UAT | Koreksi manual sesuai kapasitas |
| B05 | Bank | Tanggal berbeda | Tanggal 12 vs 19 | BANK-DATE | Periksa penalti tanggal dan aturan exact | Input tersedia | UAT | Selisih tujuh hari |
| B06 | Bank | Referensi berbeda | Bank/reference beda | BANK-REF-DIFF / SAP-REF-DIFF | Manual review bila bukti pendukung cukup | Input tersedia | UAT | Referensi hard constraint |
| B07 | Bank | Duplikat kandidat | Dua journal dengan ref dan jumlah sama | BANK-DUP | Ambigu, tidak memilih kandidat otomatis | Input tersedia | UAT | Uji pilih satu dengan kapasitas |
| B08 | Bank | Saldo terminal berbeda | GL-only, mismatch dan mutasi tanpa SAP | BANK-GL-ONLY | Selisih closing bank vs GL | Input tersedia | UAT | Cek bukti opening dan cutoff |
| B09 | Bank | Existing OP/IP | Mutasi memakai provider payment existing | AR-ONE / AP-ONE | Existing payment di graph Bank | Input tersedia | UAT | Jangan buat pembayaran baru |
| B10 | Bank | Belum ada payment | Kas belum dibukukan pada snapshot awal | AR-NEW / AP-NEW | Kandidat handoff jika alasan eligible | Input tersedia | UAT | No posting runtime |
| R01 / P01 | AR / AP | 1 mutasi, 1 invoice | Paid valid, 1 invoice | AR-ONE / AP-ONE | Atribusi existing unik | Input tersedia | UAT | Invoice 101 / 501 |
| R02 / P02 | AR / AP | 1 mutasi, beberapa invoice | Satu IP/OP, dua PaymentInvoices | AR-MULTI / AP-MULTI | Dua aplikasi tanpa kas ganda | Input tersedia | UAT | 102+103 / 502+503 |
| R03 / P03 | AR / AP | Beberapa mutasi, 1 invoice | Dua aplikasi parsial ke invoice yang sama | AR-SPLIT1/2 · AP-SPLIT1/2 | Total terikat kapasitas invoice | Input tersedia | UAT | 104 / 504 |
| R04 / P04 | AR / AP | Partial payment | Invoice 313.000/353.000 dengan IP/OP parsial | AR-PARTIAL / AP-PARTIAL | Native residual 170.000/200.000, histori bergantung bukti | Input tersedia | UAT | Cek residual portfolio dan analisis |
| R05 / P05 | AR / AP | Credit Memo | CM 52.000 terkait invoice | AR-CM-6 / AP-CM-6 | CM proven mengurangi sesuai basis, hanya sekali | Input tersedia | UAT | 106 / 506 |
| R06 / P06 | AR / AP | Down Payment | Invoice dengan advance draw | AR-DP-7 / AP-DP-7 | Detail bukti DP atau exception eksposur | Input tersedia | UAT | Pelunasan DP historis penuh belum didukung |
| R07 / P07 | AR / AP | CM + DP | Advance draw dan Credit Memo | AR-CM-8 / AP-DP-8 | Historis tertahan bila drawn complex | Input tersedia | UAT | Tidak memalsukan residual |
| R08 / P08 | AR / AP | Invoice tanpa kandidat | Invoice open tanpa kas terkait | AR-INV-9 / AP-INV-9 | Outstanding dan invoice belum cocok | Input tersedia | UAT | 109 / 509 |
| R09 / P09 | AR / AP | Mutasi tanpa invoice | Mutasi tanpa payment leg atau nominal invoice | AR-NONE / AP-NONE | Tidak ada match yang memenuhi bukti | Input tersedia | UAT | Handoff belum tentu memiliki edge dokumen |
| R10 / P10 | AR / AP | Invoice closed | Invoice awal fully paid | AR-ONE / AP-ONE | Tidak eligible untuk payment baru | Input tersedia | UAT | Tetap ada bukti atribusi existing |
| R11 / P11 | AR / AP | Existing payment | Existing settlement normal | AR-ONE / AP-ONE | Bukti pembayaran berasal snapshot | Input tersedia | UAT | Dedup IP/OP existing |
| R12 / P12 | AR / AP | Beberapa kandidat nilai sama | Dua invoice open BP dan amount sama | AR-NEW / AP-NEW | Finance memeriksa bukti sebelum memilih invoice | Input tersedia | UAT | 110+111 / 510+511 |
| N01 | AR/AP | Nominal melebihi outstanding | Mutasi lebih besar daripada invoice open | AR-OVER / AP-OVER | Proposal/intent menolak kapasitas yang tidak cukup | Input tersedia | UAT | Tidak perlu ubah dokumen awal |
| N02 | AR/AP | BP salah | Pilih invoice dari BP berbeda dan edge existing | BANK-WRONG-BP · AR-MULTI | Scope BP menolak edge yang tidak compatible | Input tersedia | UAT | Bank sendiri tidak memastikan BP hanya dari referensi |
| N03 | Bank / AR/AP | Currency tidak sesuai | Dataset IDR; coba scope currency lain | AR-NEW / AP-NEW | Data IDR tidak menjadi kandidat scope USD | Input tersedia | UAT | Fixture terfokus pada IDR |
| N04 | Bank | Mapping belum ada | Rekening kedua tanpa GL | Rekening **0000 | Perlu mapping sebelum Bank-to-GL | Input tersedia | UAT | Periksa Master Data |
| N05 | Intake | Upload file sama | CSV byte-identik untuk rekening mapped | Nama file batch | Import lama dikembalikan, tanpa duplikat | Asersi HTTP/service pada suite | UAT | Tes via Upload Manual |
| N06 | SAP | Respons source gagal atau tidak valid | Opsi `refresh --variant=failed` atau `--variant=invalid` | Log sync | Failed, snapshot lama dipertahankan | Varian 503 diuji lewat CLI | QA / UAT | Varian field wajib yang hilang tersedia untuk UAT |
| N07 | Bank | Referensi kosong | Satu baris tanpa reference | 110.000 tanggal 12 | Parse boleh melanjutkan. Matching menilai bukti tanpa reference | Input tersedia | UAT | Baris tetap unik karena date/amount |
| N08 | AR/AP | Open → Closed | Fixture refresh menambah payment | AR-NEW / AP-NEW | Invoice 110/510 beralih ke closed | Varian refresh tersedia | UAT | Case contoh pesaing 111/511 tetap open |
| N09 | Bank | Kandidat sudah terpakai | Konfirmasi salah satu kandidat, coba alokasikan kembali | BANK-DUP | Kapasitas sisa dan idempotensi menahan reuse | Input tersedia | UAT | Gunakan workflow draft/approval aktual |
| N10 | IP/OP | Duplikat posting | Existing mock canonical intent | PaymentPostingMockTest | Satu attempt pada fixture dan duplicate conflict | Diuji via fixture | MOCK QA | Belum ada action posting UI |
| N11 | Isolasi | Testing vs data aktual | Schema terpisah dan company grant | Batch code | Akun luar batch ditolak dari UI, data live di DB lain | Diuji melalui suite guard | QA | Tanpa perubahan data operasional |
| N12 | IP/OP | Rejection / timeout | Fixture gateway in-memory | PaymentPostingMockTest | Rejected atau unknown outcome tanpa submit ulang | Diuji via fixture | MOCK QA | Tidak ada jalur write SAP |

## Verifikasi, file dan batasan

- Seeder dan cleanup dijalankan pada MySQL E2E existing. Batch verifikasi menerima satu publish awal, satu refresh sukses dan satu refresh gagal. Status menunjukkan dua snapshot untuk tiga run. Dry-run memetakan 196 baris snapshot sebelum reset. Reset membersihkan batch verifikasi dan membuat batch baru dengan satu snapshot, 96 baris SAP, dua rekening dan satu CSV clean.
- **11 tes dan 153 asersi lulus** pada schema E2E dengan ClamAV 1.4.7 dan signature versi 28207 yang berlaku saat pengujian. Tes memakai file fisik, route HTTP FAROS, scanner asli, parser CSV, maker-submit, review independen, approval, pembuatan 22 mutasi, Bank matching, serta analisis AR dan AP. Assertion juga memeriksa duplicate upload, akses outsider, proteksi DELETE di luar cleanup, larangan write SAP, pemeliharaan audit dan data perusahaan pembanding. Sembilan tes IP/OP memakai gateway MOCK existing. **41 tes dan 565 asersi** untuk Global Source, statement workflow dan Account Discovery juga lulus pada schema QA yang terpisah.
- Browser Chrome pada `http://127.0.0.1:8874` berhasil login sebagai maker batch `FAROS-E2E-E9E2EA55A2`, memilih source testing, membuka CSV siap parse, dan membuka workspace Bank. Batch ini sengaja dibiarkan tanpa parsing, mutasi approved atau matching agar operator dapat memulai sendiri. [Tampilan dokumen bank](../evidence/faros-e2e-seeder/dokumen-bank.png) · [Hasil browser](../evidence/faros-e2e-seeder/browser-qa.json)
- Regresi perhitungan dokumen AR/AP dan down payment lulus **32 tes dan 228 asersi** pada schema QA. Matriks manual di atas tetap membedakan kasus dokumen yang baru tersedia sebagai input dari hasil yang sudah diamati.

[Sumber seeder](../../faros-app/database/seeders/FarosEndToEndTestingSeeder.php) · [Fixture yang dihasilkan](../../faros-app/app/Services/Uat/UatDataset.php) · [Provisioning](../../faros-app/app/Services/Uat/UatBatchSeeder.php) · [Runtime guard](../../faros-app/app/Services/Uat/UatRuntime.php) · [Cleanup](../../faros-app/app/Services/Uat/UatBatchCleanup.php) · [Migrations registry](../../faros-app/database/migrations/2026_12_10_190000_create_faros_uat_batches.php) dan [evidence cleanup](../../faros-app/database/migrations/2026_12_10_190100_allow_owned_uat_evidence_cleanup.php) · [CLI](../../faros-app/routes/console.php) · [Runner E2E](../../scripts/invoke-faros-stabilization-qa.ps1) · [Regresi](../../faros-app/tests/Feature/FarosEndToEndTestingSeederTest.php)

Untuk fase payment berikutnya, approval, payload mapping, provider idempotency, fingerprint readback serta targeted sync perlu kontrak IP/OP resmi dan jalur UI yang diotorisasi. Approval lokal dan mock tetap memiliki statusnya masing-masing.
