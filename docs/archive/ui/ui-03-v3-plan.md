> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# UI-03 V3 — plan before implementation

User approval “sudah ok lanjutkan proses berikut nya” accepts delivered UI-02 and authorizes the next V3 item, UI-03 Bank, image02. Business Phase2/6 and UI-04 remain gated. Existing Laravel/Blade/local CSS/JS and existing authenticated Bank route are retained.

## Audit and scope

Existing Bank has eight isolated local/testing transactions, two illustrative payment candidates and six invoice examples, browser allocation checks and sessionStorage scenarios. No Bank tables, engine, scoped financial policies, evidence repository or approval service exist. Current two-column premium view differs from target three-column composition. Reuse approved V3 shell/tokens/cards, original PremiumPreview and JSON without changing source amounts/statuses. Four KPI: matched3, review3, unmatched1, bank difference12.5m (illustrative, not calculated Bank-to-GL evidence). Matching quality3/8=37.5%, transfer1 shown separately; duplicates/evidence/journal remain unknown.

## Ownership

Existing owned: Bank view, shared dashboard-v3 layout (Bank branch only, approved pages unchanged visually), premium.js guarded Bank mount, PremiumUiTest and DashboardV3Test presentation expectations, CURRENT_PHASE/DECISION_LOG/HANDOVER_LOG, docs/ui index/matrix. New owned: scoped bank-v3.css, bank-v3.js, BankV3Test, UI-03 browser helper, plan/manual/comparison and evidence. No controller/routes/config/auth/adapter/fixture/migration changes. Source hashes and scoped backups recorded in docs/evidence/ui-03-v3/2026-11-16/session.json. No Git metadata/tool available; do not claim commit.

## Acceptance

1. Three columns, reference sidebar268/topbar56, four KPI, tabs, transaction filters/list, detail/candidates/allocation/evidence and insight panel; screenshot1672×941, compare/fix, responsive1600/1440/1024/390. Preserve approved Dashboard and Statements captures.
2. Existing canonical tabs remain; Transfer presents separate antarbank/antarperusahaan selectors inside existing tab, Laporan retained. Filters/search/date/direction/pagination/selection clear stale detail when empty. Holding has no invented candidate. Fixture status never changes through browser arithmetic.
3. Multiple invoice add/remove/amount controls, integer IDR, missing/negative/fractional/unsafe/over-invoice/over-bank checks. Payment and invoice totals are alternatives, never added together. Remaining zero means arithmetic only. Existing local-scenario save remains explicit sessionStorage only, idempotent, with failure feedback; no financial approval shortcut.
4. Review, issue, SAP evidence and posting unavailable controls explain absent backend/permissions. GET loading/skeleton/error/retry/success/single-flight, local filter busy state, empty/no-candidate and validation feedback. No remote service requests or financial persistence.
5. Full guarded test suite, targeted browser evidence and cleanup. Work audit via inventories/docs/results/screens, not fictitious financial audit. User manual, data/permission/state contracts, before/first/final comparison and handover. Stop for UI-03 review before UI-04.

## Rollback and migration impact

Restore only owned existing files from session backup; remove only new owned files after verifying resolved absolute workspace paths. Keep all earlier evidence, accepted pages, source fixtures and references. No schema/migration/ERD changes, DB reset or SAP rollback. Relationship: unchanged private JSON → local/testing PremiumPreview → existing auth+active Bank GET → shared V3 shell → browser scenario. QA uses own guarded testing identity/port/processes and cleans only its rows; user8871/MySQL remain running.
