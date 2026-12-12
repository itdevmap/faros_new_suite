> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Report Center & Dynamic Roles — audit dan rancangan

17 November 2026 · **DESIGN READY FOR REVIEW — belum diimplementasikan**.

Scope/gate/ownership/rollback: [plan](report-center-rbac-plan.md). Sumber instruksi: [change request pengguna](report-center-rbac-request.md). Phase02 otorisasi dan Phase10 laporan sudah selesai lokal; gunakan kembali hasilnya. Amendment ini tidak membuka Phase11, mengulang Phase1/2 atau menjalankan SAP Sync.

## 1. Audit implementasi aktual

| Area / sumber kode | Existing yang harus dipertahankan | Gap terhadap request |
|---|---|---|
| `faros-app/composer.json`, `resources/views/layouts/dashboard-v3.blade.php`, `public/css`, `public/js` | Laravel13/PHP, Blade, CSS/JS lokal; shell dan navigasi parsial existing; tanpa kebutuhan frontend framework baru | Satu item Laporan belum tersedia; pertahankan delapan halaman diterima |
| `config/faros.php` | Dashboard + tujuh modul; tab Administrasi lima buah | Belum enam tab Report Center; Menu dan Action Permissions masih tergabung Roles & Permissions |
| `routes/web.php`, `bootstrap/app.php`, `EnsureActiveUser`, `RequestIdentifier` | Auth/session existing, middleware auth+active dan request UUID; named routes, CSRF web | Permission ditegakkan controller/service, bukan middleware permission generik; jangan mengira semua authenticated route bebas diakses |
| `WorkspaceController`, `ManagementReportController` | Laporan di Dashboard operasional dan tautan profil; 8 tab Ringkasan/Bank/AR/AP/Exceptions/SLA/Closing Readiness/Riwayat; history SQL paginate10 | Jalur masuk kurang terlihat; filter belum memilih sumber, bank, customer/supplier, status; baris detail dipaginasi setelah kalkulasi bounded, belum query pagination end-to-end |
| `Services/Reporting/ManagementReports.php` | CashEvidence, bukti signed/current, exact decimal, unknown propagation, batas data eksplisit, immutable encrypted capture, CSV aman; namespace company/source/environment/CompanyDB/currency | RIGHTS memerlukan reports.view + bank.match.view + bank.statement.view + ar.view + ap.view untuk seluruh laporan. Bank-only user belum bisa memakai laporan Bank sendiri. Satu AR/AP control code berlaku pada semua source; tidak boleh mengklaim semua akun tercakup |
| `ManagementReportController::export`, `management_reports` | CSV privat no-store, izin reports.export terpisah, recheck semua member/peer sebelum decrypt | Belum XLSX/PDF/print policy; jangan menamai CSV sebagai Excel. Tidak ada WC report adapter di management report; reuse CashReportService, bukan hitung ulang budget |
| `Models/User`, `Role`, `Permission`, `Company`; security migration000003 | users↔roles↔permissions, user_company_access, audit_streams/events sudah ada; unique code/pivot PK dan FK restrictive | roles belum description; API edit label belum ada. Tidak perlu tabel user/role/permission baru |
| `SecurityAdministration`, `AdministrationController`, Admin Blade | Buat custom role, edit permission, aktif/nonaktif custom role, assign/cabut multi-role user, scope view/approve per company, audit; role sistem dan role milik pengubah dikunci untuk editpermission/active | Self-assign yang ditolak saat ini role dengan suffix .approve; self-grant view masih mungkin. Request baru memerlukan penolakan semua kenaikan effective rights sendiri, termasuk aktivasi akun/role, membership, global/company rights |
| `AccessControl` | Fresh DB checks user/role/company aktif + grants setiap pemeriksaan; lockForMutation dan audited denial; .approve memerlukan can_approve | Tidak ada permission cache saat ini: jangan menciptakan bug stale-cache hanya untuk memenuhi checkbox. Perlu action dependency registry; jangan bergantung suffix untuk kebijakan baru |
| `SecurityAdministration::adminCount` | Last system_admin/user deactivation protections; self deactivation ditolak | Pertahankan dan tambah concurrent coverage serta perlindungan administrator efektif, bukan hanya hitungan label |
| Admin Approval Workflow + financial workflow services | UI menjelaskan aturan tiga aktor yang sudah enforced pada transaksi | Tidak ada approval_workflows/approval_steps configurable pada schema aktual. Tampilan diagram bukan mesin konfigurasi approval |
| `AuditTrailService`, audit_events | Signed append-only chain, encrypted allowlisted before/after, actor/company/UTC/request UUID/action; SQL no-update/delete guards | Label/deskripsi role baru perlu metadata allowlist yang aman; audit hasil accepted/denied/failed eksplisit. Jangan log secret/PII atau raw request |

