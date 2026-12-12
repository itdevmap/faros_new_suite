> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# UI-02 V3 — scope, ownership, acceptance and rollback before coding

Authorization: user explicitly says “dashboard sudah ok, lanjutkan proses selanjutnya”. UI-01 accepted; next item in Master Prompt V3 is **UI-02 Rekening Koran**, image03, not Bank. Only this UI iteration is active; no backend Phase2/4/5/6 implementation and no UI-03 before review.

## Audit and scope

Actual Statements route `/workspace/statements` is an authenticated generic foundation view with six allowlisted tabs. Email connector, upload endpoint, parser/OCR, statement tables, company grants and approval workflow do not exist. Existing demo has three synthetic inbox examples, PDF sample125m opening/131.975m closing and structured mapping rows. Use these sources plus clearly documented synthetic presentation metadata from the target image; no live claims. Reference1672×941 has sidebar268/topbar56, four KPI, six tabs and inbox/detail/PDF/OCR workspace.

Preserve approved Dashboard view/CSS/JS, Bank view/CSS, original module fallback, auth, config tab keys, routes, models, migrations and original fixtures. Reuse approved V3 tokens/layout/icon/KPI/card components. Minimal existing controller dispatch selects a Statements-only presentation adapter/view; this is not a business backend replacement. Production and missing fixture fall back to original empty view.

## Ownership / impact

Existing: `WorkspaceController.php` (guarded view dispatch), `layouts/dashboard-v3.blade.php` (parameterized shared shell, same Dashboard appearance), `public/js/premium.js` (Statements-only dynamic mount), `tests/Feature/PremiumUiTest.php`, `DashboardV3Test.php` (adjust asset-scope expectations for newly authorized shared shell, preserve negatives). Docs: CURRENT_PHASE, DECISION_LOG, HANDOVER_LOG, docs/ui README and implementation matrix. New: `app/Support/StatementPreview.php`, presentation JSON, synthetic local PDF/CSV/XLSX assets and reproducible generator; `workspace/premium/statements.blade.php`, Statements partials/components only as needed, scoped CSS/module, reusable V3 shell module, targeted feature/browser tests and docs/evidence. No new project/framework/module/business endpoint/schema/SAP write.

## Acceptance

1. Reference composition at1672×941; audit screenshots, correct layout/spacing/type differences; validate1440/1600 desktop,1024 tablet and390 mobile. Approved Dashboard and Bank screenshots remain visually identical except legitimate navigation behavior; source preservation checked.
2. Inbox search/filter/page/selection and attachment-context details; no stale prior PDF/OCR for other messages/files. All data prominently SIMULASI. KPI counts derive from fixture; approved count stays unavailable because service absent. Refresh is real GET, not pretend email fetch/OCR.
3. Actual synthetic PDF bytes displayed as local original sample, with accessible link/failure fallback. PDF extraction/98% score is fixture only; duplicate/security/evidence validation unavailable, not zero/pass. Missing fields stay unknown.
4. Six existing tabs retain canonical query keys with V3 labels. Upload only local metadata; no file upload or content processing. Spreadsheet sheet/header/date/reference/description/debit/credit/balance mapping uses structured fixture, never OCR, catches missing/duplicate fields. Corrections/validation are local display checks only, never approval. Real ingestion/review/approval buttons disabled with reason. History is explicitly illustrative.
5. Loading/progress tracks actual GET, skeleton/pending/error/retry/success/single-flight; empty/search/no-preview/upload error/mapping error states accessible and keyboard usable. No fake completed jobs or optimistic approval. No external/SAP requests or app finance persistence.
6. Feature regressions plus meaningful UI checks; before/first/final screenshots and reference comparison, hash inventory, sanitized evidence, manual/data/permission/state contracts, rollback and handover. No fabricated pass or pixel-identical claim.

## Rollback / audit

Scoped backups and source inventory in docs/evidence/ui-02-v3/2026-11-16/session.json. Restore only owned existing files and remove only new owned files after absolute-path verification. No reset or migration deletion/DB rollback. Keep previous UI-01 evidence and all reference/source images. QA uses exact guarded MySQL testing target and ephemeral synthetic account; cleans own rows/processes only, leaves user8871/MySQL untouched. No table/ERD change: isolated JSON/assets → local environment adapter → existing route → shared V3 shell/Statements view → browser-only scenario. Work audited via source hashes/docs/tests/screens; UI actions are not immutable financial audit events.

Deliver UI-02 only, update phase/logs/matrix/manual/comparison/evidence, request visual approval and stop before UI-03.
