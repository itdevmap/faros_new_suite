> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# SAP Bank GL integration completion — 2026-11-17

User requests completion of the Bank GL integration, allowing Phase11 only if this belongs there. This is a missing bank-master slice from the existing intake module. Defined [Phase11](../phases/phase-11.md) is performance/security hardening; no Phase11/12 or Production gate was advanced. Current Report Center/RBAC work is preserved.

The registration form now reads actual SAP bank/cash COA, presents searchable code/name choices, and revalidates the selected internal SAP Code on save. Source/company/environment/currency changes invalidate the previous selection. There is no free-text GL path. Actual existing SMA Testing returned **10 eligible IDR bank/cash GL accounts**, at2026-11-17 08:06:44UTC /15:06:44WIB,1051ms. [Safe live evidence](../../evidence/sap-bank-gl/2026-11-17/live-catalog.json) contains counts only. No actual bank account, financial permission or SAP business document was created.

## Implementation and boundaries

Journey: Upload Manual → Akun Bank & Identitas → Daftarkan rekening nyata → company/environment/currency/source → readonly SAP choices → search/select → fresh SAP verification → encrypted bank master save. Native forms and the existing mint shell remain. Source filtering and a unique-source default avoid cross-company/environment choices. Loading, error/retry, empty, currency changes and stale responses disable saving a linked account until a GL is selected. A no-source account remains explicitly unmapped.

POST `/intake/sap-bank-gl` is authenticated/active/CSRF protected and throttled20/min. Both endpoint and service require `admin.companies` plus `sap.connection.manage`. It reads only minimal Code/Name/FormatCode/ActiveAccount/CashAccount/FrozenFor/AcctCurrency fields, validates pagination origin/query/advancement and bounds, rejects malformed/duplicate/incomplete catalogs, returns code/name/currency only with no-store headers. No balances or credentials are exposed. Bank GL eligibility requires posting account, cash/bank flag, not frozen and matching or all-currency marker. Freeze exclusion is conservative; accounts flagged FrozenFor are omitted even if the freeze schedule is in the future.

Existing POST `/intake/accounts` enforces the same source permission and a fresh exact-code read. Missing source/GL pairing, wrong namespace/currency, title/noncash/frozen/unknown GL and changed source are rejected. It locks/rechecks current permissions, source version/active namespace and company before commit; no cached dropdown is treated as authority. Actual Code is stored, while FormatCode is for display. Source credentials/TLS/read-only request allowlist/DNS pinning/redirect/proxy defenses are reused unchanged. Save does not grant financial access.

Downstream BankReconciliation now recognizes actual `AcctCurrency`, retains legacy `Currency` snapshot compatibility and rejects conflicting fields. All-currency master eligibility does not bypass per-journal currency/LC configuration checks or create conversion assumptions. Historic snapshots are not rewritten. AR/AP/approval calculations were not changed.

## Changed files and data

New: `app/Services/Sap/SapBankGl.php`, `resources/views/workspace/operations/bank-account-form.blade.php`, `public/js/bank-gl.js`, `tests/Feature/SapBankGlTest.php` under `faros-app/`, and `scripts/sap-bank-gl-browser-check.py`. Narrow changes: StatementIntake account validation/transaction, IntakeController catalog action, intake route, safe operation messages, existing statements form include/context caption, operations JS mount/scoped form CSS, BankReconciliation currency guard, operational-statements-only shared SAP caption. Synthetic ReconciliationFixture now provides an explicit Service Layer bank-COA HTTP contract for existing mapped-account tests. UserFactory default email now uses a UUID at example.invalid to avoid collisions with retained synthetic QA identities; runtime account creation and explicit duplicate constraints are unchanged. No production fixture or finance bypass was added.

Documentation: [pre-code scope/ownership/rollback](sap-bank-gl-plan.md), [manual](../guides/user-manual-intake-gmail.md), append-only architecture/dictionary/decision/handover/current-scope notes, this delivery and evidence. Exact file hashes/diff/secret-free before archive accompany evidence. Git is unavailable; no commit claim. Other module/shared layout branches preserved.

**No schema, column, relationship, index or migration changes by this amendment.**16 migrations were applied at entry; final local read shows17 because another session added000014_create_approval_policy_tables. That unrelated migration/work was preserved and is not attributed to this delivery. Existing fields `bank_accounts.sap_data_source_id`, `gl_account`, `currency_code`, encrypted `account_number` are reused:

