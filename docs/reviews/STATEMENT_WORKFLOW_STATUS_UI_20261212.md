# Informasi review dan approval rekening koran — 12 Desember 2026

Scope sebelum coding: pengguna meminta status sudah/belum review dan approval untuk rekonsiliasi mudah terlihat setelah pertanyaan import6f42fb5c yang ternyata sudah approved. Menu berubah: Rekening Koran → Riwayat dan PDF OCR Review/Spreadsheet Mapping/Review & Approval. Dependensi langsung: status dokumen, approval/snapshot/audit existing, izin perusahaan/sumber, pemisahan tugas. Tidak mengubah proses finansial, parsing, nilai, approval, worker, SAP atau status Matching.

Ownership: service presentasi baru StatementWorkflowView; IntakeController.php hanya menyiapkan data tampilan batch; partial baru workflow-status (detail/compact); owned hunks import-scan-history.blade.php, statement-review.blade.php dan operations-v3.css. Preserve seluruh dirty parsing/intake/SAP/role-edit/START_FAROS_APP.ps1, khususnya preimage berisi perubahan sesi lain. Tambah focused tests/helper/browser/manual/evidence; shared logs append saja.

Visual review memperluas ownership ke satu KPI pada canonical pages/statements.blade.php: Riwayat sebelumnya masih menampilkan Statement Approved/Belum dipilih meskipun halaman memuat dokumen approved. Gunakan jumlah persetujuan pada halaman yang sama, atau status dokumen terpilih. Preimage terbaru disimpan sebelum edit; seluruh perubahan parsing/intake lain tetap dipertahankan. Sel tabel Riwayat disejajarkan ke atas agar status langsung terlihat tanpa ruang kosong akibat kolom parsing panjang.

Acceptance: label berbeda untuk belum diproses, draft/belum diajukan, submitted/menunggu review, reviewed/menunggu approval, approved/disetujui untuk rekonsiliasi, changes_requested/perbaikan dan superseded/arsip. Detail menampilkan tahap, pelaksana, waktuWIB, versi, langkah berikutnya dan alasan izin/pemisahan tugas; approved tidak menawarkan approval ulang. Riwayat menampilkan status per dokumen serta ringkasan halaman dengan cakupan jelas. Status selesai harus sesuai approval event terautentikasi dan approved snapshot namespace/version; jangan mengubah flag menjadi bukti. Nilai/validasi sumber/hasil rekonsiliasi tetap terpisah. Mint tokens, accessible status labels, desktop/mobile tanpa page overflow, tabel boleh scroll internal; refresh status melalui reload native existing.

Security/tests: hanya import dalam bank.statement.view/company/environment/global source; tidak bocorkan nama/stage dokumen asing, tidak menampilkan stage arsip sebagai current, incomplete/missing/forged event atau snapshot tidak menjadi confirmed, no-op read tidak menambah approval/transaction/snapshot. Focused presentation + existing workflow/source/permission negatives; tidak sweep modul lain. Browser normal login dengan fixture Testing melalui workflow existing, read-only actual6f42fb5c bila tersedia akses session milik sendiri; jangan mereview/approve actual demi screenshot.

Rollback: reverse owned hunks/preimages setelah cek pekerjaan baru. Tidak restore whole shared files di atas perubahan lain. Tidak ada tabel/migration/ERD/data dictionary baru; existing hubungan Import → BankStatement → StatementApproval/AuditEvent/ApprovedSnapshot → transaksi tetap. Tidak menghapus histori atau membuka fase baru. Pemeriksaan migrasi sebelum edit dicatat di evidence.

## Implementasi dan relasi

Riwayat menampilkan ringkasan empat kategori pada halaman15dokumen yang sedang dibuka, kolom Review & Approval berisi tahap selesai/belum, nama pelaksana, waktuWIB dan tautan detail. KPI Persetujuan Dokumen memakai jumlah disetujui pada halaman/filter yang sama bila tidak ada dokumen terpilih; pada detail memakai status dokumen tersebut. Ringkasan tidak mengaku total seluruh perusahaan. Scan/parsing/validasi tetap terpisah dalam kolom existing.

Detail pada PDF OCR Review, Spreadsheet Mapping dan Review & Approval menampilkan panel mint tiga tahap: pengajuan, review, approval untuk rekonsiliasi. Header status/versi, nama/waktu dari receipt terautentikasi, indikator selesai/belum, petunjuk langkah berikutnya serta pemisahan maker/reviewer/approver/hak akses. Dokumen approved/superseded tidak merender form approval ulang. Semua route/service/actionAbilities, policy, source validation dan version guard existing tetap dipakai; tidak ada izin baru, approval otomatis baru atau perubahan alokasi.

Service StatementWorkflowView hanya membaca. Query batch MySQL8 ROW_NUMBER membatasi ke satu versi current per import plus satu arsip yang secara eksplisit dipilih. Cocokkan company/bank/environment import dan statement, pertahankan Eloquent global source scope, bank.statement.view company grants sebelum membaca status/nama. Baca receipt dan snapshot metadata saja; tidak menyalin/decrypt semua normalized rows atau snapshot payload untuk status. AuditRecord existing diautentikasi dari batch lengkap; stage harus cocok actor/version/checksum/company. Approval memerlukan seluruh chain serta snapshot namespace/version/maker/reviewer/approver dan signed statement.snapshot_completed yang cocok content_hash. Hilangnya receipt, signature atau snapshot ditampilkan Status perlu diverifikasi. Ini status riwayat persetujuan, bukan pengganti verifikasi payload/source pada tindakan finansial.

