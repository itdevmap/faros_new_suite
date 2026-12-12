> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# UI-02 — Rekening Koran V3

## Authorization and reference

User approved Dashboard with “dashboard sudah ok, lanjutkan proses selanjutnya”. This accepts UI-01 and authorizes next UI item: **UI-02 Rekening Koran**, image `docs/ui-reference/03-bank-statement-ocr-premium.png` (1672×941). UI-03 Bank and backend business Phases2/4/5 remain gated. The existing Statements workspace is used; no new project/framework/business module.

Audit, ownership, acceptance and rollback were written before code in [UI_02_V3_PLAN.md](ui-02-v3-plan.md). Existing code has auth, active-user checks and six allowlisted Statements tabs, but no email connector, upload endpoint, OCR/parser, statement storage, granular company permissions or approval services. Visual delivery must not be read as those capabilities being implemented.

## Route / view / component mapping

| Layer | Mapping |
|---|---|
| Route | Existing GET `/workspace/statements`, auth+active, unchanged routes/config tab allowlist |
| Controller | Existing WorkspaceController::show, minimal Statements-only view dispatch after original module/tab validation |
| Data | Existing PremiumPreview supplies shell context; new StatementPreview only reads private synthetic resources in local/testing; no DB/client/job |
| View | workspace/premium/statements.blade.php and statements-workspace.blade.php; original workspace/module retained as production/missing-fixture fallback |
| Shared shell | Existing layouts/dashboard-v3 parameterized for Statements active state/notice/module/CSS; approved Dashboard view/CSS/JS unchanged |
| Shared visuals | Existing x-ui.card/kpi-card/status-badge/icon; new statements-icon adds mail/upload/scan/grid icons without changing approved icon source |
| Behavior | Existing premium.js GET navigator, Statements-only dynamic mount; new statements-v3.js plus reusable v3-shell.js |
| Styling | Approved V3 tokens/CSS reused; statements-v3.css loaded only in Statements shell |
| Samples | resources/data/statement-preview.json and private resources/fixtures/statements PDF/CSV/XLSX/SVG; deterministic generator scripts/build-ui02-fixtures.py |

Canonical tab keys remain Email Inbox, Upload Manual, PDF OCR Review, Spreadsheet Mapping, Review & Approval, Riwayat. Labels show CSV / Excel Mapping, Validasi & Approval and Riwayat Import where appropriate. No route aliases or approval workflow changes. V3 tab links use the existing premium GET navigation, not the foundation tab-loader selector.

## User flow and manual

