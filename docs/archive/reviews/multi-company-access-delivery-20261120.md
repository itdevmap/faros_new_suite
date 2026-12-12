> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Multi-company access — delivery 20 November 2026

Satu pengguna sekarang bisa mencentang beberapa perusahaan dan menyimpannya sekali melalui **Otorisasi & Audit → Company Access**. User request explicitly authorizes this enhancement. [Scope/rollback before coding](multi-company-access-execution-20261120.md), [manual](../guides/multi-company-access.md), evidence `docs/evidence/multi-company-access/2026-11-20/`.

## Behavior and ownership

- Existing `user_company_access` already supports many companies per user. Added a checkbox form and atomic bulk service, reusing the same POST route, per-company policy and signed audit event. Unselected companies are unchanged; unchecking is not revocation. Same view/approve settings apply to selected companies. Existing single `company_id` callers remain compatible.
- `SecurityAdministration::grantCompanies` validates nonempty/distinct bounded IDs, locks actor authorization, target user and selected companies in sorted order, rejects unavailable/inactive companies and delegates each selected change to existing `grantCompany` in one outer transaction. A later failure rolls back all selected grants and signed audit/head changes. Existing self-escalation protection, view-before-approval and role/action permissions remain.
- `AdministrationController` accepts exactly one of legacy `company_id` or `company_ids`. Access options query active companies independently from the historical registry, preventing inactive history from hiding available choices. Existing administration bounds100 active company options/users and100 selected companies remain; target13 companies is covered. No wildcard/future-company access is added.
- Canonical `resources/views/workspace/pages/administration.blade.php` includes new `workspace/premium/company-access-form.blade.php`. CSS additions in `public/css/control-v3.css` are scoped to the new control classes. Sidebar/logo/mint theme and unrelated forms stay intact. Shared CSS file has only appended scoped rules.

Changed existing runtime files: service, controller, canonical page, CSS. Added runtime file: company-access form partial. New focused test `MultiCompanyAccessTest.php`; three QA/audit/browser helpers. Git checkout/executable unavailable; exact preimages, SHA manifest and owned patch provide review/rollback evidence. Unused similarly named premium administration view restored byte-for-byte after runtime render tests exposed the initial wrong target.

## Relationship and migration impact

No migration, column, FK or dictionary change. Both exact loopback schemas remain30 migrations/68 tables. Existing composite user/company relation is retained:

```mermaid
erDiagram
    USERS ||--o{ USER_COMPANY_ACCESS : has
    COMPANIES ||--o{ USER_COMPANY_ACCESS : scopes
    USERS ||--o{ USER_ROLES : holds
    ROLES ||--o{ USER_ROLES : assigns
    ROLES ||--o{ ROLE_PERMISSIONS : permits
    PERMISSIONS ||--o{ ROLE_PERMISSIONS : requires
```

`USER_COMPANY_ACCESS(user_id, company_id, can_view, can_approve)` remains the existing pivot. Financial authorization still requires role/action permission and active company grant; no configuration-admin or multi-company bypass. SAP source/environment/CompanyDB isolation and financial approval/evidence checks unchanged. No SAP request/write or new source configuration.

## Focused validation

Changed menu Company Access. Direct dependencies tested: administration tab/access controls, global company selector and context switching, AR view/approval scope, revocation and immutable signed audit. No unrelated module sweep or financial business-UAT claim.

19 unique backend tests /256 assertions PASS (`focused-tests.xml`,17.52s): nine new multi-company tests, seven existing administration tests, three directly related existing security tests. Covers several companies per user, unselected preservation, global option isolation, inactive registry crowding, idempotency/revocation, empty/duplicate/unknown/malformed/mixed/oversized payload, inactive-company all-or-nothing rejection, denied actor before existence validation, self escalation, approval without view, role permission separation, and later audit failure rolling back prior grants and stream head. Legacy endpoint regression passes. Negative tests were not bypassed.

Native Chrome browser:16 checks PASS (`browser-results.json`). Synthetic Testing admin selects/saves three companies, repeats save with exactly three authenticated change events, target user sees exactly the three granted companies and switches A/B; fourth ungranted company rejected with signed event and previous context preserved. Existing context rejection intentionally redirects to an error page (followed HTTP200), rather than HTTP403. Test verifies the rejection message, signature and unchanged selected context. Normal logout confirmed. Screenshots `editor-desktop.png`1672×941 and `editor-mobile.png`390×844; geometry JSONs show no horizontal page overflow. This is actual browser behavior on synthetic Testing, not thirteen live companies or business UAT.

Earlier attempts retained honestly: initial unsupported validation rule was corrected to the installed framework's `prohibits`; render attempts exposed editing unused premium rather than canonical page; inactive option query was fixed. `focused-tests-attempt01/02/03.xml` retain failed results. First browser attempt passed save/idempotency/switching but assumed403 for context rejection; helper corrected to the existing redirect contract, with first attempt preserved under `browser-attempt01/`. No failed attempt is relabeled PASS.

## Preservation and audit

Local before/after actual financial counts, active sources, column schema and fingerprints of user/company grants, user roles and role permissions remain identical. No actual user access was assigned automatically. Local complete audit7714events and Testing104152events fully authenticate at final capture. Owned QA users/companies retired, grants revoked, sessions removed and temporary Chrome/PHP stopped; zero active QAF companies/grants at final audit. Pre-existing local app8871/workers/MySQL retained.

All30 existing migration files and canonical UAT JSON/Markdown remain byte-identical. Existing AR/Bank policies, source/evidence gaps, Gmail pending decision, 12-company configuration readiness and previous P95 limitation unchanged. No password/token/customer PII is written by the new helpers; browser uses generated synthetic credentials kept in memory.

## Rollback and acceptance

Restore only the four changed runtime preimages after comparing current hashes with this delivery manifest, and remove the new partial after restoring its caller. Revert optional test/helpers separately. Do not reset/restore the database or remove signed audit history. UI restoration does not revoke already legitimately granted access; any business access reversal must use the authorized Company Access process and leave audit evidence. No schema rollback required.

User-facing instructions: select one user, check companies, choose view/approval scope and **Simpan Akses Perusahaan Terpilih**. Refresh once if old CSS is cached. Explicit user authorization already covers implementation; no repeated approval requested. Feature delivered locally; actual company/user access remains the administrator's explicit configuration choice.
