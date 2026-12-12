> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Multi Bank Account per Company — audit root cause

17 November 2026 (Asia/Jakarta). **AUDIT_READY_FOR_REVIEW. Tidak ada perubahan runtime oleh audit ini.**

**Pembaruan pengguna:** “pembuatan rekening sudah berhasil”, juga diberikan sebagai jawaban pertanyaan diagnostik. Keluhan pembuatan rekening ditutup berdasarkan konfirmasi pengguna; tidak perlu menunggu pesan error atau melanjutkan pencarian bug create kecuali keluhan berulang. Ini bukan klaim bahwa audit mengubah atau memperbaiki runtime. Status rekening baru di dropdown belum dikonfirmasi. Temuan hak akses/counts di bawah adalah snapshot saat audit, bukan pembacaan konfigurasi terbaru.

Baca [scope/ownership/rollback](multi-bank-account-plan.md), [rancangan minimum dan data dictionary](multi-bank-account-design.md), [regression matrix](multi-bank-account-test-matrix.md). Jawaban pengguna: gagal menambahkan rekening kedua/tidak muncul di dropdown; satu GL tersendiri per rekening; tidak ada sesi lain aktif.

## Kesimpulan yang dapat dibuktikan

1. **Penyebab dropdown upload kosong pada konfigurasi lokal saat audit adalah tidak adanya hak upload.** Kedua pengguna aktif mempunyai hasil kosong dari `AccessControl::companyIds(user, 'bank.statement.upload')`. User1 memiliki hak konfigurasi master/SAP; user2 mempunyai company statement view. Konfigurasi admin atau company view tidak memberikan upload. `IntakeController::page()` menyaring `$uploadAccounts` dengan company upload scope dan `is_active=true`; karena scope kosong, rekening pertama maupun rekening kedua tidak akan menjadi pilihan upload. Ini bukan alasan untuk memberi semua hak atau menghapus filter.
2. **Database dan service register tidak membatasi satu rekening per perusahaan.** Index aktual adalah UNIQUE(company_id, environment, account_hash); account_hash mengikat company/environment/bank_code/account_number. Foreign key company_id bukan UNIQUE tunggal. Tidak ada upsert berdasarkan company_id saja. Tujuh probe audit membuktikan penambahan pertama sampai kelima melalui HTTP dengan global SAP source aktif, GL berbeda, tiga rekening bank sama; semua tersimpan di transaksi Testing. Dropdown operator yang mempunyai hak yang sah berisi kelimanya.
3. **Pembuatan rekening sudah berhasil menurut konfirmasi terbaru pengguna.** Penyebab kejadian gagal sebelumnya tidak diketahui; tidak perlu mengarang root cause atau memperbaiki jalur create yang kini berhasil. Source context409, validation dan duplicate denial adalah jalur existing, bukan bukti penyebab kejadian tersebut. Pertanyaan diagnostik telah terjawab dengan konfirmasi keberhasilan.

Jangan menyatakan masalah ini selesai, menghapus unique index existing, menyalahkan GL berbeda, atau mengganti arsitektur berdasarkan dugaan. Perilaku browser aktual pada kejadian pengguna belum direproduksi. Probe HTTP bukan browser UAT.

## Kondisi database aktual

Schema loopback local/Testing masing-masing17 migration; signed audit chain valid pada pemeriksaan awal. Lokal berisi1company,1SAPsource,1bankaccount aktif Testing,2user aktif. Statement imports, bank transactions, reconciliation cases/snapshots, AR/AP/Holding/cash workflows/reports lokal kosong. Testing berisi history sintetis lama yang dipertahankan; probe menggunakan DatabaseTransactions, bukan migrate:fresh. Kredensial, nomor rekening penuh, source URL, CompanyDB nyata dan PII tidak disalin ke evidence.

Index bank_accounts yang dibaca langsung dari information_schema:

| Index | Unique | Kolom |
|---|---|---|
| PRIMARY | ya | id |
| bank_accounts_company_id_environment_account_hash_unique | ya | company_id, environment, account_hash |
| bank_accounts_sap_data_source_id_foreign | tidak | sap_data_source_id |

