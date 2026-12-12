> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# UI-02 — visual comparison and verification

Primary [03-bank-statement-ocr-premium.png](../../ui-reference/03-bank-statement-ocr-premium.png),1672×941. Before/final use same Chrome viewport and deviceScaleFactor1, reduced-motion to remove transition timing. Additional1600×900,1440×900,1024×900,390×844 full-page screenshots test responsive behavior. Local [side-by-side/overlay](../../evidence/ui-02-v3/2026-11-16/comparison.html) compares reference/final and before/final. This is visual inspection plus DOM geometry, not an automated pixel-similarity score.

## Reference composition and corrections

| Region | Reference estimate | Implemented at1672×941 |
|---|---|---|
| Sidebar / topbar |268 /56px | Approved V3 shell268 /56px |
| Header |y56,84px high |y56,84px |
| Four KPI |y140,about94px |y140,94px |
| Six tabs |y245,36px |y245,36px |
| Workspace |about y294 to923 |y293 to923,630px |
| Inbox |about x280,455px wide |x280,454.328px |
| Detail / PDF |about x744,392px |x744.328,391.656px |
| Extraction / actions |about x1145,519px |x1145.984,517.016px |

Reference bounds are manually estimated image coordinates; actual bounds in final geometry.json. Small edge/rounding differences remain; no 100% pixel-match claim.

First browser58/58 passed but visual inspection found: tabs39px made workspace3px lower and body3px taller than941; the resulting scrollbar narrowed the layout15px. Tab padding corrected to36px and all desktop panels fit. Inbox row spacing/line clamping and attachment spacing refined to avoid unnecessarily crowded rows. Shared approved Dashboard/Bank preserved.

Native PDF iframe rendered a dark rectangle in headless Chrome despite valid sample bytes/load signal. Replaced default preview with explicitly labeled deterministic SVG facsimile from the same generated PDF text, kept native PDF toggle/new-tab/download and unchanged frame-security headers. Added actual image-decode and zoom checks; no claim that the dark native preview was successfully rasterized or that facsimile is executed OCR. Review run59/59 validated the first correction; final suite extends fold/zoom/native-mode and numeric-column mapping checks.

## Intentional differences from reference

- Source/context remains local SIMULASI, actual authenticated profile and snapshot16Nov; no hardcoded real CompanyDB/SAP connected status or invented permissions.
- KPI3 new,2 PDF review examples,5 mapping messages reflect available fixture, not reference12/5/8/36. Approved is unavailable, not an invented queue count. No prior-period deltas are manufactured.
- Eight messages are illustrative. First three addresses/files and financial examples come from existing demo; extra metadata is synthetic, not mailbox evidence. No email fetch button claims success; refresh actually reloads HTML, import/review/approve remain disabled.
- Extraction has3 source rows rather than412. Sample opening125m +15m credit −8.025m debit =131.975m closing. Unknown metadata and duplicates stay unavailable/unexamined; no false “0 duplicates” or complete-evidence badge. Confidence98% is illustrative, not measured OCR.
- Missing/structured attachments do not display another file's PDF/OCR results. CSV/XLSX uses mapping, never OCR. History and pipeline are examples/unprocessed, not live jobs/approved finance state.
- Lighthouse/city/icons share the accepted code-native V3 interpretation; exact raster/font/portrait assets are not available. Segoe UI/system font and synthetic document appearance differ aesthetically; human review remains needed.

## Tests and evidence

PHPUnit, browser counts and final cleanup are recorded in [JUnit](../../evidence/ui-02-v3/2026-11-16/phpunit.xml), [execution record](../../evidence/ui-02-v3/2026-11-16/phpunit.txt), and [final browser result](../../evidence/ui-02-v3/2026-11-16/after/browser-results.json). All existing auth/source/database/missing-actual/approval guards remain tested. New tests cover six tabs, invalid tab inputs, guest/inactive/production fixture exclusion, private samples/header preservation, arithmetic/unknowns, disabled business controls, absent mutation endpoints and no outbound/persistence.

