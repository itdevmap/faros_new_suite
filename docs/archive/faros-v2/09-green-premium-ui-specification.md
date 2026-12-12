> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- V2_CURRENT -->
> **Status 19 November 2026:** Mint-green/lighthouse dipertahankan; screenshot responsif sintetis disediakan. [Penyerahan aktual](delivery-v2.md), [panduan](user-guide-v2.md), [ERD](implemented-data-model.md). Isi di bawah dipertahankan sebagai audit/rancangan PHASE A bertanggal 18 November, bukan status runtime terbaru atau permintaan approval ulang.
<!-- /V2_CURRENT -->

# 09 — Green Premium UI specification and visual review

Design only; no Blade/CSS/JS/assets modified or fresh browser screenshot captured. Inspected [master image](../../ui-reference/01-dashboard-premium%281%29.png), [budget08](../../../assets/ui/08-working-capital-weekly-budget-light-green.png), [budget09](../../../assets/ui/09-working-capital-budget-detail-light-green.png), [tokens](../legacy/ui-design-tokens.md) and synthetic budget JSON. [Visual evidence index](../../faros-v2/evidence/visual-reference.html) labels references and historical captures explicitly.

## Preserve identity and canonical roots

Existing `layouts/dashboard-v3.blade.php`, `workspace.pages.*`, Support page providers, `public/css/*-v3.css` and local JS own the presentation. Preserve lighthouse FAROS logo/sidebar illustration/buildings, forest green sidebar, mint/white surfaces, current fonts/icons/shadows/borders/spacing/hover/active/responsive conventions. No new UI framework, navy sidebar, logo generation/replacement or theme rewrite.

Canonical tokens: bg #f1faf4, surface #ffffff, sidebar #164b3b, primary #158454, primary-soft #e8f7ef, border #d5e9df, text #17372d, muted #5d776c, success #12814e, warning #a36a17, error #c54652. Existing V3 variables may be aliases; align named tokens locally rather than mass replacing accepted CSS. Semantic warnings use text/icons as well as color.

Header retains Perusahaan, source/CompanyDB, periode, SAP B1 Read Only, notifications and profile. Never hardcode source/PMO/Z_PMI2 from illustrations. Source changes choose data, not a different UI root. Unknown values, errors and empty states retain the same panel/table shell with truthful labels.

## Concrete visual delta requiring scope review

The currently inspected `01-dashboard-premium(1).png` is 1672×941 and shows **six** cards: Rekening Bank, Statement Masuk, Total Transaksi, Auto Matched, Perlu Review, Unmatched. Existing `premium-dashboard.css` explicitly preserves an accepted four-card composition, and the canonical Dashboard has cash/AR/AP/budget/closing information. Therefore prior available-source UI parity does not prove V2 master parity.

Proposed targeted V2 Dashboard/Bank Command Center composition: six monitoring KPIs, Bank/AR/AP progress + My Tasks, auto-match trend + company statement coverage, then existing WC/alerts/activity. Keep existing financial cash summary and closing readiness through an equally accessible Ringkasan Keuangan/detail tab; do not remove them or redefine historical reports. Stage shared-shell changes with Dashboard/Bank/Reports/source-switch regression; avoid broad whole-layout rewrite. Default behavior and tab placement belong in approval of B4; no unilateral replacement during PHASE A.

Master labels/numbers/91.9% targets are illustrative, not actual evidence or agreed business thresholds. `FAROS_V2_UI_Reference.png` was not found in repository/available attachment; secondary reference unavailable. This does not block documenting feature layout from the prompt and existing references. No pixel-perfect or actual-source V2 acceptance claim.

## Matching Workspace

Desktop: left compact server-side company/account/date/status/type filters; center pageable transaction table; right evidence/recommendation panel. Columns checkbox/date/description/debit-credit/amount/matching status/workflow status/candidate/score/action; monetary digits aligned and long descriptions wrap. Selection retains source/period and accessible focus. Match/alternative/save-review/assign/escalate open in-place detail where practical; state-changing actions await server confirmation and expose errors.

Tablet: collapsible filter and right drawer. Mobile390px: stacked detail/drawer, labeled table scrolling if needed, no hidden mandatory controls/overflow of page. Include keyboard navigation, labels, aria-busy/live progress, skeleton/pending state, real queued progress, empty/no-candidate distinction, retry preserving scope, 403/409/stale source and offline error. Disable duplicate submission while pending; no optimistic approval.

## Visual QA plan

Capture same viewport/master dimensions before/after, plus1366/1024/390; compare sidebar/logo/lighthouse/buildings/header/cards/grid/spacing/typography/icons/active states. Cover loading/error/empty/long content/large counts/paging and every touched tab/action. Actual SMA Testing screenshots are separate from isolated synthetic 13-company/60-account captures. Record exact source build/hash/time; screenshots preceding a final CSS change are not final acceptance.

Existing historical screenshot galleries: [Dashboard actual audit](../../evidence/dashboard-operational-verification/2026-11-18/index.html) and [SMA readiness](../../evidence/sma-reconciliation/2026-11-18/index.html). They are earlier task evidence, not newly produced by this audit or proof of V2 six-card layout/matching.
