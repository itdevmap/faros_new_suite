> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# UI-06 — Working Capital V3

## 1. Authorization and references

User “sy ok, lanjutkan ke proses selanjutnya” accepts UI-05 AP and authorizes next V3 item UI-06 only. [Plan written before coding](ui-06-v3-plan.md). Main composition [V3 image06](../../ui-reference/06-working-capital-premium.png), with canonical mint/budget-detail references [image08](../../../assets/ui/08-working-capital-weekly-budget-light-green.png) and [image09](../../../assets/ui/09-working-capital-budget-detail-light-green.png). All1672×941. Business Phase2/9 remains unauthorized; stop before UI-07 SAP.

## 2. Component mapping

Reuse accepted sidebar268/topbar56, context/profile, lighthouse/skyline, local mint design system and x-ui card/KPI/status/icon. New scoped WC view/insight/CSS/module implements four KPI, nine tabs, large weekly table above chart/account/funding panels, right coverage/variance/risk/recommendation column. Budget detail uses separate form/baseline columns. Existing Laravel/Blade/local CSS/JS retained; no raster as UI or framework replacement.

## 3. Route / view / data mapping

Existing auth+active GET `/workspace/working-capital` → original module/tab allowlist → PremiumPreview + WorkingCapitalPreview → workspace/premium/working-capital → V3 shell. New adapter reads private working-capital-preview.json only after local/testing gate; no DB/HTTP/SAP/approval/forecast service. Original PremiumPreview supplies unchanged weeks/funding/cutoff/snapshot. New JSON copies only original demo AR/AP plans, cutoff accounts and source rules. Production/missing fixture retains original module empty view. premium.js mounts wc-v3.js only for data-wc-v3; other page mounts preserved. No new route/config/auth/business endpoint.

## 4. User flow

Login → Working Capital → choose synthetic company/week → inspect opening/budget/forecast and missing actual → inspect account quality → budget input scenario separately from baseline → inspect AR/AP plans → forecast/funding/Budget vs Actual → unavailable approved report. Tab navigation uses actual authenticated partial GET. No action approves a budget, requests a bank transfer, updates SAP, or creates finance records.

## 5. User manual