Bukti schema read-only: `docs/evidence/report-center-rbac/2026-11-17/schema-readonly.json`: lokal dan Testing masing-masing **15 migration terpasang**, enam tabel RBAC/audit serta management_reports tersedia; dua tabel contoh approval belum ada. Tidak menjalankan migration. Git executable dan `.git` tidak tersedia; evidence SHA menggantikan provenance commit, bukan riwayat Git. `docs/UI_REDESIGN_PLAN.md` belum tersedia dan dibuat sebagai indeks baru.

Catatan insiden 403 sebelumnya: role laporan saja tidak cukup tanpa Company Access dan hak underlying. Desain harus membantu Admin melihat dependency yang kurang; tidak otomatis memberi hak atau membocorkan perusahaan yang belum diizinkan. Jangan menyalin kondisi akun dari handover historis sebagai kondisi akun saat ini; task ini tidak membaca identitas pengguna atau mengubah grant.

## 2. Menu architecture dan wireflow

Sidebar tetap: Dashboard, Rekening Koran, Rekonsiliasi Bank, Rekonsiliasi AR, Rekonsiliasi AP, Working Capital, **Laporan**, Koneksi SAP & Sync, Administrasi. Tidak merancang ulang delapan halaman diterima.

Laporan → enam tab persis nama request. Tab pertama yang permitted menjadi default. Riwayat snapshot menjadi tombol **Riwayat Laporan**, bukan tab utama ketujuh. Exceptions, SLA dan readiness ditempatkan dalam Audit & Closing. Ringkasan konsolidasi menggantikan fungsi tab Ringkasan lama, tanpa menghapus akses capture lama.

```mermaid
flowchart LR
  A[Sidebar Laporan] --> B[Tab pertama yang diizinkan]
  B --> C[Filter perusahaan dan sumber yang diizinkan]
  C --> D[Preview dan ringkasan bukti]
  D --> E[Detail baris / panel bukti]
  E --> F[Buka modul terkait jika memiliki hak]
  D --> G[Simpan snapshot / Riwayat Laporan]
  G --> H[Ekspor Excel / PDF atau Cetak sesuai izin]
  I[Administrasi] --> J[Roles / Menu Permissions / Action Permissions]
  J --> K[Pengguna / Company Access / Approval Matrix / Audit Trail]
```

Menu Laporan visible hanya jika memiliki minimal satu effective report-view dengan company yang aktif dan diizinkan. Tanpa permission: menu tidak tampil, route tetap audited403. User yang memiliki role tetapi belum company grant menerima pesan umum pada workspace/home tanpa daftar nama perusahaan: “Akses laporan belum lengkap. Minta Admin memeriksa role dan akses perusahaan.” Admin berwenang mendapat panel pemeriksaan dependency di Pengguna. Tidak tampilkan URL teknis sebagai instruksi pengguna. Semua menu/tab/tombol memakai named routes internal, selected filter dipertahankan oleh partial navigation existing. Jika JS gagal, link/form native masih berfungsi.

## 3. Report catalog

Semua laporan membawa namespace penuh, rentang tanggal Asia/Jakarta, cutoff eksplisit, satu currency, sumber/capture timestamp dan kualitas bukti. Snapshot lama tidak boleh diedit atau dipotong kemudian dilabel lengkap. Unknown tampil “Belum tersedia”, bukan nol. Loading tidak boleh mengubah angka menjadi nol. Readiness hanya scope terpilih, bukan persetujuan closing.

| Tab / stable slug | Isi dan KPI | Filter khusus; drill-down | Backend yang dipakai / pekerjaan |
|---|---|---|---|
| Laporan Bank / bank | Saldo cut-off bank/GL, selisih, cakupan statement, matched/unmatched, transfer | Bank Account, status; detail statement, allocation, proof dan kasus Bank | CashEvidence + Bank management report sudah ada; perlu scoped adapter, source/account/status query filters |
| Laporan AR / ar | Outstanding, aging, selisih kontrol, kelengkapan bukti | Customer, akun kontrol/source, status; invoice/payment/alokasi/AR-to-GL | DocumentEvidence/approved AR snapshots + report existing; customer detail baru harus bersumber snapshot, tidak menjumlah ulang review BP atau revisi |
| Laporan AP / ap | Outstanding, aging, selisih kontrol, pengecualian Holding | Supplier, akun kontrol/source, status; bill/payment/Holding evidence | AP approved snapshots + existing report; attribution Holding tidak dihitung sebagai cash/payment kedua |
| Laporan Working Capital / working_capital | Budget Mingguan, Budget vs Actual, Rencana AR/AP, Forecast, Saldo Cut-off, Funding Holding tampil terpisah | Minggu ISO, rekening, baseline/reforecast, status; buka budget/plan/funding/report existing | CashReportService dan immutable cash_reports Phase09, bukan rumus kedua. Usulan funding bukan saldo tersedia; future actual tetap null |
| Laporan Konsolidasi / consolidated | Ringkasan per company, known subset/unknown, selected-scope readiness | Pilihan eksplisit multi-company/source, control per source; drilldown tab berizin | Reuse ManagementReports all-module path. Same currency saja, tanpa FX/eliminasi statutory. Semua member/related peer rights wajib sebelum kalkulasi, tidak diam-diam drop company |
| Audit & Closing / audit_closing | Exceptions, current SLA, checklist kesiapan bukti dan audit scoped | Modul/status, cutoff, batas SLA; detail kasus/audit bila memiliki hak | Reuse Phase10 exceptions/SLA/readiness; audit feed dari audit.view. Waktu workflow current ≠ time travel historical-cutoff. Tidak ada tombol approve closing baru |