## Penelusuran lintas modul

| Area / file | Temuan dan akibat |
|---|---|
| `database/migrations/2026_11_17_000005_create_statement_intake_tables.php` | Company1:Naccount sudah didukung. Nomor rekening berupa text terenkripsi/string; existing identity index benar-benar bukan one-account-per-company. Mailbox mempunyai satu bank_account_id, UNIQUE bank_account_id: satu koneksi per rekening, bukan satu rekening per company. |
| `app/Models/Company.php`, `BankAccount.php` | Belum ada relationship helper company->bankAccounts/account->company; tidak ditemukan hasOne yang membatasi. Query modul menggunakan model langsung. Tambah hasMany/belongsTo untuk kejelasan tanpa mengubah cardinality DB. |
| `app/Services/Intake/StatementIntake.php::account` | Insert baru per identitas; validasi duplikat scoped company/env/hash. Source/GL harus berpasangan, fresh GL read dari SAP, namespace/source/version/permissions di-lock sebelum commit. Belum ada alias/nama, edit, deactivation workflow atau larangan mapping GL sama pada saat save. |
| `app/Http/Controllers/IntakeController.php::page` | Metadata master dan hak dokumen terpisah. Dropdown adalah kumpulan rekening aktif sesuai company upload rights. Ada `limit(100)` sebelum koleksi dropdown diolah; rekening di atas batas dapat hilang diam-diam. `account_id` dan selected source context dapat mempersempit tampilan. Belum ada account-level grants. |
| `resources/views/workspace/operations/statements.blade.php` | Dropdown sudah mempunyai placeholder kosong dan nomor masked; tidak memilih rekening pertama otomatis. Form registrasi berada di Upload Manual; Administrasi belum mempunyai Master Rekening Bank dengan lima tab yang diminta. Label tidak mempunyai alias karena kolom belum ada. |
| `resources/views/workspace/operations/bank-account-form.blade.php`, `public/js/bank-gl.js` | State loading/error/empty menonaktifkan save linked account sampai GL dipilih. Source dan currency harus benar. Belum ada pemulihan input aman/diagnostik menyeluruh untuk failed second-account entry. Jangan log account_number/FormData. |
| `app/Http/Middleware/ApplyGlobalSource.php`, `Services/GlobalSourceContext.php`, `public/js/global-source.js` | Operasional mengikuti company/environment/source; mutation memerlukan revision sumber yang aktif. Conflict atau stale form ditolak409. Tidak ada pembatas jumlah rekening. Harus dipertahankan dan diuji dalam browser; response penolakan revision belum memakai audit event intake.rejected terstruktur. |
| `app/Services/Gmail/GmailFetch.php` | Lampiran di-upload ke rekening pada mailbox connection; pengirim/window/auth email diverifikasi. Tidak ada router akun multi-rekening dari identitas dokumen sebelum assignment intake. Parser berikutnya memeriksa identitas; belum ada antrean manual-review assignment untuk ambiguous account seperti lampiran. Jangan menyebut wrong-account attachment sudah aman disahkan: parsing/approval tetap harus menolak mismatch. |
| `app/Services/Parsing/StatementValidation.php`, `StatementEvidence.php` | Identitas rekening/currency wajib cocok; source/import/statement/account/checksum terikat. Fingerprint memakai account id/environment, bukan company saja. Bukti existing ini harus dipertahankan. Tidak boleh relabel approved statement ke rekening lain dengan UPDATE biasa. |
| `app/Services/Reconciliation/BankReconciliation.php` | Bank transactions dan GL lines dipilih menurut account/source/env/currency. `firstWhere(Code, gl_account)` memilih satu COA yang tepat, bukan rekening pertama perusahaan. Mapping GL berbeda per rekening cocok dengan kebutuhan pengguna. |
| `app/Http/Controllers/BankReconciliationController.php` | Default `$accounts->first()` memilih rekening pertama ketika account_id tidak diisi; list juga dibatasi100. Belum ada mode semua rekening yang eksplisit untuk ringkasan perusahaan. Inactive dihilangkan dari selection; pembacaan arsip harus dipisahkan dari eligibility mutation baru. |
| `app/Services/WorkingCapital/CashEvidence.php` | Menolak master bila rekening aktif lain menggunakan company/source/environment/GL yang sama (`CASH_BANK_GL_MAPPING_AMBIGUOUS`). Ini guard anti-ambiguity yang sesuai konfirmasi satu GL per rekening, bukan root cause untuk lima GL berbeda. Cutoff dihitung per rekening; missing balance tetap null. |
| `app/Services/WorkingCapital/CashReportService.php`, `CashWorkflowService.php` | Kalkulasi menjumlah rekening per currency, tetapi maksimum100accounts per kalkulasi. Budget workflow/baseline existing terikat bank_account_id, bukan satu baseline company mandiri. Requirement budget baseline company perlu perubahan terarah dengan original versions tetap utuh; jangan sekadar menduplikasi baseline ke setiap rekening lalu menjumlahnya. |
| `app/Services/Reporting/ManagementReports.php` | Bank report sudah mempunyai filter account/source dan per-account cutoff; batas100master masih ada. Capture authorization memeriksa perusahaan, belum daftar rekening yang diizinkan. Capture/export lama juga harus direauthorize untuk account-level scope sebelum decrypt setelah grants ditambahkan. |
| `app/Services/AccessControl.php`, security administration/RBAC | Hanya `user_company_access`, belum tabel/scope per rekening. Saat ini finance permission + company scope mengizinkan semua rekening di perusahaan itu. Requirement dua dari lima rekening belum dipenuhi. Company grant tidak boleh dianggap pengganti account grant saat fitur diterapkan. |
| `app/Services/AuditTrailService.php` dan audit callers | Create/master GL validation, import receipt, rejections dan signed approval exist. Belum ada rangkaian per-account edit/nonaktif/grant/correction atau diagnostics semua409. Actor/request/time tersedia; safe-key allowlist harus diperiksa sebelum menambah metadata. |

