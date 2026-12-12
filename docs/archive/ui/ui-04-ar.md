> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# UI-04 — Rekonsiliasi AR V3

## 1. Authorization and reference

User “sudah ok lanjutkan proses berikutnya” accepts UI-03 and authorizes next V3 item UI-04 AR only. Target [04-ar-reconciliation-premium.png](../../ui-reference/04-ar-reconciliation-premium.png),1672×941. Business Phase2/7 and UI-05 AP remain gated. [Pre-code plan](ui-04-v3-plan.md) records audit, ownership, acceptance and rollback. Existing Laravel/Blade/local CSS/JS retained.

## 2. Component mapping

Accepted V3 sidebar268/topbar56, context/profile/reference, mint tokens, skyline/lighthouse and x-ui.card/kpi-card/status-badge/icon reused. New scoped AR CSS/module, AR view and insight partial implement four KPI/five tabs/three columns: invoice list, customer payment/allocation/evidence and aging/insight. No mockup raster replaces functional HTML. Shared v3-shell.js reused without source changes.

## 3. Route / view / data mapping

Existing GET `/workspace/ar` → WorkspaceController::show → existing module/tab validation → PremiumPreview + ArPreview → workspace/premium/ar → layouts/dashboard-v3. Controller change is a minimal AR-only presentation dispatch. Routes/config/auth unchanged. ArPreview reads private synthetic metadata only in local/testing and never calls DB, HTTP, SAP or settlement services. Production/missing presentation retains original workspace/module fallback. premium.js dynamically mounts ar-v3.js only for data-ar-v3, reading authenticated JSON_HEX-escaped ar-preview-data. Canonical tab keys Invoice, Incoming Payment, Credit Memo, Alokasi, Aging & AR-to-GL remain unchanged.

## 4. User flow

Login → AR → inspect subset/source/cut-off → filter/select invoice → inspect matching-customer candidate payment or unavailable/conflict state → adjust multiple invoice scenario → inspect total/remaining and aging → optionally save explicit browser scenario. Incoming Payment selects the sole available illustrative candidate; Alokasi shares the same scoped scenario; Credit Memo/AR-to-GL disclose missing backend evidence. No step settles an invoice or posts SAP.

## 5. User manual

