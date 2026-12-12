> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# UI-06 Working Capital V3 — before coding

Latest user “sy ok, lanjutkan ke proses selanjutnya” accepts UI-05 and authorizes next V3 UI-06 only. Business Phase2/9 and UI-07 remain gated. Existing Laravel/Blade/local CSS/JS, auth/active GET and nine canonical tabs retained. No business services/schema/SAP/auth replacement.

## Audit and ownership

Read mandatory docs, architecture, Phase09/manual/prompt as future contract, Master V3, tokens, source fixture and images06/08/09. Existing Working Capital is an empty module shell. PremiumPreview has W46–50, cutoff15Nov, snapshot16Nov, draft funding500m W48; demo weekly fixture has four cutoff rows and two AR/AP plans each. No budget/forecast/evidence/approval/company-grant/finance audit services. Existing5 migrations only, no Git root/tool; SHA inventory and scoped backup in evidence/ui-06-v3/2026-11-16/session.json. Preserve all accepted sources/fixtures/evidence.

Existing owned: WorkspaceController WC-only dispatch, shared dashboard-v3 WC assets/nav/reference branch, premium.js guarded WC mount, two asset-scope tests, CURRENT/DECISION/HANDOVER/index/matrix. New: WorkingCapitalPreview, private working-capital-preview JSON copied from existing demo fixture, working-capital view/partials if needed, wc-v3.css/js, WorkingCapitalV3Test, scripts/ui06-v3-browser-check.py, plan/manual/comparison/evidence. No routes/config/auth/financial migrations or accepted page assets.

## Acceptance and data boundaries

1. Image06 main composition1672×941: accepted268 sidebar/56topbar, four KPI/nine tabs, wide weekly table, lower cashflow/account/funding panels and right insight/risk/actions. Images08/09 determine mint and budget-detail hierarchy; code-native components/SVG, no framework/raster replacement. Inspect first/final, fix observed differences; responsive1600/1440/1024/390. Five accepted-page PNG/source preservation.
2. All nine existing tabs work: Ringkasan, Saldo Cut-off, Budget Mingguan, Rencana AR/AP separately, Forecast, Funding Holding, Budget vs Actual, Laporan. Week/company selectors are synthetic UI filters, not company grants. Only fixture companies/accounts supported; group incomplete,13-company operational coverage not fabricated. No invented per-bank budget distribution; weekly company aggregate clearly labeled.
3. Original five weeks/source statuses/values preserved. W47 opening8.45b, budget1.2/1.6b, planned1.2/1.6b, ending8.05b. W46 actual1/1.4b, variances−200/+200m. W47+ actual null, coverage1/5, future actual not zero. Blank/missing fields stay unknown; deliberate zero displayed zero. Monday–Sunday Jakarta dates, actual as-of16Nov explicit.
4. Cutoff account VERIFIED fixture ≠ verified live evidence; PROVISIONAL last-known1.2b opt-in scenario only, MISSING unknown, INVALID_MASTER distinct unsupported/not invented. Group known partial8.45b is not total; no verified group projection, FX conversion or silent partial summation. Per-bank cutoff view only; plan/forecast remain company aggregate. Minimum cash/free cash/shortfall unknown without reserve, not declared safe.
5. Budget detail offers browser-only integer AR/AP draft scenario with reason; historical Approved and Review source examples locked, no bypass to business approval. Store separately/idempotently with storage errors; original baseline unchanged. Budget edits never change plans/actual/forecast. No local Approved status or business persistence. Future reforecast/version/SoD immutable audit remain unavailable.
6. Rencana AR/AP show existing two selected rows/expected dates/probability or priority independently. Do not equate these November plan IDs with October AR/AP subset. W47 AR gross1.2b vs probability-weighted1.035b shown transparently, baseline forecast uses gross plan, no hidden weighting. Absent plans for other weeks not recreated from budgets; baseline aggregate plans already in original weeks clearly sourced.
7. Forecast roll-forward uses original eligible illustrative opening + planned AR−planned AP+included funding0;500m Draft excluded, not spendable cash. Existing fixture chain validated; local presentation arithmetic not business engine. No cross-company transfer double count; group projection unavailable rather than adding receiver+sender/draft.
8. Auth/local-testing/production/fallback/no-SAP/no-financial-mutation tests preserved. GET skeleton/busy/single-flight/success/error/retry, local empty/invalid/storage error/idempotence; no simulated async success. Search/page/local filters bounded fixture only; production server paging/RBAC deferred.
9. Delivery:12 mapping/manual/data/permissions/states/tests/limitations/migration/relationships/rollback sections, exact diff/hash/evidence, screenshots/reference overlay, CURRENT/DECISION/HANDOVER/index updated. Stop before UI-07.

## Rollback

Restore only owned existing files from scoped session backup; remove only new WC-owned files after resolved workspace path checks. Preserve accepted work, original fixture/reference/history; no DB reset/migration delete/SAP rollback. Work audit is docs/hashes/tests/screens; session history is not financial audit. QA own testing identity/port/processes only; preserve user8871/MySQL/accounts.

Ownership refinement before test edit: existing FoundationTest asserts every WC tab remains an empty shell. UI-06 authorizes local/testing content. Back up/own only this presentation assertion change; retain tab/unknown-route negatives, assert WC presentation locally, and additionally assert original per-tab empty wording in production. No auth/schema/source/approval negatives removed. Initial failure retained sanitized without HTML/CSRF.