Use existing account and app; no seed/migration/build:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File ".\START_FAROS_APP.ps1"
```

Open http://127.0.0.1:8871 → Working Capital & Budget Mingguan. Refresh once if assets remain cached.

1. Ringkasan starts PMO/W47. Cutoff15Nov2026, actual as-of16Nov, Monday–Sunday Jakarta. Source opening8.45b, budget AR1.2b/AP1.6b, projected ending8.05b. Baseline budget, selected plan, actual and forecast are separate concepts even where fixture values coincide. Five-week table is entire company subset; selected focus changes KPI/insight/highlight, not row population.
2. Click a week row to Budget Mingguan detail, or change focus dropdown. The company filter is only synthetic presentation, not access grants. Source contains PMO, COMPANY_B/C and four accounts, not thirteen operational companies. PMO alone has weekly budget/forecast. Other company/group missing budget/forecast remains unavailable; no stale PMO input values or redistribution. Weekly budget bank label is all accounts/company aggregate; no invented bank allocation.
3. Budget Mingguan has browser-only AR/AP integer inputs and required reason (max300). Only source Draft examples editable; W46 Approved/W49 Review locked. Approval and reforecast/version buttons disabled. Blank/negative/fraction/exponent/unsafe numbers invalid; explicit zero valid. Reset restores source input and blank reason. Inputs never overwrite baseline/plans/actual/forecast.
4. Simpan Skenario Lokal stores `LOCAL_WC_BUDGET_SCENARIO_ONLY` in `faros.wc.synthetic-budget.v1`, separate from Bank/AR/AP. Identical payload is idempotent; changed save overwrites one sessionStorage scenario. Successful saves add in-memory context history; storage denial shows error without success/history increment. Full reload resets edits/history; saved bytes are not automatically restored as financial budget. This is not durable versioning or audit.
5. Saldo Cut-off: PMO BCA5.45b+Mandiri3b are VERIFIED **fixture** labels, not verified operational bank balances. COMPANY_B BNI balance null/last-known1.2b is PROVISIONAL; eligible opening stays unknown until explicit opt-in. Opt-in affects only local opening illustration and never creates verified status or forecast without complete plans. Changing company resets opt-in. COMPANY_C BRI MISSING stays unknown, never zero. INVALID_MASTER is explained/tested as ineligible; fixture has no invented row for it.
6. Bank dropdown filters only account rows; company-aggregate budget/forecast/KPI are not reallocated by bank. Company subtotal remains labeled company eligible opening. Group shows all four rows and known subtotal8.45b explicitly **not total group**. Provisional/missing/FX/source evidence/elimination incomplete; group opening/forecast remain unknown even with provisional opt-in.
7. Rencana AR has two November W47 rows750m/450m, gross1.2b; probability90%/80% yields1.035b weighted illustration. Source forecast uses gross plan, no hidden weighting. Rencana AP has1b/600m, High/Normal priorities, total1.6b. These plan IDs differ from October AR/AP reconciliation rows; no assumed lineage or settlement. Search is local/debounced, document click shows context and evidence unavailable. W48+ aggregate source plans exist, but per-document rows are unavailable; not fabricated from budget.
8. Forecast displays original five-week roll-forward ending8.45→8.05→7.70→7.25→6.95b. Funding contribution is source zero;500m W48 proposal still Draft and excluded. No operationally approved funding/bank evidence exists. Minimum cash/free cash/verified shortfall remain unavailable, not automatically safe. No consolidation sum without source completeness/elimination.
9. Funding Holding shows original HOLDING→PMO500m W48 Draft, not cash available. Request/approval disabled. Approval alone would still not prove cash disbursement. Bank/SAP clearing and intercompany elimination need future services. No sender/receiver double counting into group forecast.
10. Budget vs Actual uses original baseline. W46 actual AR1b/AP1.4b: AR variance−200m (actual−budget), AP variance+200m (budget−actual). Positive AP variance means less spending, potentially delayed payment, not automatically efficiency. W47+ actual/variances unavailable; no zero bars or false realization. Coverage20%=1/5 fixture weeks with both actual fields, not93.2% confidence/performance/approval or operational account coverage. Chart bars are budget/actual with actual only W46; dashed line is forecast, single miliar-IDR axis.
11. Laporan says approved operational snapshot/export unavailable; source Approved label is not a real user's approval. Refresh is local authenticated GET, never SAP sync. Loading/skeleton/disabled refresh/single-flight/error-retained-data/retry/success reflect real GET. Mobile/tablet stack; tabs/large tables scroll locally; budget inputs stack on mobile. Empty/error/provisional/source limitations have text labels. No fake long-job progress.

## 6. Permission requirements

Existing auth+active middleware protects all fixture HTML. Guest/inactive denied; production gate before reading metadata. No company grant or permission implementation from browser filters. Future WC requires company/source/environment/CompanyDB/currency query isolation, view/draft/submit/review/approve/override_provisional/request_funding/approve_funding/export separately; maker cannot approve own budget. Current provisioning gives no financial rights. No new business POST endpoint to bypass. UI locks/arithmetic are presentation, not production enforcement.

## 7. Data dictionary / calculation requirements

| Field | Source / meaning |
|---|---|
| scope | Fixture company, synthetic-wc-local, simulation, CompanyDB null, IDR only |
| as_of / cutoff | Original PremiumPreview snapshot16Nov/cutoff15Nov, not verified evidence |
| weeks | Original5 weekly rows/values/statuses/nulls unchanged |
| budget_ar/ap | Original weekly baseline; not an approved operational version |
| planned_ar/ap | Original aggregate forecast plans; independent of budget input |
| actual_ar/ap | Historical synthetic W46 only; current/future null |
| status | Original Approved/Draft/Review fixture; separate from absent real workflow |
| cutoff_accounts | Four original demo rows; raw null preserved, last-known separate |
| ar_plan / ap_plan | Two original November document rows each; expected dates/probability/priority |
| funding | Original500m Draft W48; not available cash |
| minimum_cash / free_cash / verified_operational_balance / approved_budget_version / financial_audit | Null because real evidence/services absent |

JS presentation checks historical actual by end<as_of, preserves numeric0, requires safe integer IDR for scenario and arithmetic. Ending uses opening+plannedAR−plannedAP with source funding0. Unexpected nonzero unverified funding/missing plan input yields unavailable rather than fabricated inclusion. Scope mismatches, invalid master and partial group not eligible. Source date boundaries/roll-forward validated in browser. Future backend uses DECIMAL and evidence/version provenance, overlap/dedup/actual coverage/FX/transfer elimination; none is implemented by JS tests.

## 8. Loading / states / performance boundary

Real GET navigator already handles pending/skeleton/single-flight/success/failure/retry. Local plan search140ms marks busy and preserves focus; empty clears stale document context. Input/save is synchronous, no fake job/progress. Invalid amounts/reason, locked baseline, storage errors, unknown balance/plans/actual and incomplete group explicit. Bounded fixture5 weeks/4 accounts/4 plan rows only; no 1k/10k/100k or P95 production benchmark. Future real large datasets need server paging/filter/index/query policies. No new worker/queue or dependency.

## 9. Screenshots and comparison

[Visual report](ui-06-visual-comparison.md), [offline reference/before/after overlay](../../evidence/ui-06-v3/2026-11-16/comparison.html). Main/reference1672×941; responsive1600/1440/1024/390 and mobile budget captured. Five accepted-page fresh desktop before/final PNG hashes equal. First/review/intermediate failures retained; no exact raster, production-browser or full WCAG claim.

## 10. Tests / audit evidence

79 PHPUnit tests/1406 assertions PASS; final browser98 PASS/0 FAIL,25 screenshots. Baseline/first/review8/8 each are smoke checks only. WorkingCapitalV3Test adds eight tests for all tabs, source/null/funding/account/plan preservation, auth/inactive/production/fallback/context, disabled real actions, absent financial persistence/HTTP/endpoints and private metadata. Existing no-schema/source/auth/testing-target/approval negatives retained. FoundationTest's old empty-shell expectation updated only for authorized local presentation, with extra production per-tab empty fallback assertions and all unknown-tab/route negatives preserved.

Browser exercises nine tabs, row drilldown/week/company/bank filters, budget vs plan separation, numeric/reason/scope/locked baseline guards, idempotent save/storage errors/reset, provisional explicit opt-in/reset, missing/invalid/group/null/zero safety, source roll-forward/week boundaries, AR gross/weighted/AP priorities, plan search/empty/context, draft funding exclusion, BvA null/variance/coverage, report disabled, real GET pending/error/retry/single-flight, five-page partial navigation, responsive/subtotal visibility/mobile budget/profile/drawer and unchanged UI-07. These are presentation tests, not business Phase09 settlement/forecast/approval acceptance.

Evidence retains initial Chrome setup file-read readiness failure (0 checks, clean teardown; retry loop corrected), sanitized foundation placeholder regression, completed92/0 browser review, stronger desktop96/2 and97/1 runs, and98/0 paint review before final compositor capture refinement. Compact spacing/range corrections supersede failures without relaxing checks. Own QA test identity/events/sessions/PHP/Chrome cleaned; user8871/MySQL/accounts untouched.

## 11. Changed files / relationships / migration impact

New WorkingCapitalPreview, private JSON, working-capital/wc-insights views, wc-v3.css/js, feature/browser QA and three UI docs/evidence. Existing WorkspaceController WC-only dispatch; shared V3 WC branch/nav/reference; premium.js mount; three presentation tests' newly authorized expectations; CURRENT/DECISION/HANDOVER/index/matrix. [Exact source diff/SHA](../../evidence/ui-06-v3/2026-11-16/inventory-diff.json). Accepted five-page views/assets, original adapters/fixtures, auth/routes/config/models, all five migrations/references/historical evidence preserved.

```mermaid
flowchart LR
    F[Original weeks and funding fixture] --> A[Local/testing WorkingCapitalPreview]
    M[Private copy of original accounts and plans] --> A
    G[Existing auth and active middleware] --> R[Existing WC GET and tab allowlist]
    A --> R
    R --> V[V3 shell and WC view]
    V --> B[Browser source presentation and budget scenario]
    B --> S[Separate sessionStorage scenario]
    P[Production or unavailable preview] --> E[Original empty fallback]
```

No table/schema/migration/ERD change; dictionary above is presentation data only. No SAP writes, durable financial record, approval/workflow/version/snapshot, immutable financial audit or business service. Work audit is docs/hashes/tests/screens; local history is not finance audit.

## 12. Handover / rollback

Read current gate/index/manual/comparison/results; do not repeat accepted UI-01–05 analysis/setup. UI-06 ready for visual approval; **stop before UI-07 SAP and business Phase2/9**. Future real WC must implement approved immutable budgets/revisions, source-scoped actual/settlement/evidence, bank reserve/FX, complete13-company coverage/elimination, granular permissions/SoD/financial audit and production pagination independently. Never promote fixture Approved/VERIFIED or draft funding to operational evidence.

Restore only owned existing files from [scoped backup/session](../../evidence/ui-06-v3/2026-11-16/session.json); remove only WC-owned new sources after resolved absolute workspace path verification. Preserve accepted work/references/fixtures/history. No DB reset/migration deletion/SAP rollback. No .git/tool; SHA inventory is audit, no commit claimed.