## Hasil pengujian tahap audit

- `audit-probes-final.xml`:7tests/126assertions PASS; transaksi Testing; SAP HTTP sintetis dan stray requests diblokir.
- `selected-regression.xml`:29tests/385assertions PASS (7probe + SapBankGlTest + GlobalSourceTest). Run ini mencakup probe yang sama; jangan menjumlahkan7dan29.
- PHP syntax dan Pint untuk file test baru PASS. Tidak ada runtime PHP/JS/Blade yang diubah.
- `audit-probes.xml`: percobaan awal7tests/124assertions dengan1FAIL. Penyebabnya assertion jumlah master Admin membaca seluruh scope retained Testing; probe diperbaiki menambahkan company filter sintetis, bukan mengubah product code atau permission. Evidence gagal dipertahankan.
- Tidak menjalankan full application suite atau20 acceptance cases sebagai bukti implementasi baru. Belum ada screenshot UI baru karena tidak ada UI runtime yang diimplementasikan. Bukti browser/screenshot lama tidak diklaim sebagai verifikasi fitur ini.
- Pengamatan hak lokal dan index adalah read-only, bukan simulasi. Test penambahan5rekening bukan hasil SAP aktual.

## File berubah dan dampak

Tahap ini menambah empat dokumen review, satu file test audit, evidence metadata/JUnit/hash, dan entri scope/decision/handover. Rincian nama ada dalam [plan](multi-bank-account-plan.md). Tidak ada migration, perubahan tabel/relationship runtime, role grant, master nyata, SAP request live, posting SAP, perubahan credentials atau deployment. Diagram/data dictionary di desain adalah proposal untuk review, bukan schema yang telah dipasang.

## Gate berikut

Review root cause yang telah terbukti, diagnosis register yang masih terbuka, dan rancangan minimum. Implementasi harus menerima review tertulis sesuai Step11 lampiran dan AGENTS.md. Tahap implementasi harus menuntaskan seluruh matrix, panduan pengguna, screenshots nyata Testing, audit coverage, preservation evidence, dan handover; tidak membuka Phase11/12/Production.
