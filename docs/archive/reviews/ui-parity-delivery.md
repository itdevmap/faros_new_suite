> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Operational / simulation visual parity - 17 November 2026

User requests operational/Testing UI match simulation. Previously operational templates omitted V3 KPI tiles and icon tabs, used sparse forms and smaller control typography. Operational pages now reuse the actual simulation kpi-card component, with a shared operational-kpis wrapper and icon-tab component. Shared mint stylesheet aligns headers, panels, controls, tables, upload dropzone and responsive two-column tiles. Namespace-only filter form hides when global context already fixes its fields. The underlying operational forms, bindings, routes, pagination, progress and permissions remain authoritative.

Affected menus: Dashboard, Rekening Koran (upload, review and other tabs), Bank, AR/AP, Working Capital and Reports; SAP/Admin are related through shared layout/navigation only. No service/controller/business query, user grant, SAP source or schema changes. Operational values come exclusively from already scoped view data; no new query/provider/fixture calls. Counts label their actual meaning. Unknown balances remain Belum tersedia. WC baseline/actual/AR/AP/forecast/funding remain distinct; reviewed canonical images08/09 and fixture. Source switching and signed workflow audits remain in place.

## Verification

Final focused PremiumUiTest + GlobalSourceTest: **18 tests / 264 assertions PASS**,10.097s,68MB. Browser **83 PASS / 0 FAIL**,18 screenshots: comparative simulation/operational menus, same KPI surface, four real-data cards, icon tabs, source persistence, desktop/mobile sidebar clearance/no horizontal overflow, operational upload/review, CSRF and current revision on a canceled submit, Report Center, SAP/Admin navigation. No JS errors, nonlocal calls, automatic SAP sync or financial approval. Browser synthetic Testing identities retired with valid signed audit; own QA processes stopped. Existing8871 login200. Local audit valid,18 applied migrations. All form/action control tags unchanged in seven baselined views. Blade compile/PHP lint/Pint final PASS; Python browser script syntax PASS.

Initial iteration evidence is retained. First browser run exposed a Blade inline-php/block-php interaction in the new Dashboard KPI construction; converting the formatter to a normal explicit php block fixed it, and an explicit operational Dashboard regression assertion was added. Second browser run81/1 expected a revision field before submit, whereas existing global middleware inserts it in the capture phase. QA now verifies insertion during a canceled submit; the event never reaches upload handlers/server. All original security negatives remain. Pint initially found only line endings in the changed test; normalized and confirmed. No unrelated module/full application sweep run.

Evidence: docs/evidence/ui-parity/2026-11-17/verification-summary.json, phpunit-final.txt, browser/browser-results.json, visual-comparison.json, form-contract-check.json, final-static-checks.json and source archive/diff/hashes. Earlier failure logs are not final pass claims. No live financial UAT or Production certification is claimed. Preview business figures cannot be replicated as actual data; operational forms remain necessary for real actions.

## Data, relationships and audit

No table/column/FK/index/migration impact. Existing source isolation, signed view/action audit, credentials encryption, report hash, snapshot provenance and Testing single-actor opt-in remain unchanged. CSS/markup itself emits no business event. Local audit verified, no real bank master/import/approval/grant created by this task.

```mermaid
flowchart LR
    Context[Global source and existing permissions] --> Data[Scoped operational controller view data]
    Data --> Tiles[Shared V3 KPI card component]
    Data --> Forms[Existing operational forms and tables]
    Forms --> Guards[Existing CSRF revision and business guards]
    Preview[Local labeled simulation] --> Tiles
```

Manual: docs/guides/USER_MANUAL_UI_PARITY.md. Ctrl+F5, choose the same source using Terapkan Global, then navigate as usual. Rollback only owned view/stylesheet/component references using before.zip and source.diff after checking intervening changes; test additions remove only new assertions. Preserve all data/audit/migrations/concurrent work. No phase advancement or new approval gate is implied by this scoped UI request.


Dashboard correction: the component-only changes above did not match the overview structure. Superseded for Dashboard by DASHBOARD_LAYOUT_DELIVERY.md, with equal-viewport rectangle evidence. Other module styling remains.