Filter bersama: Perusahaan (allowed subset), Sumber SAP (dependent company+environment), Environment Testing/Production (terpisah), periode awal/akhir, cut-off, currency. Untuk jalur laporan Phase10 yang dipakai ulang, **periode akhir mengikuti cut-off**, validasi server menolak ketidaksamaan; label helper menjelaskan hubungan ini. Jangan menampilkan dua filter independen lalu mengabaikan salah satunya. WC memakai cutoff Minggu, as_of dan horizon1–13 minggu mengikuti CashReportService existing, bukan memaksa rentang bulanan. Cutoff tidak boleh melebihi tanggal lokal sekarang; sumber/control mapping harus diselesaikan sebelum menampilkan keseluruhan laporan. Customer/Supplier/bank selector server-side search/pagination, hanya dari snapshot/source permitted. Filter yang tidak relevan disembunyikan, bukan diabaikan diam-diam.

Preview dan export harus punya filter/snapshot/hash/versi/currency/unknown coverage sama. Live preview diberi waktu hitung; eksport final menggunakan capture immutable. PDF/print memberi watermark scope, sumber, cutoff, page headers, timestamp. XLSX menghasilkan workbook asli typed decimals/dates serta formula-injection neutralization. CSV existing tetap tersedia untuk capture lama. Print menggunakan izin export karena pengungkapan data sama. Export job besar bounded/async privat dengan reauthorization saat request, worker dan download; setelah revoke tidak dapat diunduh. File expired, private storage, no-store. Library XLSX/PDF belum dipilih/ditambah; pilih compatible Composer setelah approval, audit dependency serta render tanpa remote resource. Jangan membuat tombol export sukses palsu di aplikasi.

Kinerja: query pagination/filter sebelum detail rows; total dihitung atas scope lengkap dengan batas jujur. Batas Phase10 tetap berlaku sampai ada evidence performa untuk peningkatan. Jika dataset terlalu besar: minta persempit filter atau antrekan resmi, jangan truncate diam-diam.

## 4. Stable permission registry dan compatibility

Tambahan yang diusulkan: `reports.{bank,ar,ap,working_capital,consolidated,audit_closing}.{view,export}`. Dua belas code, label terpisah dari identifier, company-scoped. `reports.capture` tambahan company-scoped untuk capture baru; capture hanya izin menyimpan bukti, bukan approval. Enum action UI: view/create/update/delete/review/approve/export/manage. Action tanpa handler sah diberi “Tidak berlaku”, tidak dicentang atau diterjemahkan menjadi destructive route. Delete tidak tersedia untuk audit, snapshot atau bukti keuangan.

**Reuse code Admin existing**: users.manage → konseptual `admin.users`; roles.manage dan permissions.manage → existing `admin.roles`; company access → `admin.access`; company master → `admin.companies`; audit global → `admin.audit`. Contoh key dalam request bukan alasan membuat alias ganda yang dapat memperluas akses. Role description/label editable hanya custom role dengan code immutable. Permission registry code/policy tetap dikontrol aplikasi; Admin menyusun grant dari katalog, tidak membuat permission string atau endpoint bebas.

| Report | Prasyarat minimum selain report.view per jenis |
|---|---|
| bank | bank.statement.view + bank.match.view pada setiap company/member/transfer-peer yang termasuk |
| ar | ar.view pada setiap selected company; peer Holding jika dilibatkan perlu grants sesuai evidence service |
| ap | ap.view; Holding attribution memerlukan company/peer dan bank-read rights yang disyaratkan service existing |
| working_capital | working_capital.view dan seluruh dependency CashReportService pada scope/peer, termasuk underlying evidence rights jika diwajibkan |
| consolidated | Semua RIGHTS lama ManagementReports + reports.consolidated.view dan grants setiap selected/peer company |
| audit_closing | reports.audit_closing.view + underlying rights untuk metrik yang diminta; audit.view per company untuk feed audit. Tanpa audit.view, jangan query atau render feed audit |