**Final:52 PHPUnit tests/492 assertions PASS; browser63 PASS/0 FAIL with16 screenshots.** Before6/6 with3 screenshots, first58/58 and review59/59 retained. Dashboard and Bank before/final screenshot SHA-256 equality is verified alongside protected-source hashes.

Browser covers search/focus/combined filters/pagination, selected attachment context/missing metadata/no stale OCR, actual PDF and readable sample/zoom/native mode, every tab, header/required/duplicate/date/numeric mapping errors, sheet selection, metadata-only upload/error, blank and differing balances, disabled review/approval, illustrative history, real pending/single-flight/error/retry, responsive widths and mobile navigation, preserved Dashboard/Bank and later empty modules. No live SAP/mail/OCR/import, full WCAG/load or business-engine pass claimed.

Final context checks also verify that the PDF fallback download re-enables when returning from a missing/structured attachment to the PDF sample. Blank and arithmetic-overflow balances are rejected; inputs that are individually integers cannot bypass a computed-value safety check. These are local presentation checks, not backend financial validation.

Existing two tests changed only their presentation asset-scope expectation because UI-02 is newly authorized to reuse V3. No negative backend tests disabled or assertions removed to bypass a failure. One local PHPUnit invocation used the root directory instead of faros-app and could not find its executable; rerun from correct directory. This was a launcher-path error, not a failing PHPUnit test.

Before/first/review/final evidence is retained. Final hash audit checks source scope, all five actual migrations and separate reference migration, old fixtures/reference PNGs/evidence, secrets and private sample placement. QA processes and own synthetic testing identity are cleaned. Approval gate advances only on user instruction.

Initial delivery hash check found a Bank screenshot mismatch caused by a transient horizontal scrollbar after mobile emulation/native viewer. Source/layout files were unchanged and visual inspection isolated the scrollbar. That capture and audit are retained as bank-after-mobile-capture.png and delivery-validation-initial.json. Final helper captures protected Bank in a fresh desktop context before the mobile/PDF sequence, then still checks it after the sequence. This corrects screenshot conditions; it does not change Bank styles or weaken auth/financial negative tests.

## Screenshots

| State | Evidence |
|---|---|
| Before Statements | [Foundation](../../evidence/ui-02-v3/2026-11-16/before/02-statements-1672x941.png) |
| Final Statements | [1672×941](../../evidence/ui-02-v3/2026-11-16/after/02-statements-1672x941.png) |
| Missing/structured context | [No OCR](../../evidence/ui-02-v3/2026-11-16/after/04-spreadsheet-no-ocr.png) |
| Empty search | [Empty](../../evidence/ui-02-v3/2026-11-16/after/05-empty-search.png) |
| Mapping / error | [Mapping](../../evidence/ui-02-v3/2026-11-16/after/06-spreadsheet-mapping.png), [Invalid](../../evidence/ui-02-v3/2026-11-16/after/07-mapping-error.png) |
| Upload / correction | [Local metadata](../../evidence/ui-02-v3/2026-11-16/after/08-upload-local.png), [Local correction](../../evidence/ui-02-v3/2026-11-16/after/09-pdf-correction.png) |
| Approval / history | [Disabled](../../evidence/ui-02-v3/2026-11-16/after/10-validation-disabled.png), [Illustration](../../evidence/ui-02-v3/2026-11-16/after/11-history.png) |
| Async error | [Retry state](../../evidence/ui-02-v3/2026-11-16/after/12-request-error.png) |
| Responsive | [1600](../../evidence/ui-02-v3/2026-11-16/after/13-statements-1600.png), [1440](../../evidence/ui-02-v3/2026-11-16/after/13-statements-1440.png), [1024](../../evidence/ui-02-v3/2026-11-16/after/13-statements-1024.png), [390](../../evidence/ui-02-v3/2026-11-16/after/13-statements-390.png) |
| Preserved pages | [Dashboard](../../evidence/ui-02-v3/2026-11-16/after/01-dashboard-preserved-1672x941.png), [Bank](../../evidence/ui-02-v3/2026-11-16/after/03-bank-preserved-1672x941.png) |
