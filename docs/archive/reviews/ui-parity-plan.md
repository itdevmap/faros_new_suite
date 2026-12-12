> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Simulation / operational visual parity ? 17 November 2026

Authority: user asks all operational/Testing UI to match simulation quickly. Scope: shared V3 shell and operational presentation only; affected menus Dashboard, Rekening Koran, Bank, AR, AP, Working Capital and Reports. SAP/Admin retain accepted shell, checked through shared navigation. Preserve latest intake scan/auto-parse/review/Testing single-actor and concurrent work. Entry18 migrations applied; Git unavailable. No migration, services/controller/financial query/grant/SAP changes.

Ownership: new shared operational visual CSS and summary/tab components; narrow layout asset include; operational view header/tab/KPI markup. Existing forms, action attributes/routes, progress, server pagination, validation and source isolation retained. Unknown balances remain unknown. Source names and simulation labels remain truthful. Existing signed action/view audit retained; no new business audit event for CSS/markup.

Acceptance: operational/Testing uses simulation geometry, mint cards, four KPI tiles, icon tabs, matching type/buttons/table spacing and responsive layouts. Functional upload/review forms remain enabled according to actual rights and preserve CSRF/global revision. No preview data in operational/Production. Working Capital tabs retain distinct baseline/actual/plan/forecast/funding and exact evidence rules. Focused tests: PremiumUiTest and GlobalSourceTest; browser compare preview/operational menus, upload/review/tab controls, mobile no overlap, JS errors, no automatic SAP calls. Expand only for concrete failure. No full suite by default.

Rollback: revert only owned view/CSS deltas using before.zip and hashes; do not overwrite subsequent edits. Remove new include/components only with their owned references. Preserve DB/session/audit/SAP versions; no schema rollback. Deliver evidence, screenshots, guide and handover; no phase transition.