Export selalu memerlukan view **dan** export untuk jenis sama serta semua dependency snapshot. Profile capture baru mengikat required_permission_codes/required company members yang dihitung registry server, bukan kiriman browser. Jika capture Audit & Closing memuat audit feed, membuka/export seluruh capture itu juga memerlukan audit.view pada setiap member; versi tanpa feed dibuat sebagai capture terpisah, tidak memotong setelah decrypt. `reports.capture` dipetakan ke action create dengan label “Simpan Snapshot”, tidak membuat dokumen keuangan. Perubahan role atau company berlaku pemeriksaan berikutnya. Self report export grant tidak diizinkan lewat konfigurasi. Tidak ada bypass karena `system_admin`.

Compatibility konservatif: pertahankan `reports.view`, `reports.export`, named routes/capture MGMT10.1 dan otorisasi legacy persis seperti sekarang. Jangan mengganti RIGHTS lama dengan satu hak baru. Capture MGMT10.1 tetap all-module, tidak dapat dibuka dengan bank-only grant. New report adapters/capture kind/version eksplisit untuk bank-only/AR-only; tidak memotong payload legacy sesudah decrypt. Registry baru additive, tidak otomatis memberi permission baru pada user/custom role. Saat rollout, Admin independen meninjau proposal mapping (old reports.view/export + dependencies + company grant → granular grants setara); audit before/after dan pastikan tidak menambah company/module/export/approve. Legacy tetap berfungsi selama transisi; menu baru hanya menampilkan granular grant yang telah disetujui. Tidak melepas permission/custom assignments saat sync config.

## 5. Role permission matrix usulan (template, bukan assignment akun)

V=view, X=export, —=tidak diberi default. Setiap V/X masih memerlukan company grant dan dependency evidence; “semua” berarti perusahaan yang secara eksplisit diberikan, bukan seluruh database. Tidak ada perubahan seed/grant pada tahap desain.

| Role existing | Bank | AR | AP | WC | Konsolidasi | Audit & Closing | Konfigurasi |
|---|---|---|---|---|---|---|---|
| system_admin | — | — | — | — | — | — | Users/Roles/Permissions/Company/Audit sistem; tetap tanpa finance |
| finance_staff | V | V | V | V | V | V tanpa audit feed | — |
| accounting_staff | V | V | V | V | V | V tanpa audit feed | — |
| finance_supervisor | V | V | V | V | V | V + scoped audit | — |
| accounting_supervisor | V | V | V | V | V | V + scoped audit | — |
| finance_accounting_manager | VX | VX | VX | VX | VX | VX + scoped audit | — |
| business_control | VX | VX | VX | VX | VX | VX + scoped audit | — |
| management | VX | VX | VX | VX | VX | VX tanpa audit feed | — |
| custom contoh “Pembaca Laporan Bank” | V | — | — | — | — | — | — |

Matrix ini mempertahankan keluasan baca existing template, bukan mengubah approval mereka; Management tidak otomatis approver. UI dapat membuat custom role yang lebih sempit. Export WC legacy juga memerlukan working_capital.export. Role global tidak membawa company grant: Company Access tetap per-user seperti schema existing, tidak ditambahkan scope role yang bertabrakan dengan effective grants. Preview effective rights menunjukkan union roles ∩ company grants ∩ policy; preview bukan keputusan otorisasi final.

## 6. Dynamic role/security design

Administrasi tabs: **Pengguna | Roles | Menu Permissions | Action Permissions | Company Access | Approval Matrix | Audit Trail**. Roles berupa daftar searchable/paginated + editor/detail side panel. Menu Permissions dan Action Permissions adalah dua tampilan atas registry yang sama, bukan dua sumber kebenaran. View checklist mengontrol menu melalui effective rights; action checklist mengikuti dependency, tidak otomatis menambahkan approve/manage. Menonaktifkan view sambil menyimpan export invalid dan diberi pesan koreksi.

Sebelum Simpan: tampilkan diff before→after, impacted user count (authorized metadata saja), company scope, dependency invalid, kebijakan yang dikunci. Dialog konfirmasi, submit disabled/busy sampai response, idempotency/version conflict, pesan berhasil/hak berlaku pada pemeriksaan server berikutnya. Gagal menyimpan tidak mempertahankan state seolah tersimpan; reload authoritative grant. CSRF dan validasi server tetap wajib; cache browser tidak menjadi sumber izin.