```mermaid
flowchart LR
  I[Import dalam company/source yang diizinkan] --> S[Statement current atau arsip terpilih]
  S --> R[Receipt pengajuan / review / approval]
  R --> A[Audit metadata dan signature existing]
  S --> P[Approved snapshot metadata]
  P --> A
  A --> V[Status read-only, nama, waktu WIB, langkah berikutnya]
  V --> H[Riwayat dan KPI pada halaman ini]
  V --> D[Panel detail tiga tahap]
```

Changed runtime7: `app/Services/Parsing/StatementWorkflowView.php` baru; `app/Http/Controllers/IntakeController.php` data tampilan saja; `resources/views/workspace/operations/workflow-status.blade.php` baru; owned hunks `import-scan-history.blade.php`, `statement-review.blade.php`, `resources/views/workspace/pages/statements.blade.php` KPI dan `public/css/operations-v3.css`. Tambahan test StatementWorkflowViewTest, scripts/qa-statement-workflow-ui.php dan statement-workflow-ui-browser.py, guide/evidence dan append logs. File CSS/views/controller sudah dirty sebelum task: preimages menyimpan perubahan itu, rollback tidak boleh memakai git restore keseluruhan. Tidak mengedit ParsingProgress/StatementValidation/parser/worker/role atau engine recon.

## Bukti pengujian

**45 unique latest focused cases /367 assertions PASS**, dengan provenance case-by-case pada test-provenance.json. tests-final.xml mencatat41pass/1fail pada42kasus; period-recheck.xml menggantikan tepat satu kasus dengan1pass/14assertions; post-visual-tests.xml13pass/121assertions menggantikan10kasus baru dan menambah3CanonicalStatement. Ini bukan klaim satu combined run45kasus lulus. Suite terkait: new display, StatementWorkflowPhase05, ParsingHttpPhase05, ParseProgressAutoSubmit, CanonicalStatement. Termasuk source/role/company/independence/version/security negatives existing. Tidak melakukan sweep unrelated Bank/AR/AP/WC.

Kasus gagal pertama tests-first7fail/3pass karena setup langsung execute parser belum menjalankan tahap StatementAutoSubmit yang biasanya dipanggil job; fixture diperbaiki dengan memanggil service existing, bukan menulis status atau melemahkan guard. Combined run berikut memiliki1HTTP missing-period explanation failure setelah assertions parsing92% dan no-approval lulus. Saat itu ada runner parsing lain memakai schema/disk fake Testing yang sama; konflik lingkungan mungkin terkait, tetapi sebab exception spesifik tidak terekam. Kasus tersebut dijalankan terisolasi setelah overlap berhenti dan lulus seluruh14assertions termasuk STATEMENT_SOURCE_INCOMPLETE. Tidak mengubah assertion atau financial engine. Failed HTML/XML disimpan dengan CSRF token direduksi, tidak mencatat token asli.

Browser akhir **20/20 PASS**: normal login,5status sintetis dibuat via workflow existing, overview counts1/1/1/2 dan KPI1disetujui, staf/waktuWIB, SPA history→approved detail,3stage done vs1/2/0/0, petunjuk akun independen, no duplicate approval form pada approved, disclaimer matching, mapping panel, mobile390x844 no page overflow, noJSerror, read-view counts approval/snapshot/transaction/allocation unchanged. Captures desktop1672x941/mobile; screenshots history, approved desktop/mobile, waiting-review, waiting-approval, returned dilihat secara visual. Browser-before-kpi19pass dipertahankan; final mencakup KPI/align-top correction.

Browser-attempt1 gagal saat decoding output setup CLI setelah fixture parsial. Detail exception asal tidak terekam; fixture milik task company14636 diidentifikasi melalui QAF_STATUS prefix/audit actor dan dinonaktifkan dengan audit (first-fixture-retired.json); histori/snapshot sintetis tidak dihapus. Helper sekarang menyimpan checkpoint sebelum setiap langkah dan mengembalikan reason tersanitasi untuk cleanup aman. Seed berikut/final sukses; keduanya punya akun/company/source milik task retired dan browser/server stopped. Tidak ada SAP request atau financial transition actual demi screenshot. Screenshot/final fixtures adalah Testing sintetis, bukan business UAT atau bukti bank live.

Actual import6f42fb5c diperiksa read-only: approvedversion4, pengajuan11Des15:48WIB, review12Des10:00WIB, approval12Des10:11WIB, satu snapshot dan3receipt. Header/display baru mengonfirmasi ketiga stage signed; nama tidak dimasukkan ke JSON diagnosis. Tidak mengapprove/review ulang actual atau memodifikasi nilai/source. Audit view existing imports.viewed/statement.viewed tetap berlaku; engineering preimages/hash/patch/provenance/manual tersedia di evidence.

## Panduan dan keterbatasan

Refresh **Ctrl+F5**, buka Rekening Koran → Riwayat, lalu Lihat tahap & tindakan / Lihat jejak persetujuan. Gunakan Perbarui Status untuk perubahan pengguna lain; status alur dibaca saat halaman dimuat, sementara polling scan/parsing existing tetap berjalan sendiri. Approved artinya persetujuan dokumen untuk rekonsiliasi; hasil matching ada pada menu Bank. Panduan [STATEMENT_REVIEW_APPROVAL_STATUS.md](../guides/STATEMENT_REVIEW_APPROVAL_STATUS.md).

Tidak ada migration/tabel aplikasi/ERD/data dictionary baru;33migrasi existing tetap Ran. Tidak mengubah canonical UAT, role/grant actual, SAP credential/source, financial approval, source file, transaksi, saldo atau worker. Perubahan layout/source-code lokal sudah diminta user; tidak membuka fase atau meminta approval implementasi ulang. Rollback owned deltas/preimages saja dan pertahankan semua signed history. Tidak mengklaim live financial UAT/full-load/Production deployment.
