> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# UI-03 — Rekonsiliasi Bank V3

## 1. Authorization and UI reference

User “sudah ok lanjutkan proses berikut nya” accepts UI-02 and authorizes UI-03 Bank only, following Master Prompt V3. Target: [02-bank-reconciliation-premium.png](../../ui-reference/02-bank-reconciliation-premium.png),1672×941. Business Phase2/6 and UI-04 remain unauthorized. [Pre-code plan](ui-03-v3-plan.md) records scope, ownership, acceptance and rollback. Existing Laravel/Blade/vanilla CSS/JS retained; no Node build/framework change.

## 2. Component mapping

Accepted V3 sidebar268/topbar56, context/profile/reference and mint tokens reused. Four x-ui.kpi-card components, existing icon/card/status-badge and reusable v3-shell.js. New scoped Bank CSS/module and existing Bank view implement transaction list, filters, candidate/evidence sections, allocation table, remaining difference, relationship disclosure and insight cards. No raster mockup is embedded as the functional workspace. Skyline/lighthouse are the previously accepted code-native SVGs.

## 3. Route and view mapping

Existing GET `/workspace/bank` → WorkspaceController::show → workspace/premium/bank → layouts/dashboard-v3. Controller, routes and config are unchanged. Existing server module/tab allowlists run first. Canonical keys remain Matching, Transfer, Selisih & Issue, Bank-to-GL, Laporan. Transfer has separate Antarbank/Antarperusahaan subselectors within its existing tab, preserving the Laporan feature without inventing new routes. `premium.js` mounts bank-v3.js only for data-bank-v3; Dashboard/Statements mount independently. Original generic module fallback remains in production or absent fixture.

## 4. User flow

Login → Bank → inspect source disclosure/KPI → filter/select mutasi → inspect illustrative payment and invoice candidates → add/remove/edit local invoice amounts → inspect remaining difference and unknown evidence → save browser scenario if valid. No stage changes financial status. Transfer examples show separate identity questions; Issue/Bank-to-GL/Laporan show honest backend-unavailable states.

## 5. User manual