Guard baru: hitung effective before/after actor untuk semua jalur mutation. Tolak setiap net-new permission/scope/approval pada diri sendiri, termasuk assign role, role active, own membership, company.can_view, perubahan global grants dan indirect role permissions. Editing role yang melekat pada actor tetap ditolak. Admin lain yang berwenang harus melakukan grant; bootstrap Admin existing tidak diberi finance lewat redesign. Ini lebih ketat daripada perilaku self-read grant existing; jelaskan dalam rollout manual. Tidak perlu workflow request baru untuk diam-diam mengizinkan self approval. Tolak penonaktifan/revoke Admin efektif terakhir dengan lock bersama/urutan deterministik dan test concurrent. Administrator konfigurasi terpisah dari approver keuangan.

Registry map dependency eksplisit melengkapi suffix `.approve`; setiap layanan finansial tetap memeriksa preparer/reviewer/approver berbeda dan latest company permission di transaction. Grant role tidak membuktikan sumber terverifikasi atau snapshot lengkap. Policy tidak dapat diubah oleh checkbox Admin.

**Cache:** sekarang AccessControl query DB fresh; pertahankan. Partial navigation/menu refresh sesudah perubahan permission. Jangan memakai eager-loaded role relation lama sebagai otorisasi. Jika nanti ditambah cache, gunakan monotonic permission version user/role+company dan invalidate sesudah commit, across workers; deny cache miss/failure dan test revocation seketika termasuk file download. Implementasi awal tidak perlu tabel cache baru.

Audit setiap perubahan/penolakan: actor ID, UTC time (WIB display), entity ID/code, company IDs, before/after allowlisted, request UUID, result/reason_code; audit append atomic dengan accepted grant, denial setelah rollback. Description/label disanitasi/batasi ukuran sebelum whitelist/encryption; jangan password/token/email/raw body. Audit existing sebelum/after pivot dipertahankan. Pemeriksaan denied tetap signed append event, bukan logging frontend.

## 7. ERD impact dan dictionary

Tidak ada DDL dijalankan. FK/index existing pada evidence schema JSON. Tidak mengganti users/roles/permissions/pivot/audit atau menambah kolom nominal keuangan. Untuk metadata role: **nullable roles.description VARCHAR(1000)** plus optimistic revision unsigned default0 untuk edit concurrent; code unique immutable. Permission baru berupa additive metadata rows dengan existing unique code, bukan tabel baru. Agar capture Bank-only tidak melemahkan otorisasi capture lama, perlu dua kolom metadata additive pada management_reports (di bawah), dengan persetujuan sebelum migration; jangan menduplikasi tabel laporan. JSON member/provenance existing adalah relasi logis bertanda tangan, bukan SQL FK; tetap validasi semua ID terhadap namespace dan current grants, jangan mengklaim JSON memiliki FK.

```mermaid
erDiagram
  users ||--o{ user_roles : existing
  roles ||--o{ user_roles : existing
  roles ||--o{ role_permissions : existing
  permissions ||--o{ role_permissions : existing
  users ||--o{ user_company_access : existing
  companies ||--o{ user_company_access : existing
  users ||--o{ audit_events : actor_existing
  companies ||--o{ audit_events : scope_existing
  users ||--o{ management_reports : existing_immutable
  companies ||--o{ approval_workflows : proposed
  approval_workflows ||--|{ approval_workflow_versions : proposed
  approval_workflow_versions ||--|{ approval_steps : proposed
  roles ||--o{ approval_steps : required_role
  permissions ||--o{ approval_steps : required_permission
  approval_workflow_versions ||--o{ approval_policy_bindings : proposed
  reconciliation_cases ||--o| approval_policy_bindings : typed_case_fk
  cash_workflows ||--o| approval_policy_bindings : typed_cash_fk
  bank_statements ||--o| approval_policy_bindings : typed_statement_fk
```

Approval configurability adalah pekerjaan paling berisiko dan milestone tersendiri setelah approval task. Preview matrix read-only boleh memakai policies existing sebelum editor tersedia; jangan menamainya configurable jika belum wired. Jangan membuat tabel hanya untuk mockup.

