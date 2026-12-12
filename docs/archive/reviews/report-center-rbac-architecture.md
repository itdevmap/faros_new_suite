> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# CR A–E — arsitektur implementasi dan data dictionary

Otorisasi: user “jalankan A-E”, 17 November 2026. Blueprint awal [desain](report-center-rbac-design.md); ownership/rollback [execution](report-center-rbac-execution.md). Ini amendment Phase02/10, bukan Phase11/12/Production.

## Alur dan compatibility

Existing Laravel/Blade/local CSS+JS/session tetap. Named routes reports.index/capture/show/export → ReportCenterController → ReportRegistry/ReportCenter → scoped ManagementReports atau CashReportService → bukti/snapshot FAROS. Export ReportExport → native OOXML ZipArchive / Dompdf3.1.6 / escaped print Blade. Tidak ada HTTP SAP pada laporan/export. Tidak mengganti reconciliation math atau auth.

ManagementReports mempertahankan jalur legacy all-module MGMT10.1. calculateScoped mengatur modul/queryfilter/company/source/account/BP tanpa mengubah rumus; BP memakai documentEngine existing terhadap source signed current setelah whole-control review diautentikasi. Detail maksimum10000row, source/review/transaction limits lama tetap. Array detail dipaginasi setelah perhitungan scope bounded utuh; ini bukan klaim SQL pagination pada semua kalkulasi. History SQL JSON subset-filter + paginate10. Filter status tidak mengecilkan total/exception supaya readiness tidak menjadi palsu.

ReportRegistry rights adalah13 metadata code tambahan: enam pasang view/export + reports.capture, semuanya company-scoped. admin.* existing dipertahankan; tidak ada duplikasi users.manage/roles.manage alias. Catalog installer menambahkan metadata saja, fingerprint membuktikan akun/user_roles/company grants/role_permissions tidak diubah. Custom grants baru harus diberikan Admin melalui UI; registry tidak auto-migrate assignment. Menu selector memakai query bulk fresh tanpa cache; service authorization tetap per-code/current company dan mutation locks.

Capture MGMTCR1 menyimpan kind/version/required_permission_codes/member companies yang dihitung server. Signed capture event mengikat metadata kind/version/hash/members sebelum payload dipilih/decrypt. Payload/header/scope/timestamp/creator/currency/period/registry diperiksa lagi. Legacy hanya diakui pada legacy_management+MGMT10.1 dan RIGHTS lama penuh. Unknown kind/schema/tampering fail closed. Replay parameter identik membuka capture lama dengan hak current meski source sudah nonaktif; tidak menghitung ulang bukti historical. Conflicting filter/currency/kind ditolak. Grant capture/export harus mencakup peer juga.

WC memakai CashReportService WC09.1; proposal vs actual, baseline/reforecast/plans/cutoff/funding terpisah dan unknown propagation utuh. Actual peer funding scope ditambahkan ke capture members; authorized company IDs yang tidak dipakai tidak disimpan sebagai anggota tersembunyi. Provisional override tidak disediakan pada Report Center; gunakan skenario eksplisit di WC existing. Date bound parameter WC reporting diperjelas Asia/Jakarta agar sesuai UI sebelum07:00, tidak mengganti arithmetic/workflow financial.

## ERD (SQL relationships)

```mermaid
erDiagram
 users ||--o{ user_roles : retained
 roles ||--o{ user_roles : retained
 roles ||--o{ role_permissions : retained
 permissions ||--o{ role_permissions : retained
 users ||--o{ user_company_access : retained
 companies ||--o{ user_company_access : retained
 users ||--o{ management_reports : creator
 companies ||--o{ approval_workflows : scope
 users ||--o{ approval_workflows : creator
 approval_workflows ||--o{ approval_workflow_versions : versions
 approval_workflow_versions |o--o| approval_workflows : current_pointer
 users ||--o{ approval_workflow_versions : creator_publisher
 audit_events |o--o{ approval_workflow_versions : publication_proof
 approval_workflow_versions ||--|{ approval_steps : three_stages
 roles ||--o{ approval_steps : required_role
 permissions ||--o{ approval_steps : required_permission
 approval_workflow_versions ||--o{ approval_policy_bindings : frozen
 companies ||--o{ approval_policy_bindings : one_per_company
 reconciliation_cases |o--o{ approval_policy_bindings : typed_subject
 cash_workflows |o--o{ approval_policy_bindings : typed_subject
 bank_statements |o--o{ approval_policy_bindings : typed_subject
 audit_events ||--o{ approval_policy_bindings : authenticated_binding
```

Report member/source provenance existing JSON bukan SQL FK; ID/current namespace/hak dan signed hash diverifikasi oleh service, bukan mengklaim JSON constrained. Typed approval subject berbeda: tiga FK nullable disertai CHECK exactly one non-null. Binding per subject+company mengakomodasi dua-company funding/transfer, sehingga relasi bukan hanya satu binding per case.

## Migration / dictionary

Original15 migration dipertahankan. Dua additive CR migrations:000013 role/report metadata;000014 empat policy tables dan guards. Populated down ditolak/forward repair; tidak ada fresh/reset/drop existing evidence. Runtime CRUD tetap; DDL hanya dedicated migrator exact loopback3307 local/Testing.