Run the existing launcher, then open http://127.0.0.1:8871 and use your existing account:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File ".\START_FAROS_APP.ps1"
```

1. Open Rekonsiliasi Bank; refresh browser once if older assets remain. Company/snapshot come from fixture; source remains local and SAP disconnected. Selectors are disabled because actual company/source grants do not exist.
2. Matching opens eight synthetic transactions. Search description/reference/signed or formatted amount; Filter opens status, direction and inclusive date range. Reset clears filters. Select8/5 per page; selection follows visible records. Empty search clears detail/candidate/amounts rather than retaining another mutasi.
3. Default SIM-BANK-1 is75m with AR25m+30m selected, total55m and remaining20m. This partial starting scenario follows the reference journey; the prior view started with all three selected. Existing complete-allocation capability remains: check the third invoice or Tambah Alokasi to reach75m. No change to the fixture's Review status.
4. Uncheck an invoice or use × to remove it; edit raw integer rupiah in the amount field. Blank, negative, fractions, exponent notation, unsafe integers, over-invoice and over-bank totals are rejected. Zero is a deliberate numeric zero. Invalid input disables Save and replaces totals with an error, never a false zero. Candidate IDs are unique; payment amount is contextual and never added to invoice totals.
5. Open “Skor contoh96% · alasan” for the fixture's reasons. This is not a measured engine score. Invoice link gives an unavailable-evidence explanation. Actual SAP evidence button is disabled; no invented PDF, journal, payment relationship or new SAP transaction.
6. Simpan Draft Lokal stores one explicit LOCAL_SCENARIO_ONLY payload in sessionStorage, using the existing scenario key. The same unchanged save is idempotent. A changed save overwrites that one browser scenario; in-memory history records successful saves for this mounted session/context. Storage denial produces an error, no success/history increment. No automatic restoration as an approved match or backend draft; refreshing/reopening a full page resets presentation edits. Existing browser scenario bytes are not migrated into financial records.
7. SIM-BANK-3 uses outgoing120m and AP40m/35m/45m; allocation uses absolute bank magnitude with outgoing direction kept visible. SIM-BANK-7 Holding200m has no candidate; it must not reuse PT ABC invoices. Missing values stay unavailable, not zero.
8. Transfer tab → Antarbank shows100m reference TRFINT001; Antarperusahaan shows200m HLDPMO01 as an illustrative holding-related record. Counterparty company/account, intercompany pair, approval, GL evidence and consolidation elimination remain unverified. This does not include draft holding funding as available cash.
9. Ajukan Review, Tandai Issue, Import Mutasi and Lihat Bukti SAP remain disabled with reasons. Selisih & Issue, Bank-to-GL and Laporan do not fabricate persisted issues, reconciled balances or approved exports. Review/approval requires future backend permission/workflow/evidence, not browser arithmetic.
10. Refresh performs an actual authenticated GET of the local fixture. Pending blocks duplicate requests; failure keeps prior data and offers retry. Tabs and Dashboard↔Statements↔Bank use existing partial navigation. Mobile drawer has focus return/inert hidden navigation; tables scroll within their own panel on narrow screens. Reference information and actual profile/logout remain available.

## 6. Permission requirements

Existing auth+active middleware protects all preview payloads; guests/inactive users cannot receive them. PremiumPreview gates local/testing before fixture read. Production retains original empty views. Source selector does not imply company authorization. Future real Bank queries/actions need company_id/sap_data_source_id/environment/company_db isolation, view/draft/submit/review/approve/issue permissions, maker-checker separation, optimistic version/evidence checks and immutable snapshots. No new financial endpoint exists; disabled UI cannot be bypassed into an implemented mutation.

## 7. Data requirements and truth boundaries

Unchanged resources/data/premium-preview.json and PremiumPreview adapter. Source provenance is retained. Eight transactions: matched3/review3/unmatched1/transfer1; quality3/8=37.5%. Transfer is included in denominator and separate category, not silently classified Matched.12.5m Bank-to-GL card is an existing illustrative KPI, not recomputed GL evidence.96% and reasons are existing candidate metadata, not engine output. Historical deltas, tolerance, duplicate count, ledger balance, cutoff verification and verified SAP journal relation remain unknown.

Future authorized data: scoped bank account/statement row/fingerprint and original evidence; signed currency amount and dates; payment/journal/invoice source identity and lineage; available outstanding as-of cutoff; duplicate/overlap results; bank GL mapping; versioned allocation group and concurrency-safe remainder; reviewer/approver/issue owner and audit snapshot. Integer IDR browser checks are presentation only, not the future DECIMAL backend matching engine or UAT.

## 8. Loading, empty, error and success states

GET uses existing single-flight skeleton/aria-busy/disabled refresh and status/error+retry with prior data preserved. Search uses140ms local debounce and actual list busy opacity; focus retained. Empty search, reversed date range, missing candidate/evidence, invalid allocation and browser storage error have explicit text. Local save is synchronous with double-submission guard/idempotence; success states exactly where data went. No timer claims a processing/import/matching job completed. User content is escaped/textContent.

## 9. Screenshots

See [comparison and screenshots](ui-03-visual-comparison.md) and [interactive local overlay](../../evidence/ui-03-v3/2026-11-16/comparison.html). Before/first/review/failed attempt/final retained. Approved Dashboard and Statements before/final PNG SHA-256 are equal at the same fresh desktop viewport. No100% similarity or complete accessibility/performance claim.

## 10. Tests and audit coverage

57 PHPUnit tests/612 assertions PASS; final browser62 PASS/0 FAIL,14 screenshots. Existing auth/testing-target/production/no-SAP/no-schema/approval negatives retained. New Bank feature coverage: all tabs/invalid input, asset isolation, source amounts/context, guest/inactive/production/missing-fixture, no services/persistence/endpoints. Browser covers actual view behavior, arithmetic negatives/duplicate and foreign document guards, draft idempotence/storage error, all tabs, filters/date/page/empty, partial navigation, GET pending/failure/retry, desktop/mobile and unimplemented AR destination.

Work audit is the plan, source hashes, docs, JUnit/browser results, screenshots and decisions. Browser scenario history is not an immutable financial audit. Test identity/events/sessions and only owned QA PHP/Chrome processes are cleaned in guarded testing DB; user8871/MySQL and real accounts untouched. No credentials printed or committed.

## 11. Change log and data relationships

Existing Bank two-column view → V3 three-column workspace; shared shell parameterized for Bank without changing accepted page appearance; guarded Bank dynamic mount; two presentation test expectations updated for newly authorized assets. New scoped CSS/module, BankV3Test/browser helper, docs/evidence. Exact paths/hashes: [inventory diff](../../evidence/ui-03-v3/2026-11-16/inventory-diff.json). No adapter/JSON/controller/routes/config/auth/matching service/migration changes; no new tables or ERD/data-dictionary changes.

```mermaid
flowchart LR
    F[Existing private synthetic JSON] --> G[Local/testing PremiumPreview gate]
    A[Existing auth and active middleware] --> R[Existing Bank GET and tab allowlist]
    G --> R
    R --> V[Shared V3 shell and Bank view]
    V --> B[Browser filters and invoice scenario]
    B --> S[sessionStorage local scenario only]
    P[Production or missing fixture] --> E[Original empty module fallback]
```

## 12. Handover and rollback

Read current phase/index/plan/comparison/results before continuing. UI-01 and UI-02 accepted. UI-03 delivered for visual approval; stop before UI-04 AR or business Phase2/6. Real engine, evidence, granular scope permissions, SoD/workflow, audit and source snapshots remain separately gated work. No SAP connection has been verified.

Restore only owned existing files from [session backup record](../../evidence/ui-03-v3/2026-11-16/session.json); remove only newly owned UI-03 files after verifying absolute workspace paths. Preserve earlier evidence/accepted pages/references/source fixtures. No migration reset, schema rollback or SAP operation. Workspace has no Git metadata/tool; audit uses SHA inventories, not a claimed commit.