Use existing account and launcher; no migration or seed required:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File ".\START_FAROS_APP.ps1"
```

Open http://127.0.0.1:8871 → Rekonsiliasi AR. Refresh browser once if assets remain cached.

1. Four KPI cover only five original invoice rows, not Dashboard's aggregate8.42b. Raw subset152m = current25m + overdue95m + unclassified/conflict32m. Due dates are new synthetic metadata; unapplied actual remains unavailable. Source snapshot16Nov2026 is not a verified SAP cutoff.
2. Invoice tab: search invoice/customer/raw or formatted amount; Filter opens customer/status/aging. Status means original fixture status. Chips reflect chosen customer/status.5/3 local rows per page; selection follows visible page. Empty results clear payment/allocation/ratio. Filters affect the list; KPI/aging cover the entire source subset at selected local cutoff, explicitly labeled “Seluruh subset”. Reset clears list filters; cutoff is separate.
3. Default PT ABC/IP-00045875m scenario includes AR-00123425m and AR-00123530m, total55m and remaining20m. Checkbox/“Tambah Alokasi” adds third AR-00123620m. Full75m gives zero remainder and100% scenario proportion; invoice source status stays Open. Payment is context, not added a second time to invoice total.
4. Remove via checkbox or ×; type raw integer rupiah. Blank, negative, fractions, exponent notation, unsafe integers, over-outstanding and over-payment totals are invalid; save is disabled and amounts say invalid. A deliberate numeric zero remains zero. Duplicate IDs, wrong customer/company/source/environment/CompanyDB/currency and after-cutoff records are rejected in browser scenario checks. These are not backend security or financial-engine acceptance.
5. Cut-off control changes local aging/source-date eligibility only and cannot exceed fixture snapshot. At3Oct only first two invoices are in the illustrative date range. If third invoice remains selected, it is shown as outside cutoff and save is blocked; it is not silently dropped or accepted. Before payment date, previous payment/candidates disappear. Empty/future/invalid cutoff gives error and unavailable totals. Source status/outstanding remain copied snapshot values; selecting an earlier date does not reconstruct historical SAP balances.
6. PT DEF has no candidate payment: previous ABC amount/invoices are cleared. PT GHI/AR-001238 has source status Settled and outstanding32m; displayed as a conflict and excluded from allocation/known aging. Its32m stays in unclassified raw subset rather than becoming zero. No auto-correction of source data.
7. Evidence links explain unavailable original SAP proof. Payment advice, bank/SAP proof and actual unapplied remain unverified/unavailable. No PDF or journal relationship is invented. Quality ring is allocated amount/payment amount, not engine confidence or proof of settlement. Top overdue shows only two available customers, not five fabricated ranks.
8. Simpan Draft Lokal writes LOCAL_AR_SCENARIO_ONLY to sessionStorage key faros.ar.synthetic-scenario.v1, separate from Bank's key. Same payload is idempotent; changed save overwrites that one browser scenario. In-memory history lists successful saves for the current page session/context; storage denial produces error without success/history increment. Full reload resets edits; stored bytes are not automatically restored into a financial draft or approved record.
9. Incoming Payment tab shows one illustrative candidate from existing Bank fixture; choose it to restore same-customer details. Alokasi shares the scenario. Credit Memo is unavailable, not zero. Aging & AR-to-GL shows local aging but SAP subledger, control GL, verified difference and approved snapshot all unavailable; approved export disabled.
10. Import Invoice, review and SAP evidence remain disabled pending real services/permissions/workflow. Refresh performs an authenticated local GET, never SAP sync. Existing partial navigation works Dashboard↔Statements↔Bank↔AR and across AR tabs. Pending/error/retry is truthful and prevents duplicate requests. Compact desktop rows keep actions and summary visible in shorter panels; tablet/mobile stack and tables scroll within their panel. Profile/logout and mobile drawer reuse accepted shell.

## 6. Permission requirements

Existing auth+active middleware protects all payloads; inactive/guest denied. ArPreview gates local/testing before reading metadata; production never receives fixture. Selectors do not create company grants. Future real AR requires scoped query/action policies, company_id/sap_data_source_id/environment/company_db identity, source currency/version/evidence, ar.view/draft/submit/review/approve and maker-checker separation. Browser checks are reversible presentation controls, not production authorization. There are no AR write/reconcile/approve endpoints to bypass into.

## 7. Data requirements / dictionary

Original PremiumPreview and premium-preview.json are unchanged. New resources/data/ar-preview.json contains only marked synthetic date metadata for existing IDs, provenance and payment date; no new finance amounts or real account data. ArPreview copies original invoice fields and incoming candidate IP-00045875m/PT ABC, adds scope labels (simulation/local, CompanyDB null, IDR), dates and conflict flag. It preserves Settled32m contradiction explicitly. No SAP credit memo/GL/actual unapplied is populated.

| Presentation field | Meaning / boundary |
|---|---|
| as_of | Original fixture snapshot; maximum local cutoff |
| source_on | Synthetic ISO interpretation of original October date, not fetched posting evidence |
| due_on | Explicit new synthetic due date; missing stays null |
| outstanding / status | Original row values, never changed by scenario |
| conflict | Settled with positive outstanding; blocks allocation/known aging |
| scope | Fixture company, synthetic-ar-local, simulation, null CompanyDB, IDR; no real grant |
| payment | Existing illustrative incoming candidate, evidence null |
| summary | Raw subset total/known current/overdue/unclassified; unapplied null |
| credit_memos / gl_balance | Null because service/snapshot absent |

Due dates30Nov,10Nov,10Oct,20Oct and null are synthetic and never precede the associated illustrative invoice dates. At16Nov:1–30 overdue75m,31–60 overdue20m, later buckets0 within this five-row illustration, unclassified32m. Current is due today or future, not an arbitrary invoice-age≤30 rule. Aging denominator is full raw subset152m, including explicitly unclassified amount. Top customer ABC50m, DEF45m. Future authorized backend must derive effective outstanding from payment applications, credit memos, internal reconciliations, currency and valid source evidence as-of; this UI does not implement that engine.

## 8. Loading / error / success states

Existing GET navigator has single-flight skeleton/aria-busy/disabled refresh, actual success, prior-data retention and error+retry. Search uses140ms debounce with real local busy opacity and focus preservation. Missing customer/payment/evidence, conflict row, empty list, invalid/future cutoff, amount violations and storage failures have text states. Local save is synchronous with idempotence; no fake timer/job completion. Escaped/textContent output; no optimistic Settled/Approved status.

## 9. Screenshots / comparison

[Visual report](ui-04-visual-comparison.md), [offline overlay and before/after](../../evidence/ui-04-v3/2026-11-16/comparison.html). Before/first/review/complete-review/final retained. All three accepted pages' before/final fresh desktop PNG SHA-256 equal. No100% pixel-match, production browser, full WCAG or load-test claim.

## 10. Tests and audit

64 PHPUnit tests/816 assertions PASS. Final browser75 PASS/0 FAIL with17 screenshots; baseline6/6 with4 screenshots, first/review6/6 each, complete review73/73 before two extra short-desktop action checks. Existing auth/source/testing-target/production/schema/approval guards retained. New ArV3Test covers five tabs/invalid keys, original data/conflict/nulls, guest/inactive/production/fallback, alternate fixture context, disabled missing-service controls, no persistence/HTTP and absent endpoints/private metadata.

Browser exercises allocation/remaining/proportion without source-status changes, invalid amounts, duplicate/wrong BP/company/source/environment/CompanyDB/currency and future cutoff guards, exact aging boundaries, wrong-customer clearing, conflict preservation, search/filter/page/cutoff empty states, all tabs, local save idempotence/storage error, GET loading/failure/retry/partial navigation, responsive and later unimplemented AP. Financial/business services are not claimed tested from presentation functions. Own synthetic test identity/events/sessions and QA PHP/Chrome processes cleaned; user8871/MySQL untouched.

## 11. Change log / relationships / migration impact

New AR view/insight partial, scoped CSS/module, private metadata, ArPreview, feature/browser tests and docs. Existing shared V3 layout adds only AR branch/nav/reference/module assets; controller minimal dispatch; premium.js AR mount; two tests' newly authorized asset expectations adjusted. CURRENT/DECISION/HANDOVER/index/matrix updated. [Exact file list/hash diff](../../evidence/ui-04-v3/2026-11-16/inventory-diff.json). Approved page views/CSS/JS, original fixture/adapter, routes/config/auth/models/migrations and previous evidence preserved.

```mermaid
flowchart LR
    F[Existing synthetic invoice and incoming candidate] --> A[Local/testing ArPreview]
    M[Private synthetic date metadata] --> A
    G[Existing auth and active middleware] --> R[Existing AR GET and tab allowlist]
    A --> R
    R --> V[Shared V3 shell and AR view]
    V --> B[Browser aging and allocation scenario]
    B --> S[Separate sessionStorage scenario]
    P[Production or missing fixture] --> E[Original module fallback]
```

No schema/migration/ERD change, no SAP/financial posting, allocation persistence, workflow, financial audit or business backend. Work audit is inventories, plan, decisions, tests and screenshots; local history is not immutable financial audit.

## 12. Handover / rollback

Read current gate/index/manual/comparison/results, do not repeat accepted UI-01/02/03 analysis. UI-04 delivered for visual approval; stop before UI-05 AP and business Phase2/7. Remaining real source permissions, payment/credit/internal reconciliation snapshots, as-of settlement, immutable approval/audit and production paging require separate authorization. Do not infer SAP live evidence or settlement from Bank status/scenario zero remainder.

Restore only owned existing files from [session backup record](../../evidence/ui-04-v3/2026-11-16/session.json); remove only new owned UI-04 sources after verifying resolved absolute workspace paths. Preserve approved work/evidence/references/fixtures. No DB reset/migration deletion/SAP rollback. No Git metadata/tool available; SHA inventory is audit, no commit claimed.