| Proposed table/field | Dictionary / constraint / indexes |
|---|---|
| roles.description/revision | Nullable teks bounded; revision unsigned NOT NULL default0 untuk compare-and-swap update. Existing label/code/PK/relations utuh; rollback non-destructive/forward repair bila sudah terpakai |
| management_reports.report_kind/schema_version | Usulan VARCHAR24 default legacy_management / VARCHAR16 default MGMT10.1. Existing immutable rows mendapat default metadata via additive DDL tanpa UPDATE payload/history atau menonaktifkan trigger. Kind baru allowlisted bank/ar/ap/working_capital/consolidated/audit_closing; schema baru MGMTCR1. INDEX(report_kind,environment,currency_code,cutoff,captured_at,id) untuk history. Signed capture audit mengikat kind/version/hash/member IDs; verifikasi metadata bertanda tangan dan hak sebelum decrypt, recheck field payload sesudah decrypt. Unknown/tampered kind/version fail closed. Legacy tanpa signed kind hanya diterima pada legacy_management+MGMT10.1 dengan RIGHTS lama penuh. Tidak boleh mengubah lama menjadi bank-only lewat route/tab atau inferred payload. Idempotency ikut mengikat kind/version/filter. WC underlying cash_reports tetap lewat service existing, tidak menyalin saldo |
| approval_workflows | id PK; company_id FK companies RESTRICT; code varchar64; transaction_type allowlisted (statement/bank/ar/ap/budget/classification/funding/etc yang benar didukung); environment enum; currency_code char3; active bool; creator_id FK users RESTRICT; nullable current_version_id FK approval_workflow_versions RESTRICT ditambahkan setelah kedua tabel ada; timestamps; UNIQUE(company_id,environment,code); INDEX(company_id,environment,transaction_type,is_active). Service mengunci parent dan memastikan current version milik workflow yang sama. CompanyDB/source bukan scope lintas-company wildcard |
| approval_workflow_versions | id PK; workflow_id FK RESTRICT; creator_id FK users RESTRICT; version int; min_amount/max_amount DECIMAL(24,6) nullable upper bound, lower inclusive/upper exclusive; status draft/published; publisher_id nullable FK users RESTRICT; published_at UTC; content_hash char64; audit_event_id nullable FK audit_events RESTRICT, wajib saat published; UNIQUE(workflow_id,version), INDEX(workflow_id,status). Draft dapat diubah dengan audit/revision lock; publish satu kali memfreeze row/steps dan mengubah current_version_id atomik. Versi lama tetap published+immutable, tidak di-UPDATE menjadi retired. Publish memeriksa gap/overlap antara semua current active policies per company/type/environment/currency; serialize company+parent lock. Empty/no match fail closed, tidak fallback ke autoapprove |
| approval_steps | id PK; version_id FK approval_workflow_versions RESTRICT; sequence unsigned; stage enum preparer/reviewer/approver; required_role_id FK roles RESTRICT; permission_id FK permissions RESTRICT; UNIQUE(version_id,sequence), INDEX(required_role_id), INDEX(permission_id). Tepat tiga tahap minimal existing, aktor berbeda; tidak menurunkan threshold/rights hard policy; role nonaktif menahan proses, tidak auto skip |
| approval_policy_bindings | id PK; version_id FK RESTRICT; reconciliation_case_id UUID nullable FK reconciliation_cases RESTRICT; cash_workflow_id UUID nullable FK cash_workflows RESTRICT; bank_statement_id UUID nullable FK bank_statements RESTRICT; CHECK exactly one case FK non-null, UNIQUE masing-masing typed case FK, INDEX(version_id); bound_at UTC; content_hash. Identitas penuh/source/cutoff tetap milik kasus signed existing. Hindari polymorphic entity string tanpa FK |

Tipe PK telah diperiksa pada migration000007/000008/000011: bank_statements, reconciliation_cases, cash_workflows semuanya UUID. Recheck live schema sebelum implementasi. Binding tidak menambah kolom ke tabel transaksi keuangan. Audit/version FK dan payload bindings memerlukan satu transaksi; tidak mengubah immutable signed snapshot lama. Baca balik versi/hash terpublikasi saat setiap tindakan. Perubahan policy hanya untuk kasus baru; in-flight/approved lama dipertahankan. Nilai authority berdasar ukuran kasus canonical service, bukan angka browser. Untuk funding butuh policy/grant kedua company dan reserve rules existing. Published version/steps/bindings append-only guards; tidak dapat dihapus/diubah, koreksi versi baru. Aktivasi oleh Admin independen, publisher ≠ creator; publikasi bukan financial approval. Tidak ada configurable bypass kebutuhan tiga aktor atau verified evidence. Jika binding existing workflow belum dapat dibuktikan tanpa mengubah engine, tahan editor aktivasi dan ajukan scope terpisah; jangan pura-pura berhasil.

## 8. Minimal change plan setelah approval

