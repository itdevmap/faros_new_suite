> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# SAP username/password in frontend — 2026-11-17

Requested outcome implemented: configuration Admin enters **Username SAP** and **Password SAP** directly in SAP → Data Source. Registration saves source and encrypted credentials atomically and selects the new source. Existing sources expose **Kredensial sumber terpilih → Simpan Kredensial**; **Daftarkan source baru** expands a separate registration form. Web credential references are generated automatically. Stored credentials never prefill the fields. Saving does not initiate a SAP request; replacement increments source version and clears previous connection-test readiness.

Ownership/acceptance/rollback: [plan](sap-frontend-credentials-plan.md). User instruction authorizes this scoped setup change; the active Phase09 gate and production authorization remain unchanged.

Changed application files:

- `faros-app/app/Http/Controllers/SapController.php`: authorized credential input validation, remove credentials from request before error handling, registration/replacement, selected-source redirects and precise save feedback.
- `faros-app/app/Services/Sap/SapRegistry.php`: generated references and atomic optional credentials using existing rotation/audit service; original CLI calls remain supported.
- `faros-app/routes/web.php`: authenticated active-user POST `/sap/sources/{source}/credentials`, under existing web/CSRF middleware.
- `faros-app/bootstrap/app.php`: exclude username/password from flashed input; existing login/auth behavior preserved.
- `faros-app/resources/views/workspace/premium/sap.blade.php` and new `sap-credential-fields.blade.php`: accessible empty username/password fields for registration and replacement; mint shell/style reused, no shared CSS/JS change.
- New `faros-app/tests/Feature/SapFrontendCredentialsTest.php` and `scripts/sap-frontend-credentials-browser-check.py`.

Documentation: SAP manual, UI07 manual, architecture/SAP_CONNECTION_SETUP, this delivery/plan and HANDOVER_LOG. Scoped original files/sha256 are preserved under `docs/evidence/sap-frontend-credentials/2026-11-17/`; no environment/credential/storage files are in the backup.

No migration or table change. Existing encrypted-array `sap_data_sources.credentials`, source namespace, version and append-only signed audit are reused. Runtime migrate:status was checked before editing: local through000010 applied, existing Phase09 000011 pending; testing through000011 applied. This amendment does not apply that pending local migration. No dummy company, credential or financial data was created in the user's local schema. Browser QA uses the guarded separate Testing schema; its synthetic identities/sources/company are deactivated and audit/history retained.

```mermaid
flowchart LR
  C[Existing FAROS company] --> S[SAP source and fixed namespace]
  U[Authorized Admin browser POST and CSRF] --> R[Registry transaction]
  R --> S
  R --> E[Existing encrypted credentials column]
  R --> A[Existing signed audit events]
  S --> V[Source version; previous test cleared]
```

Audit coverage: existing `source.registered`, `source.credentials_rotated`, `source.active_changed` and permission-denial events. Source/version/changed-fields only; username/password never enter audit metadata. Registration rollback covers source, credentials and events. Service permissions remain authoritative; view-only/company-scoped finance users cannot rotate credentials. Source company/environment/CompanyDB cannot be changed by credential POST. Password spaces survive normal form submission, encrypted persistence and retrieval; type/required/length failures do not mutate source or flash secrets.

Executed evidence:

- Focused SAP run: **21 tests / 284 assertions PASS** (`phpunit-sap-first.txt`), including eight new feature tests plus existing SAP negative/readonly/source/permission tests.
- AP diagnostic: **8 tests / 56 assertions PASS** (`phpunit-regression-diagnostic.txt`); administration/AP/AR prefix **30 tests / 579 assertions PASS** (`phpunit-regression-prefix.txt`).
- Final browser: **34 PASS / 0 FAIL**, eight screenshots at1672/1024/390px (`browser/browser-results.json`). Actual native CSRF-protected registration and replacement, invalid server input, native required password, blank fields after save/errors, ciphertext/whitespace/version/source selection, all four tabs, no remote/business requests, no JS errors, no credential strings in application log, valid audit and QA retirement.
- PHP formatting completed on owned PHP files. Screenshot review corrected the capture method: desktop uses viewport capture, mobile full page. Initial full-page desktop capture could visually overlay the fixed sidebar despite correct live geometry; original captures retained in `browser/first-capture/`, final geometry checks and screenshots pass. No application layout patch was needed.
- Initial broad regression overlapped a second browser run using the same Testing schema and showed failures; it was interrupted and is retained as incomplete evidence (`phpunit-full.txt`). It is not a passing regression claim. The subsequent full run with stop-on-failure recorded **209 passed / 1 failed / 64 pending, 2415 assertions** (`phpunit-full-serial.txt`). Failure: existing `SecurityPhase02Test::test_self_financial_escalation_and_last_admin_lockout_are_blocked`. The unchanged security test passes alone (**1/5**) and its entire class passes alone (**15/69**). Direct PHPUnit SAP plus diagnostic copy of the unchanged security tests also passes (**36/353**, `phpunit-security-isolation-full-probe.txt`); Artisan's combined invocation reproduces the order-dependent failure. No guard/negative assertion was removed or weakened and no financial/security service or original SecurityPhase02 test was edited. A clean full-suite claim remains unavailable.
- A separate active PHPUnit process was observed writing `docs/evidence/phase-09/2026-11-17/phpunit-final.xml` against the shared workspace/testing environment. It was not launched or stopped by this amendment. Repeated diagnostic testing from this task was stopped to avoid interference. `verification-caveats.json` records the observation; earlier failures cannot all be conclusively attributed to that process. Resolve full-suite test isolation/order with exclusive use of the Testing schema before treating the entire application's regression as clean. Initial failures and incomplete diagnostics remain retained.

Manual: [SAP setup](../guides/user-manual-sap-setup.md). Refresh SAP → Data Source; register with the six visible configuration fields or choose an existing source, enter both credential fields and save. Then run Test Koneksi. If validation fails, re-enter both credentials. Server endpoint/IP allowlist and trusted CA configuration still apply.

Limitations: no real SAP credential/endpoint was supplied, so no live connection or financial evidence verification is claimed. TLS verification/read-only business restrictions and inactive Production remain enforced. No SAP business request/posting is added. Broad regression has the unresolved order-dependent security-test failure described above; focused credential/SAP and browser tests pass. Full independent deployment/UAT remains outside this amendment. Local audit verification (`audit-local.txt`) and PHP formatting (`pint.txt`) pass.

Rollback: after checking intervening work, reverse only this amendment's owned source changes using `source-before.zip`/hash inventory. Keep all sources, snapshots, credentials, audit and existing migrations; no key rotation, seed/reset or populated down migration. Review the final desktop/mobile screenshots and actual SAP setup when available; no business-phase transition is performed by this delivery.
