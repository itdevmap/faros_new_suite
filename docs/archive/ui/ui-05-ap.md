> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# UI-05 — Rekonsiliasi AP V3

## 1. Authorization and reference

User “sudah ok, lanjutkan proses berikutnya” accepts delivered UI-04 AR and authorizes next V3 item UI-05 AP only. Target [image05](../../ui-reference/05-ap-reconciliation-premium.png), 1672×941. Business Phase2/8 and UI-06 remain gated. [Pre-code plan](ui-05-v3-plan.md) records audit, ownership, acceptance and rollback. Existing Laravel/Blade/local CSS/JS retained; no replacement backend/framework.

## 2. Component mapping

Accepted V3 sidebar268/topbar56, fixture context/profile, mint tokens, lighthouse/skyline and x-ui card/KPI/status/icon components reused. Isolated AP view/insight partial/CSS/module implement four KPI, five tabs and three columns: vendor bills; outgoing payment/evidence/allocation; allocation quality/due-soon/discount/risk/tips. Functional HTML replaces the empty AP shell. No mockup raster used as interface.

## 3. Route / view / data mapping

Existing authenticated GET `/workspace/ap` → WorkspaceController existing module/tab guards → PremiumPreview + new local/testing ApPreview → workspace/premium/ap → shared dashboard-v3 shell. Minimal AP-only presentation dispatch, guarded dynamic mount in premium.js. Canonical keys remain Tagihan, Outgoing Payment, Credit Memo, Alokasi, Aging & AP-to-GL. Production/missing presentation retains original workspace/module fallback. No route/config/auth/financial service changes.

Shared shell identifies the module through `request()->route('module')`: Dashboard's child view uses a `$module` loop variable, so that variable cannot reliably identify the active route. Regression testing caught and corrected this while preserving approved page views/assets.

## 4. User flow

Login → AP → inspect fixture subset/cut-off → filter/select tagihan → inspect same-vendor outgoing candidate or unavailable/conflict state → adjust multiple allocation → inspect total/remaining/proportion → optionally save a browser scenario. Due-soon link opens existing Tagihan route with a date filter. Credit Memo/AP-to-GL disclose absent evidence. No step pays a bill, approves a draft or posts SAP.

## 5. User manual