| Tahap CR (bukan business phase baru) | Usulan file ownership | Acceptance / rollback |
|---|---|---|
| A. Menu & per-report authorization | config/faros.php/security.php, routes/web.php, WorkspaceController/ManagementReportController, dashboard-v3/operations/reports Blade, scoped CSS/JS, new report registry/adapters, additive report_kind/schema_version metadata migration, tests laporan | Tambah Laporan/enam tab; scoped adapters dan authenticated kind sebelum buka bank-only; legacy capture/routes tetap valid; tidak ubah rumus rekonsiliasi. Revert menu/new routes saja; capture lama tetap utuh, jangan drop metadata yang sudah dipakai |
| B. Admin role metadata & matrix | AdministrationController, SecurityAdministration, Role, Admin Blade/CSS, additive metadata migration, audit allowlist, registry tests | Seven tabs, edit label/description, separate menu/actions, scoped effective preview, anti self-escalation/last Admin concurrency; no auth rebuild. Revert editor saja, jangan hapus grant/audit/history |
| C. Approval Matrix | New registry/version/binding service/models/additive migrations/guards/tests; inspect exact existing types first | Pertahankan hard policies; implement/buktikan binding version pada transaction checkpoints. Publish/edit tetap disabled sampai integration+negative tests lolos; butuh sign-off safety sebelum enable. Forward repair metadata, retain published versions |
| D. Export & validation | Reuse capture/private download, scoped XLSX/PDF renderers, audited export job jika perlu; Composer additions hanya setelah review | View/export terpisah, data scope identik, sanitize spreadsheet, no remote PDF resources, revoke/no-store/expiry. Disable new formats via UI/handler, keep existing CSV |
| E. Regression/manual/handover | Tests/QA scripts, manuals, docs/evidence | Seluruh negative cases + accepted UI comparison, noSAPwrite proof; gate review pengguna scopedCR, bukan autoPhase11 |

Urutan A→B→C→D→E; lakukan baseline suite sebelum perubahan setelah approval, lalu tes relevan dan integrated stable suite serial. Tidak mengganti backend/framework/matching engine; report adapters membaca service existing. Setiap perubahan dependency approval C yang menyentuh checkpoint perlu review khusus dan evidence, bukan edit business rule demi tampilan. File final dapat berubah setelah source recheck; jangan overwrite amendment SAP.

## 9. Test matrix implementasi (belum dijalankan sebagai fitur baru)

| ID | Skenario / bukti yang wajib |
|---|---|
| T01 | Tanpa report.view: menu/tab tidak terlihat; named-route direct GET/POST/download/export audited403 sebelum payload; no metadata leak |
| T02 | Bank-only role+scope: Bank dapat dibuka, AR/AP/konsolidasi dan legacy MGMT10.1 tidak terbuka; filter forging unknown/source/company denied |
| T03 | View tanpa export: tidak ada Excel/PDF/print, endpoint403; export tanpa view invalid; no stored private link bypass |
| T04 | Role/per-company revoke berlaku next check pada tab, submit, worker dan file download; partial shell tidak mempertahankan privileged menu |
| T05 | Source A→B perusahaan lain, Testing→Production, CompanyDB/currency/peer mismatch ditolak; no implicit mixed currency consolidation |
| T06 | Semua jalur direct/indirect self net-new rights ditolak; last Admin deactivate/revoke concurrent tidak menghilangkan semua admin; system roles locked |
| T07 | Preparer=reviewer/approver dan reviewer=approver ditolak; company can_approve required; threshold gap/overlap, policyversion tamper/inflight change fail closed |
| T08 | Before/after/request/result audited; failure rollback state+successaudit atomic; denial persists; fullchain valid; secret never appears |
| T09 | Snapshot authenticity/version idempotency; legacy replay/hash/rights tetap berlaku; known subset/null and WC baseline/futureactual/Holding not doublecounted |
| T10 | Filters/pagination stable sort/total correct/bounds honest; loading/empty/error/success/retry, 422/403/500, double submit, stale editor revision |
| T11 | XLSX asli/PDF readable, formula injection, unknown/currency/cutoff lineage, private TTL/no-store/cross-user/revoke, remote renderer URL disabled |
| T12 | Desktop1672/1440/tablet1024/mobile390; keyboard labels/focus/tab scrolling; delapan UI accepted intact; source preservation of SAP amendment |
| T13 | Integrated suite stable code/no skips and expected source/schema diff; SAP HTTP fake asserts business POST/PATCH/DELETE absent (session exception only); no live verification claim |

Pemeriksaan tahap sekarang hanya schema SELECT, inventory sumber, static mockup/Chrome/screenshots. Hasil suite Phase10 306/3554 adalah **bukti historis**, bukan rerun tahap desain ini. Tidak menguji dynamic-role baru, approval matrix baru atau XLSX/PDF yang belum ada.

## 10. Draft manual sesudah implementasi (belum berlaku di aplikasi)

