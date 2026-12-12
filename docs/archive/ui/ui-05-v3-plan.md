> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# UI-05 AP V3 — scope before coding

Latest user “sudah ok, lanjutkan proses berikutnya” accepts UI-04 and authorizes next V3 item UI-05 AP/image05 only. Business Phase2/8 and UI-06 Working Capital remain gated. Existing Laravel/Blade/local CSS/JS and authenticated AP route retained; no new business module or framework.

## Audit / scope

AP is a generic authenticated shell with five canonical tabs. No AP settlement/approval service, financial tables, snapshot/evidence repository, duplicate checker, discount terms or holding clearing. Original fixture has five AP rows totaling163m and a120m outgoing candidate OP-000789/PT Supplier XYZ. Settled+25m is a source conflict: retain/flag, exclude from allocation and known aging, never silently zero. Add private synthetic due/source-date metadata only. Current85m + overdue53m + unclassified25m =163m at16Nov; actual unapplied unknown. Default allocation40+35+45=120m/remaining0 is browser scenario, not Paid. Due-soon within7days contains2 bills/85m from synthetic dates. Discount/duplicates/holding proof unknown.

## Ownership / impact

Existing owned: WorkspaceController AP-only view dispatch after current guards; dashboard-v3 layout AP branch; premium.js AP-only mount; PremiumUiTest/DashboardV3Test newly authorized asset expectations; CURRENT/DECISION/HANDOVER/index/matrix docs. New owned: ApPreview, private ap-preview metadata JSON, premium/ap and ap-insights views, ap-v3.css/js, ApV3Test, scripts/ui05-v3-browser-check.py, UI-05 plan/manual/comparison/evidence. Reuse accepted V3 components/shell; adapt AR presentation patterns into separately scoped AP files so accepted AR assets remain unchanged. No shared financial engine, new routes/config/auth/schema/migrations or old fixture/adapter changes. Scoped backups/hashes at evidence/ui-05-v3/2026-11-16/session.json; no Git metadata/tool.

## Acceptance

1. Reference1672×941: four KPI/five tabs/three columns, sidebar268/topbar56, bill list/payment-allocation/quality-due-soon-discount-risk-tips. Compare first/final and fix observed differences; responsive1600/1440/1024/390. Preserve all four accepted-page screenshots/source.
2. Canonical Tagihan/Outgoing Payment/Credit Memo/Alokasi/Aging & AP-to-GL keys unchanged. Search/vendor/status/aging/due-soon/page/cutoff, selection/context/empty, all tabs functional as truthful preview. No stale XYZ payment on other vendor; Settled25m conflict preserved. Private metadata dates clearly synthetic and source amounts/statuses unchanged.
3.120m outgoing amount is positive payment magnitude with direction explicit; multiple bill allocation40/35/45, editable partial/full, add/remove/reset example, remaining difference/proportion; no payment+bill double count or automatic settlement. Guard blank/negative/fraction/exponent/unsafe/over-bill/over-payment, duplicate/wrong vendor/company/source/environment/CompanyDB/currency and cutoff. Unknown cutoff blocks save; future source rows/payment excluded. Browser guards are presentation, not security/business engine acceptance.
4. Explicit separate browser draft/idempotence/storage failure and local history. Real review/evidence/import/credit/approved-export disabled. Discount/dupe/GL/actual unapplied/holding clearing unavailable, not invented counts or zero. Due-soon drilldown uses synthetic dates; never equate Bank Matched/Holding bank payment with subsidiary AP Paid.
5. Real GET loading/skeleton/single-flight/error/retry/success; debounced local busy/focus, empty/errors, mobile drawer and accessible labels. No fake async processing or financial/SAP request/persistence.
6. Guarded PHPUnit/browser checks and QA cleanup, exact file/hash evidence, twelve mapping/manual/contracts/screens/test/limitations deliverables, relationship diagram (no ERD/table change), updated phase/decision/handover and approval request. Stop before UI-06.

## Rollback / audit

Restore only owned existing files from session backup; remove only new AP-owned sources after checking resolved absolute workspace paths. Preserve accepted work/references/source/old evidence. No migration/DB reset or SAP rollback. Data relationship: original AP/payment fixture + private date metadata → local/testing ApPreview → existing auth+active AP GET → V3 view → browser scenario only. Work audit is docs/hashes/test/screens, not financial audit history. QA uses own guarded testing identity/port/processes, cleans only its rows; user services/accounts untouched.