Run the existing launcher from root:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File ".\START_FAROS_APP.ps1"
```

Open http://127.0.0.1:8871, login with your existing account, choose Rekening Koran and refresh browser if needed. No new account, setup, migration or seed is required. Phase1 account CLI remains available; see [foundation manual](../guides/user-manual-foundation.md).

1. **Email Inbox:** eight synthetic messages, three marked Baru. Search sender/subject/attachment; search is debounced140ms with actual local busy state and retains focus. Filter status/bank/format, reset, choose8/5 rows per page. Only the selected message and its attachment context appear in details. Empty filters clear previous selection, PDF, identity, score and extraction.
2. Select an attachment radio. PDF sample A01 has actual generated PDF bytes plus a vector facsimile from the same text source. A03 and other missing samples show unavailable fields/results rather than reusing A01. Structured CSV/XLSX shows a Mapping prompt and no PDF/OCR score.
3. **Preview PDF:** default readable vector page is explicitly labeled as a synthetic facsimile, not a rasterized bank original or executed OCR. Zoom Lebar/100%/125% affects the page. PDF toggles browser native viewer; ↗ opens the actual synthetic PDF on a new tab. Native PDF rendering was dark in local headless Chrome; the vector preview and PDF download remain available. No frame-security headers were weakened. Unsupported/missing native rendering is not claimed verified.
4. Available download buttons create browser Blob URLs for private sample bytes. Disabled attachment-download buttons mean no file sample is available. Example CSV/XLSX downloads are available in Mapping. Samples contain reserved example addresses, masked synthetic account and conspicuous simulation text; not business evidence.
5. **PDF OCR Review:** fixture extraction has three transactions, opening125m, credits15m, debits8.025m, closing131.975m. Score98% and low-confidence annotations are illustrative. Duplicate/security/evidence checks remain “Belum diperiksa”, not zero/pass. Local correction accepts integer balances, rejects blank/noninteger/unsafe values, and reports a difference; it saves nothing and changes no fixture/import/approval state. The note is transient browser input only.
6. **Upload Manual:** choosing a file shows filename, size and extension only. PDF/CSV/XLS/XLSX names are accepted for metadata display; unsupported extension gets an error. Content is not read, uploaded, parsed, malware-scanned or stored. The actual upload/process button stays disabled. Client metadata is not a server-security validation.
7. **CSV / Excel Mapping:** choose one fixture sheet, header flag, date format and six columns: date/reference/description/debit/credit/balance. Browser checks missing/duplicate mappings, integer money-column types and date format. Success explicitly says display checks only, no parser/import or saved template. CSV/Excel is never OCR'd. Biaya is a separate example sheet, not appended to Transaksi or silently double counted.
8. **Validasi & Approval:** display Received→Parsed→Validated→Reviewed→Approved for Reconciliation. Only synthetic file availability is stated; processing stages remain unavailable. Submit/review/approve disabled until actual evidence, permissions, versioning and separation-of-duties backend exist. Approved intake is not Bank Matched or SAP posting.
9. **Riwayat Import:** examples only, explicitly not audit/job history. No import rerun/delete or autoapproval. Real audit history is not deleted or modified.
10. Refresh reloads fixture through real GET; it does not fetch email, OCR, import or synchronize SAP. Sidebar collapse/mobile drawer, notices, reference information and real profile/logout reuse V3 patterns. Dashboard↔Statements and Statements tabs navigate without full reload; other foundation destinations stay existing links.

## Permission / data contract

Existing server auth+active middleware protects all sample payloads. Production and non-local/testing adapter gate returns null; missing/invalid fixture safely falls back to the original module empty view. No company/source grants are simulated: company/as_of come from existing context, source stays local, SAP disconnected, selectors disabled. Actual company/query/action permissions must be implemented in a separately authorized backend phase before real data exposure.

New JSON takes the original demo's three sender/file examples,125m opening, PDF transaction amounts/dates,131.975m closing,98% illustrative score, and structured sheet rows. Additional five inbox entries, attachment associations, timestamps, SIM reference codes, low-score/review notes and two-sheet presentation are synthetic metadata inspired by the image. No real mailbox, customer account, email body or OCR output was fetched. KPI new3, OCR-review2 and mapping5 derive from fixture records; approved remains null/unavailable because no approval service exists.

Private sample files are not under public/. Only authenticated local/testing HTML carries small base64-encoded samples. No new download/upload endpoint, arbitrary path selection or public dummy files; original DENY/nosniff/no-store headers remain. Browser builds Blob URLs and revokes them when the shell is removed. SVG is generated trusted code from the same PDF text, not uploaded SVG or OCR. Structured data uses integer IDR; missing PDF metadata stays null.

Future authorized data requirements: source/company/environment identity, scoped mailbox/document IDs and provenance, actual received timestamp, attachment hash/storage reference, parsed fields/confidence per field, actual job progress/error IDs, page/row coverage, bank ownership and currency, duplicate/overlap/balance verification, reviewer/approver/version/evidence and immutable audit. None are replaced by browser fixture status or metadata checks.

## Loading, errors and feedback

GET navigation/refresh uses existing single-flight, aria-busy, disabled refresh, skeleton/spinner, actual success and failure+retry. Failure retains prior screen. PDF vector pending ends on actual image decode; native viewer remains browser-dependent with clear fallback. Missing candidate/attachment/fields and empty search show explicit states. Upload extension, mapping and correction errors use status/alert text, not color alone. User text is escaped/textContent; source/status changes are never optimistic backend writes. No timer pretends email/OCR completed; search debounce is only local filtering.

## Data relation, audit and migration impact

```mermaid
flowchart LR
    S[Existing demo examples plus marked synthetic metadata] --> G[Deterministic fixture generator]
    G --> F[Private JSON and PDF CSV XLSX SVG resources]
    F --> A[Local/testing presentation adapter]
    U[Existing auth and active middleware] --> R[Existing Statements GET]
    A --> R
    R --> V[Shared V3 shell and Statements view]
    V --> B[Browser filters previews and local checks]
    P[Production or missing fixture] --> E[Original empty module view]
```

**No schema/migration/ERD changes**, no email/SAP HTTP, jobs, finance persistence, new routes, authentication replacement or approval actions. Source inventory, decisions, handover, tests, screenshot comparison and evidence are work audit. UI checks/history are not immutable financial audit; existing auth events remain separate. QA uses only an ephemeral identity in guarded MySQL testing DB and cleans its own events/sessions/user/processes. User8871/MySQL and existing accounts are untouched.

## Tests, limitations and continuation

See [comparison/results/screenshots](ui-02-visual-comparison.md) and [eight-page matrix](v3-design-system-and-matrix.md). Native PDF rendering is not reliable in the headless preview; default vector facsimile makes the synthetic page readable and actual PDF remains downloadable. No live OCR/import/security scan/duplicate/approval, production browser or full WCAG/performance claim. Local filters/pagination are for8 fixture messages, not production server paging. UI-02 needs user visual approval; stop before UI-03 Bank.

Rollback: restore only owned existing files from evidence/session.json scoped backups, remove only new owned UI-02 files after checking absolute workspace paths, and retain all approved Dashboard/Bank/source/reference assets and earlier evidence. No DB/SAP rollback or migration reset.

Exact source changes and artifact hashes are recorded in [inventory diff](../../evidence/ui-02-v3/2026-11-16/inventory-diff.json). Existing changes are the view-dispatch controller, shared V3 shell, premium mount hook, two asset-scope test expectations, CURRENT/DECISION/HANDOVER, docs/ui index and matrix. New files are StatementPreview, two Statements views, icon, scoped CSS/JS, v3-shell module, JSON/private samples, generator, StatementV3Test, UI-02 browser helper, plan/manual/comparison and evidence. Original business guards/tests, routes/config/auth/models/migrations, PremiumPreview and original source fixtures, approved Dashboard view/CSS/JS and Bank view/CSS are unchanged.