1. **Buat role:** Administrasi → Roles → Buat Role; isi code permanen, label/deskripsi; pilih permission dari katalog, review diff dan Simpan. Custom role baru kosong secara default.
2. **Ubah izin:** Administrasi → Menu Permissions → pilih role; tentukan report/module view. Action Permissions → pilih tindakan yang diperlukan, cek dependency; konfirmasi diff. Admin lain diperlukan bila perubahan menaikkan hak Anda sendiri. System role tetap locked.
3. **Assign user/company:** Administrasi → Pengguna → pilih akun → tetapkan role; lanjut Company Access → perusahaan yang diotorisasi → View. Scope approval hanya jika fungsi/jabatan sah dan diberikan Admin independen; role tidak otomatis memberi semua perusahaan. Periksa panel Akses Efektif untuk dependency yang kurang.
4. **Approval:** Administrasi → Approval Matrix → pilih company/type/environment/currency; buat draft dengan threshold dan tiga tahap yang memenuhi policy; publisher independen memeriksa/publish versi. Sampai milestoneC lolos, layar hanya menjelaskan policy existing dan editor aktivasi disabled.
5. **Buka laporan:** Sidebar Laporan → pilih tab yang tersedia → pilih company/source/periode/cutoff/currency → Terapkan. Klik baris/Buka Detail untuk bukti atau modul terkait. Bila belum ada bukti, perbaiki sumber atau minta Admin memeriksa akses; jangan menganggap null sebagai nol.
6. **Export:** dari preview valid pilih Simpan Snapshot, lalu Ekspor Excel/PDF atau Cetak yang diizinkan. Riwayat Laporan membuka capture terdahulu dengan scope hak terbaru. User tanpa export dapat membaca preview saja.
7. **Audit:** Administrasi → Audit Trail → filter role/user/action/perusahaan/tanggal → buka detail untuk actor, before/after, request ID dan hasil. Hanya audit scope yang diizinkan; tanpa hak global jangan tampilkan semua perusahaan.

Tidak ada instruksi mengetik URL teknis. Manual existing tetap berlaku sampai CR diimplementasikan; jangan memberi kesan menu mockup sudah tersedia.

## 11. Visual specification dan review artifacts

Referensi utama Admin: `docs/ui-reference/08-authorization-premium.png`; token mint `#f1faf4`, forest `#164b3b`, primary `#158454`, border `#d5e9df`, white cards, radius12/16, shadow lembut; typography Segoe UI/system. Odoo-inspired grouping bukan copy brand. Referensi08/09 budget dan fixture synthetic diperiksa; tidak menyalin angka/grafik masa depan sebagai actual.

Mockup dalam `docs/ui/report-center-rbac/`, terpisah dari Blade/routes/app. Sidebar forest, top navigation/context, header, tab row, empat KPI, filter card, detail table+panel, provenance/empty states; Admin table role+matrix+editor+workflow/audit mengikuti komposisi gambar08. Perbedaan disengaja: tujuh tab Admin sesuai request; tambah Laporan; system Admin tidak otomatis finance; Management tidak otomatis approve, tidak menyalin angka48user atau “SAP connected” dari referensi. Watermark RANCANGAN/SIMULASI konsisten. Semua nama/angka contoh fiktif di artifact desain, tidak dimuat aplikasi operasional.

Desktop sidebar240px, compact tablet180px, mobile menjadi navigasi ringkas, tab horizontal scroll dan tabel scroll terlokalisasi. Minimum tombol44px mobile, visible focus, label/aria status, status bukan warna saja, reduced motion. Static mockup tidak mengklaim async backend. Disabled export/simpan memiliki alasan; kontrol tab/state mockup hanya mengganti tampilan desain. Hasil pemeriksaan dan koreksi konkret dicatat pada `REPORT_CENTER_RBAC_REVIEW.md` setelah render.

## 12. Handover / outstanding

Berhenti sesudah presentasi desain. Sebelum implementasi: pengguna menyetujui scope A–E dan mockup; recheck git/source/migrations/current actor scope, jangan ulang audit dari nol. Isu produk yang sudah diputuskan sebagai proposal: keep existing admin.* keys, additive granular report keys tanpa auto-grant, deny own net-new grants, legacy captures tetap all-module, approval config hanya restriction atas hard policy. Jika ditolak, revisi dokumen/mockup saja.

External SAP Testing, Gmail OAuth consent, scanner, worker/scheduler, real-data UAT dan Production certification tetap belum diverifikasi dan tidak dikerjakan dalam CR ini. Tidak ada perubahan SAP. Kebutuhan report source dipenuhi bukti/snapshot lokal existing; jangan mulai sync otomatis.