```mermaid
erDiagram
    companies ||--o{ sap_data_sources : owns
    companies ||--o{ bank_accounts : owns
    sap_data_sources o|--o{ bank_accounts : optional_mapping
```

GL source version is recorded in signed `bank_gl.validated` audit metadata alongside the registered account, not a fabricated external verification flag. Catalog load/failure and rejected operations are metadata-only audit events; account registration retains its existing signed event. No actual GL names, real bank numbers, real credentials or SAP response bodies are stored in evidence/audit; synthetic QA values are explicitly labeled. Private account values remain encrypted and masked in UI.

## Evidence and limits

Final selected regression: **80 tests /826 assertions PASS** ([PHPUnit](../../evidence/sap-bank-gl/2026-11-17/phpunit-confirmation-final.txt)); dedicated new integration suite11/115 PASS. Final browser **24 PASS /0 FAIL**, five screenshots ([results](../../evidence/sap-bank-gl/2026-11-17/browser/browser-results.json), [GL loaded](../../evidence/sap-bank-gl/2026-11-17/browser/01-sap-bank-gl-loaded.png), [mobile](../../evidence/sap-bank-gl/2026-11-17/browser/03-bank-gl-390.png), [saved](../../evidence/sap-bank-gl/2026-11-17/browser/04-verified-bank-account-saved.png)). Six targeted PHP files Pint PASS; nine PHP lint PASS; local signed audit/head valid; existing8871 loginHTTP200. Final source hashes remain equal to the lint manifest. See `docs/evidence/sap-bank-gl/2026-11-17/verification-summary.json` for precise artifacts and failure history. Browser QA uses an explicitly synthetic SAP HTTP contract only in a temporary guarded Testing server; it exercises actual authenticated forms, loading/retry/search/currency filtering and saving the internal Code. It cannot stand in for actual SAP financial UAT. Real catalog success above is separately verified through the real adapter.

Initial live field probe returned400 because database names Postable/Currency are not those Service Layer properties; actual metadata confirmed ActiveAccount/AcctCurrency, and the final real catalog succeeded. The first browser attempt stopped on a QA script's repeated top-level JavaScript declaration, corrected without changing product behavior. A later1024 capture exposed horizontal overflow. Layout diagnostics identified the longer SAP-context header pushing the profile outside the viewport; shortened source guidance fixes that header, and bank-form scoped min-width/grid rules prevent field intrinsic-width overflow. Failure/diagnostics are retained and the same overflow check is rerun. A new downstream regression initially used a numeric key instead of the existing journal:line key, then omitted the global DomainException import for its expected negative; both test defects were corrected. One broader attempt also hit an independent retained synthetic factory-email collision, fixed with UUID test emails. That failed SQL artifact is sanitized to remove bindings, with failure counts/reasons retained. No failed assertion or security check was disabled. No full-app/Production load certification is claimed.

This completes source-backed GL selection/validation and bank-engine currency compatibility. It does not invent a physical bank number, create a real account without user selection, assign upload/finance rights, configure antivirus/workers, parse the previously supplied BCA layout, synchronize business snapshots, or prove balances. Those remain separate intake/setup requirements; successful GL mapping must not be presented as successful statement import or financial approval. Production remains disabled by the existing SAP gate. Limits remain configured500pages/10kCOA records; exceeding bounds fails rather than returning a partial selectable catalog.

## Review and rollback

Refresh Upload Manual, open the registration section, choose SMA / Testing / IDR and the existing SAP source. Select the appropriate real GL and supply the actual bank identity, then save. A failed/empty lookup offers retry and preserves the account as unsaved; user must choose rather than accepting a guessed GL.

For rollback inspect intervening work and reverse only owned deltas with the archive/diff. Preserve created masters, source identities, encrypted values, audit/history and existing migrations; no DB reset or deletion. Do not restore old secrets or roll source versions backward. Existing user8871/MySQL stays running. Delivery is ready for local review; no new phase is started automatically.

Field reference: [SAP ActiveAccount maps to Postable](https://help.sap.com/doc/089315d8d0f8475a9fc84fb919b501a3/10.0/en-US/SDKHelp/SAPbobsCOM~ChartOfAccounts~ActiveAccount.html). Live Service Layer metadata and minimal-field GET were inspected without retaining source values.