| Table/field | Implementasi |
|---|---|
| roles.description/revision | nullable varchar1000, unsigned int default0; code/PK/pivots utuh. Revision bertambah pada metadata/permission/active changes; UI POST custom permission membutuhkan revision |
| management_reports.report_kind/schema_version | varchar24 default legacy_management / varchar16 default MGMT10.1. Default metadata DDL tanpa UPDATE immutable payload. New MGMTCR1 binds signed kind. Composite history index kind/env/currency/cutoff/captured_at/id; existing SQL no-update/delete guards tetap |
| approval_workflows | bigintPK; company/creator restrictiveFK; code64 unique company+environment+code; transaction_type32 allowlist10jenis, environment16, currency3, activefalse default, nullable current_version FK versions; timestamps; compound scope index company/env/type/currency/active |
| approval_workflow_versions | bigintPK; workflow/creator/publisher restrictiveFK; version unique perworkflow; decimal24,6 min/max (input normalized4decimals, no float); min>=0/max>min CHECK; status draft/published; canonical-order longtext definition+SHA256; nullable publisher/timeUTC6/auditUUIDFK until publish. Index workflow/status |
| approval_steps | bigintPK; version/role/permission restrictiveFK, sequence unsignedtinyint unique(version,sequence), stage16 exactly preparer/reviewer/approver enforced service; FK indexes. Steps immutable; new draft/new version for changes; insert into published rejected |
| approval_policy_bindings | UUIDPK; version/company restrictiveFK; nullable typed UUID FKs reconciliation_case_id/cash_workflow_id/bank_statement_id RESTRICT; exactly-one CHECK; unique each typedcase+company; definition longtext/hash64/bound_atUTC6/auditUUIDFK. Per-company allows peer policies. No amount/namespace columns added to financial tables |

## Approval contract and ownership hooks

ApprovalPolicy draft validates scoped permanent identity, bounds, active role permission for each canonical stage. Publish locks company/parent, validates selected scope/band coverage0→unbounded with no gaps/overlaps, independent publisher and hash/step proof. Set publication is atomic; old published version not retired via UPDATE. Current pointer applies to new cases only. SQL guards retain versions/steps/bindings, plus service signed event/creator/namespace checks.

Minimal hooks in owning ReconciliationWorkflow/CashWorkflowService create+transition and StatementWorkflow submit/transition. No change to matching, invoice settlement, source math, capacity/reserve or original SoD checks. Creation wrapper audits policy/evidence failure after transaction rollback; transition owners retain original denied audit. Manual statement accounts may have no SAP source: binding freezes source_id/company_db as null, never fabricates SAP provenance. Non-null configured source must still exist. Statement uses canonical movement gross, document reviews document total, bank allocations or one transfer leg, budget AR+AP and funding amount as authority basis. Unknown authority fails closed when policy configured.

Binding includes typed subject, company/member namespace, source/environment/CompanyDB/account/cutoff, amount, maker/hash, policy version/hash; authenticated audit proof checked at transition. No binding for legacy cases is accepted only if authenticated creation/submission predates the first authenticated publication. Current role/permission/company grant checked at stage; another role granting same financial action cannot substitute missing required role. Three people remain distinct. Hard policies always run. Role expiry holds workflow, never skips stage.

## Admin and export security

Seven tabs reuse registry/pivots; old tab labels normalized internally for compatibility. System/own role editing locked. Own net-new permission codes or company view/approve scope blocked; reactivating own company grant likewise blocked. Last system Admin checks/role serialization retained. Search/pagination/effective report readiness and optimistic metadata editors added. Confirmation shows before→after; cancelled browser action submits nothing. Audit before/after label/description are allowlisted/bounded/HTML stripped, no user passwords/tokens.

Export requires view+kind export and all dependencies; WC also old working_capital.export. Auth checked before read, after generation and on every new request. No queued public file/token introduced: bounded synchronous on-demand generation, frontend shows real fetch state. Native Excel temporary private file removed in finally; PDF uses local bundled DejaVu fonts, remote/PHP/JS disabled and no allowed external protocols. All untrusted values escaped in Blade, inline-string Excel neutralizes formula prefixes; >15digit money preserved text, smaller exact decimal numeric4format. No-store/private responses, no email/URL export shortcuts. Excel2000/PDF500row bound refuses whole export rather than truncating. Print has same export permission and provenance.

Reference renderer controls: [official Dompdf README](https://github.com/dompdf/dompdf/blob/master/README.md), [official Options source](https://github.com/dompdf/dompdf/blob/master/src/Options.php). Composer lock/audit evidence accompanies delivery; initial Windows caret constraint accidentally selected vulnerable3.1.0 and was blocked, then explicit ~3.1.6 succeeded without advisory bypass. No dependency downgrade/security ignore.

## Evidence / limitations

Use delivery/evidence for actual counts; do not recycle historical Phase10 pass claims. Tests include bank-only route403, source/peer isolation, replay/revoke, true export file parsing, publisher/threshold/binding/immutability and actual Bank/AR/AP/WC fixtures. Browser uses synthetic Testing actors/source/scanner contracts only, retires its own actors/companies and retains immutable history. Existing local account/config/grants unchanged; no financial data seeded local/Production. No SAP/Gmail/scanner/live-UAT verification or Phase11/12/deployment implied.

Default selectors bound100, detail calculations bounded10000 before display slicing; XLSX/PDF limits above. No FX, no automatic multi-control mapping, no statutory/global closing certification, no contract SLA. Published policy activation needs a legitimate independent Admin; software does not create fake approvers. Operational data availability depends on existing verified snapshots.