Use the existing account and launcher; no migration, seed or build needed:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File ".\START_FAROS_APP.ps1"
```

Open http://127.0.0.1:8871 → Rekonsiliasi AP. Refresh once if old assets are cached.

1. KPI cover only five original AP rows: total163m=current85m+overdue53m+unclassified25m at16Nov2026. This is separate from Dashboard5.18b aggregate. Due dates are synthetic metadata; actual unapplied remains unavailable.
2. Search by bill/vendor/raw or formatted amount. Filter opens supplier/status/aging/due-soon; status is original source status. Five/three rows per local page, selection follows visible page. Empty clears payment/allocation/proportion. KPI/due-soon/aging cover the full subset at selected cut-off; list filters do not change the portfolio denominator. Reset clears filters; cutoff is separate.
3. Default PT Supplier XYZ/OP-000789120m scenario allocates AP-00210140m + AP-00210235m + AP-00210345m. Total120m, remaining0, proportion100% are a browser scenario, never Paid or verified matching confidence. Payment amount is context, never added again to bill total.
4. Remove via checkbox/×, add via Tambah Alokasi, or edit raw integer rupiah. Remove AP-002103 →75m allocated/45m remaining/62.5%. Isi Alokasi Contoh refills eligible source outstanding deterministically; it does not run a matching engine. Source Open/Partial/Settled remains unchanged.
5. Blank, negative, fraction, exponent, unsafe integer, over-bill and over-payment amounts show errors and disable save. Deliberate zero remains zero. Duplicate IDs, wrong vendor/company/source/environment/CompanyDB/currency and future source dates are rejected by browser presentation functions; they do not implement backend policies.
6. Cut-off is local eligibility/aging only, not verified historical SAP balance. At5Oct, AP-002103/source6Oct is excluded from list; if already allocated it remains visibly outside cutoff and blocks save. Before payment date4Oct no stale payment/candidates remain. Future/blank/invalid cutoff shows unavailable/error, not zero. Earlier cut-off does not reconstruct historical outstanding/status.
7. PT Vendor Karya has no candidate: XYZ payment disappears. PT Logistik Prima/AP-002105 preserves source Settled+25m conflict, ineligible and unclassified. No silent zero/correction. A bank payment or Holding payment alone does not prove subsidiary AP Paid; source evidence and intercompany clearing remain unavailable.
8. Due-soon is inclusive cutoff through cutoff+7days from synthetic due dates, excluding conflict. At16Nov: two bills/AP-002101+AP-002103,85m, one supplier. Link filters the existing Tagihan route. Discount terms/benefits, duplicate-check results and holding clearing are unknown, not invented savings or counts.
9. Simpan Draft Lokal stores `LOCAL_AP_SCENARIO_ONLY` in sessionStorage key `faros.ap.synthetic-scenario.v1`, separate from Bank/AR. Identical save is idempotent; changed payload overwrites that one browser scenario. In-memory history lists successful saves in current context. Storage denial yields error without success/history increment. Full reload resets edits; stored bytes are not restored into financial records.
10. Outgoing Payment selects the single illustrative candidate; Alokasi shares the scoped scenario. Credit Memo is unavailable rather than zero. Aging tab shows local aging/top available overdue suppliers; SAP subledger/control GL/verified difference/approved snapshot unavailable. Import/evidence upload/review/SAP evidence/approved export disabled. Refresh is an authenticated local GET, never SAP sync. Pending/error/retry/success and single-flight behavior reuse the accepted navigator.

## 6. Permission requirements

Existing auth+active middleware protects payloads; guest/inactive denied. ApPreview gates local/testing before reading metadata; production gets no fixture. Disabled source selectors do not grant company access. Future real AP requires query/action permissions, company_id/sap_data_source_id/environment/company_db isolation, currency/source version/evidence, ap.view/draft/submit/review/approve and maker-checker separation. No new write/reconcile/approve endpoints exist. Browser guards are presentation, not production authorization.

## 7. Data requirements / dictionary

Original PremiumPreview/premium-preview.json unchanged. Private ap-preview.json adds only explicitly synthetic dates/provenance for existing IDs. ApPreview copies original AP amounts/statuses and existing outgoing candidate, adds scope/conflict/dates; no DB/HTTP/SAP/settlement access.

| Field | Meaning / boundary |
|---|---|
| as_of | Original fixture snapshot16Nov2026; maximum local cutoff |
| source_on | Synthetic ISO interpretation of original October dates; not posting evidence |
| due_on | Synthetic due date, missing stays null |
| outstanding / status | Original source values; scenario never updates them |
| conflict | Settled with positive outstanding; blocks allocation/known aging |
| scope | Fixture company, synthetic-ap-local, simulation, null CompanyDB, IDR; no real grant |
| payment | OP-000789120m existing illustrative outgoing magnitude; evidence null |
| summary | Raw subset/current/overdue/unclassified; actual unapplied null |
| credit_memos / gl_balance / discount_terms / duplicate_check / holding_clearing | Null because real evidence/services absent |

At16Nov: AP1/3 due20/21Nov current85m; AP2/4 due10Nov/20Oct overdue53m in1–30 bucket; AP5 due missing/conflict25m unknown. Current means due today/future. Aging denominator163m includes unknown. Top overdue XYZ35m and Vendor Karya18m; no fabricated five-vendor ranking. Future backend must calculate effective as-of outstanding using applications/credit/internal reconciliations/currency/source evidence; this UI does not implement that engine.

## 8. Loading / error / success states

GET navigation has real skeleton/aria-busy/disabled refresh/single-flight, success, retained previous data on failure, retry. Search140ms debounce marks real local busy state and preserves focus. Missing payment/evidence, conflict, empty filter, invalid cutoff/amount and storage errors have explicit text. Save is synchronous/idempotent without fake jobs. Output is escaped/textContent; no optimistic Paid/Approved status. Responsive panels stack, allocation table scrolls locally; tested1600/1440/1024/390 without horizontal body overflow. Short desktop preserves summary/actions without sticky overlap.

## 9. Screenshots / comparison

[Visual report](ui-05-visual-comparison.md), [offline before/after/reference overlay](../../evidence/ui-05-v3/2026-11-16/comparison.html). Baseline, initial failures, first/review and final retained. Four accepted pages' before/final fresh desktop PNG hashes equal. No exact raster, production browser, WCAG or load-test completion claim.

## 10. Tests and audit

71 PHPUnit tests/1043 assertions PASS; final browser80 PASS/0 FAIL with19 screenshots. Baseline7/7 with5 screenshots; first/review7/7 each are smoke checks only. ApV3Test covers five/invalid tabs, source preservation/conflict/nulls, auth/inactive/production/fallback/context, absent financial writes/HTTP/endpoints and private metadata. Existing negative auth/source/test-target/approval/schema guards retained.

Browser covers full/partial/zero/invalid allocation, duplicate/vendor/scope/cutoff guards, exact aging boundaries, no source-status changes/payment double counting, no stale payment, due-soon drilldown, all tabs, local save idempotence/storage failure, filters/search/page/empty, actual GET pending/single-flight/error/retry, partial navigation, drawer/profile/guide, responsive and unchanged UI-06 shell. These are presentation checks, not a financial-engine suite. Own QA identity/events/sessions and PHP/Chrome processes cleaned; user8871/MySQL untouched.

Intermediate failures are retained honestly: Dashboard route identity regression1/2assertions; browser mount hook smoke5/1; first extended run18/10 after copied dataset names diverged from AP attributes; second extended run78/2 due short-desktop action clipping. Corrected route identity, sidebar hook/tab URLs/CSS identifiers, AP dataset/session status keys, test vendor labels and compact spacing. Final executed80/0 supersedes these; old evidence is not overwritten.

## 11. File impact / relationships / migrations

New ApPreview, private metadata, AP view/insight partial, scoped CSS/JS, feature/browser QA and three UI documents/evidence. Existing WorkspaceController AP dispatch, shared layout AP branch plus route identity fix, premium.js guarded mount, two presentation asset expectations, CURRENT/DECISION/HANDOVER/index/matrix. [Exact changed/new file and SHA audit](../../evidence/ui-05-v3/2026-11-16/inventory-diff.json). Four accepted views/CSS/JS, original adapters/fixtures, routes/config/auth/models, all five migrations and historical evidence preserved.

```mermaid
flowchart LR
    F[Original AP and outgoing candidate fixture] --> A[Local/testing ApPreview]
    M[Private synthetic dates] --> A
    G[Existing auth and active middleware] --> R[Existing AP GET and tab allowlist]
    A --> R
    R --> V[V3 shell and AP view]
    V --> B[Browser aging and allocation scenario]
    B --> S[Separate sessionStorage scenario]
    P[Production or missing fixture] --> E[Original empty fallback]
```

No schema/migration/ERD change, SAP posting, financial persistence, immutable finance audit, workflow or engine. Work audit is plan/inventories/decisions/tests/screenshots; browser history is not financial audit.

## 12. Handover / rollback

Read current gate/index/manual/comparison/results; do not repeat accepted UI-01–04 analysis. UI-05 awaits visual approval; **stop before UI-06 Working Capital and business Phase2/8**. UI-06 after approval must revisit weekly budget architecture, images08/09, V3image06 and fixture; Budget Mingguan, Budget vs Actual, Rencana AR/AP, Forecast, Saldo Cut-off, Funding Holding stay distinct. No authorization for that work in this delivery.

Future AP permissions, evidence, effective as-of settlement, holding clearing, persistence, immutable audit/workflow and production paging need separate authorization. Restore only owned existing files from [session backup](../../evidence/ui-05-v3/2026-11-16/session.json); remove only AP-owned new files after absolute-path checks, preserving accepted work/evidence. No DB reset, migration deletion or SAP rollback. No .git/tool available; SHA inventory replaces commit evidence.
