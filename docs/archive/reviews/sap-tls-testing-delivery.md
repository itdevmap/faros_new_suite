> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# SAP Testing TLS connection amendment — 2026-11-17

The existing SMA Testing connection now successfully reads Service Layer metadata. The cause was certificate verification: a credential-free, verified metadata probe returned cURL60 / SSL verify18, HTTP0 (self-signed certificate). Saving credentials alone had not established a successful test. This amendment implements the user's earlier explicit preference to disable certificate verification for their Testing connection through the frontend.

Actual existing-source test at **2026-11-17 07:14:26 UTC / 14:14:26 WIB** completed Login, metadata GET and Logout. Existing username/password were unchanged; the audited TLS preference changed source version2 to3. No business objects were synchronized or posted. See [safe live result](../../evidence/sap-tls-testing/2026-11-17/live-metadata-test.json) and [diagnosis](../../evidence/sap-tls-testing/2026-11-17/diagnostic-before.json). No endpoint, credentials, cookies or SAP response body is included in evidence.

## Result and ownership

- SAP frontend has **Verifikasi sertifikat TLS**, **Nonaktif · khusus Testing**, and **Simpan Pengaturan TLS** for an existing source. It does not require re-entering credentials. Missing preference/default is true; Production cannot opt out. Changing the preference versions the source, clears test readiness and signs a metadata-only audit event. Credential rotation preserves the choice.
- Transport failures have sanitized certificate, CA, handshake, DNS, timeout and connection messages. Raw provider detail never reaches the redirect/audit. HTTPS, validated DNS pinning, disabled redirects/proxies, credentials encryption and SAP business read-only policy remain enforced.
- A successful active source displays **Terhubung · metadata terbaca** and its last successful test. Narrow SAP-context shared header/disclosure captions now reflect actual metadata readiness. Other module branches and the separately prepared Report Center/RBAC design are preserved.

Owned source files: `SapRegistry.php`, `SapClient.php`, `SapController.php`, `OperationMessage.php`, `routes/web.php`, `workspace/premium/sap.blade.php`, the SAP-context expressions only in `layouts/dashboard-v3.blade.php`, and new `tests/Feature/SapTlsTestingTest.php`, all under `faros-app/`. Documentation: [plan](sap-tls-testing-plan.md), this delivery, [manual](../guides/user-manual-sap-setup.md), SAP connection/security architecture, existing data dictionary note, DECISION_LOG/HANDOVER_LOG append, and scoped evidence. Exact before/after hashes and source diff accompany the evidence; backups exclude env/storage/secrets. No Git executable is available, so no Git commit/status claim is made.

## Validation

- Focused suite: **36 tests / 461 assertions PASS**, including permissions/service enforcement/CSRF, version/audit/idempotence, encrypted credentials, credential rotation, Production and malformed-flag rejection, sanitized Guzzle8 cURL errors and successful rendered status. [Final PHPUnit evidence](../../evidence/sap-tls-testing/2026-11-17/phpunit-confirmation.txt).
- Isolated synthetic frontend browser checks: **38 PASS / 0 FAIL**, nine screenshots, including actual TLS preference form submission/persistence; QA identity retired, audit valid, own QA processes stopped. [Results](../../evidence/sap-tls-testing/2026-11-17/browser/browser-results.json), [Testing TLS screenshot](../../evidence/sap-tls-testing/2026-11-17/browser/04-tls-disabled-testing.png), [mobile](../../evidence/sap-tls-testing/2026-11-17/browser/05-existing-390.png). Captures precede the final success-caption amendment; the final caption is separately covered by PHPUnit and an HTTP200 local render of the genuinely connected source.
- Final local source render: HTTP200, successful metadata indicator visible, stale unavailable labels absent, TLS control visible, no raw Blade. [Safe render result](../../evidence/sap-tls-testing/2026-11-17/local-success-render.json). No live SAP retest was needed for rendering.
- Pint targeted six PHP files PASS; local audit chain/head valid. No full-suite rerun is claimed for this amendment. Existing application8871/MySQL retained.

Failure history retained honestly: first focused suite36/456 passed; adding successful-status assertions exposed an old shared unavailable caption (36tests/445assertions/1failure), corrected narrowly and final36/461 passed. Failed artifact's assertion HTML was removed to avoid retaining session tokens. First browser run37/1 had an injected Python non-ASCII assertion encoding problem; ASCII assertion correction produced38/0, with the earlier run retained under `browser/first`. The PHPUnit wrapper later failed to decode PowerShell's UTF16 output; the actual final PHPUnit run passed, and its result was read with the correct encoding.

## Data, audit and limits

No table, relationship or migration changes; both existing schemas had15 applied migrations before this amendment. The existing encrypted-array `sap_data_sources.credentials` adds optional boolean `verify_tls` (absent=true); it is hidden from serialization and remains encrypted. Existing relationships remain:

```mermaid
erDiagram
    companies ||--o{ sap_data_sources : owns
    sap_data_sources ||--o{ sap_sync_runs : scopes
    sap_sync_runs ||--o{ sap_snapshots : produces
```

`source.tls_policy_changed` signs source/version/status/changed_fields metadata only; connection success/failure uses the existing signed events. The real successful test is connectivity evidence only. Disabling certificate/hostname authentication is an explicit per-source Testing choice; HTTPS still encrypts transport. It does not independently authenticate endpoint identity, verify financial balances, produce a completed business snapshot, or authorize Production. Other historical claims that SAP Testing was unavailable are superseded only for this actual metadata connection. Business snapshot validation, workers/UAT and the existing phase/CR gates remain separate.

## Manual and rollback

Refresh SAP → choose SMA Testing → **Test Koneksi** to see the stored successful result. To change the preference, select **Verifikasi sertifikat TLS**, save, then run **Test Connection**; changing a setting intentionally clears the old test. No username/password re-entry is needed for TLS. See the manual for registration, credential replacement and source isolation.

Restore verification using the audited frontend preference and retest after trusting the SAP CA. For code rollback, inspect intervening work and reverse only this amendment's owned deltas using `source-before.zip` / `source.diff`; do not restore encrypted credentials, reset source versions, delete audit/history, reset a database or overwrite shared work. This amendment does not advance a business phase or deploy Production. Local review is ready; no further SAP operation is queued.
