> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- V2_CURRENT -->
> **Status 19 November 2026:** Seluruh B1-B8 disetujui tertulis dan telah dikerjakan; lihat daftar source final. [Penyerahan aktual](delivery-v2.md), [panduan](user-guide-v2.md), [ERD](implemented-data-model.md). Isi di bawah dipertahankan sebagai audit/rancangan PHASE A bertanggal 18 November, bukan status runtime terbaru atau permintaan approval ulang.
<!-- /V2_CURRENT -->

# 16 — Concrete implementation scope for approval

**Amendment18November2026: user has now approved all B1–B8 and delegated routine decisions.** Execute sequentially under [PHASE_B_PLAN](phase-b-plan.md), with technical acceptance between stages and no further per-slice permission. The PHASE A approval-wait paragraphs below are retained as the original review subject/history, superseded by this written authorization. Production deployment and SAP business writes remain excluded.

**PHASE A complete; PHASE B NOT STARTED / scope approval pending.** User authorized finishing the work while asleep. Master prompt sections22/24 explicitly require the completed audit/scope to be reviewed before implementation; the six business clarifications do not approve unseen migrations/state-machine changes. No runtime file changed by this task. Recommended first approval is **B1 only**, then review evidence and move sequentially. Do not treat the whole table as blanket authorization.

## Ordered slices and gates

| Slice | Concrete output / acceptance | Migration / special gate |
|---|---|---|
| B1 — CSV inventory and pipeline visibility | Exclusive row dispositions/provenance, counts, failed rows visible, no fake zeros;1k/990+10/shape/multiline/dedup/overlap negatives; accepted staged vs approved canonical explicit | Proposed statement_import_rows only; no changed financial approval eligibility or automatic approval/backfill of real rows |
| B2 — source contracts and bounded discovery basis | Metadata-confirmed payment→JE/cash identity, coverage and minimum projection, server-readable candidate basis, source/window ±7 without silent sync expansion | No new SAP endpoint until actual Testing metadata contract proved. Optional indexed projection proof/schema separately reviewed if necessary; DP/composite unsupported remains BLOCKED |
| B3 — exact matching/recommendations/reservations | Durable current state per approved canonical row; bounded batch queue; eligible unique exact→provisional MATCHED; score explanation/no reliable vs incomplete; no double reservation/final allocation | Proposed run/result/current/candidate/reservation/rule-version sidecars; same adapter integrated into all manual/auto entrypoints before activation; Production disabled |
| B4 — coverage, Command Center and premium workspace | Matrix/queue/filters/assignee/aging, daily/monthly coverage, individual actions with source context; targeted six-KPI master composition and preserved existing financial info | Proposed expectation/task tables; deadlines default NOT_CONFIGURED until configured; visual scope review preserves accepted identity and WC tabs |
| B5 — individual/batch review/approval | Durable batch run/item outcomes using same case services; threshold/identity/version/residual per item; partial-result truth and idempotency | Proposed batch envelope/items; retain atomic approve+snapshot. New durable reject/pre-finalization/reopen states require explicit additional state-machine contract |
| B6 — AR/AP evidence extension | Verified source allocation/DP/credit/history contracts, separate menus shared core, accurate unknown/open/partial/settled/aging | BLOCKED for unsupported live semantics until source contract verified. Never relax overapply or pretend recent snapshot gives historical balance |
| B7 — WC and report consumption | Reuse nine WC tabs/approved classification/cutoff/budget baseline; changes only if direct input contract needs adapter | No default WC schema change; raw-reader budget limitations assessed if touched; no provisional match counted as finalized actual |
| B8 — measured performance / final regression / handover | Declared test hardware and15k/month/10users synthetic load; all30 master topics executed or transparently BLOCKED; actual Testing UAT/user visual review | Production/deployment remains separate approval; no load/correctness certification from fixtures alone |

## File impact proposal, not edits performed

| Slice | Existing files likely extended after recheck | New proposed files / responsibility |
|---|---|---|
| B1 | `Services/Parsing/{StatementParser,CsvAutoMapper,SourceExtractor,StatementParsing,StatementValidation,StatementWorkflow,StatementEvidence}.php`, `Http/Controllers/{ParsingController,IntakeController}.php`, canonical statements/inbox/parse-progress views, existing intake/scanner handoff only if necessary | `Models/StatementImportRow.php`, row-inventory service, one additive migration, focused inventory/HTTP tests; parser profile/counters contract |
| B2 | `config/sap.php`, `Services/Sap/{SapClient,SapSync,SapSnapshotBuffer}.php`, `Services/Reconciliation/{SnapshotEvidence,FinancialEvidenceProjection}.php`, SAP controller/view only if explicit read requested | Typed source relationship validator / economic identity adapter; metadata contract tests; optional materialized projection requires separate reviewed design |
| B3 | `Services/Reconciliation/{BankReconciliation,ReconciliationWorkflow}.php`, `Http/Controllers/BankReconciliationController.php`, `routes/web.php`, `Services/GlobalSourceContext.php` model scope list if new models registered | Matching run/result/current/candidate/reservation/rule models, deterministic discovery/scoring service, one queue job, small controller/status endpoints, additive grouped migrations, concurrency tests |
| B4 | `config/faros.php`, `Services/PermissionCatalog.php` only approved new rights, `Support/{DashboardPage,OperationalDashboard,FinancialPage}.php`, canonical dashboard/bank/filter views, `layouts/dashboard-v3.blade.php`, local bank/dashboard CSS/JS | CommandCenter read model, task/expectation services/models/controllers, proposed additive migrations, focused UI/coverage/source tests |
| B5 | Existing Bank/document transition controller/services + ApprovalPolicy only where contracts require | Batch run/item models/service/controller, two additive tables, eligibility/partial-failure/SoD/race tests |
| B6 | `Services/Reconciliation/{DocumentSettlement,ArReconciliation,ApReconciliation}.php`, projection/config and document page/controller, existing AR/AP tests | Only evidence-proven source adapters; no parallel settlement ledger; precise source fixtures without PII |
| B7 | `Services/WorkingCapital/{CashEvidence,CashWorkflowService,CashReportService}.php`, `Services/Reporting/{ManagementReports,ReportCenter,ReportRegistry}.php` **only if a direct dependency changes** | Focused boundary tests; no gratuitous UI/model rewrite |
| B8 | Exact query/job/index files identified by measurements; standalone scoped benchmark harness and evidence/manual | No unrelated refactor, framework replacement or destructive migration |

All runtime paths above are under `faros-app/app/` unless config/routes/resources/public/tests indicated. Exact ownership/hash baseline must be refreshed per slice; this is an impact proposal, not permission to overwrite every listed file. Authentication, SAP write guard/TLS policy, encryption keys, historical immutable payloads, Production gates and canonical UAT history remain protected.

## Approval subject

Review B1's source inventory table + compatibility/visibility behavior, additive schema and focused tests first. Later B slices depend on evidence and separate written gate. Eleven normalized sidecar tables in [03](03-multi-company-bank-architecture.md) are a target design, not an approved migration bundle. Unresolved statement deadlines/calendars/no-movement policy can remain unconfigured; no extra user answer is required to finish PHASE A safely. Optional projection, approved-period corrections and independent finalization endpoint are excluded unless concretely scoped later.

No real SAP posting, Production deployment, auto financial approval, grant creation or mutation of actual SMA matches is requested by this approval subject.
