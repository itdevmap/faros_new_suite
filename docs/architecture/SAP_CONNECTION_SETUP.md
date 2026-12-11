<!-- SAP_PRODUCTION_ENABLED_20261210 -->
10 December 2026: explicit user instruction enables read-only SAP Production integration locally, superseding older Testing-only integration notes. SMA source2 active/version4; actual metadata connection and12-entity inspection succeeded. User explicitly requested TLS verification off; separate default-off server opt-out plus audited per-source false, not global certificate bypass. Source1 Testing unchanged. No actual transaction sync/financial approval/full-project Production certification. See docs/reviews/SAP_PRODUCTION_20261210.md and docs/guides/SAP_PRODUCTION_READ_ONLY.md. Existing phase/module work continues; no other business phase/public deployment opened.
<!-- /SAP_PRODUCTION_ENABLED_20261210 -->

# SAP BUSINESS ONE SERVICE LAYER — CONNECTION SETUP

## Configuration UI
Administrasi → SAP Connection → tabs: Company Sources | Test Connection | Permissions | Sync Schedule | Logs.
Current Data Source fields: Company FAROS, Environment (Testing/Production), CompanyDB, Service Layer Base URL (HTTPS), Username SAP and Password SAP. Credential reference is generated automatically for web registration. Existing-source credentials can be replaced on the same tab. No manual host/IP allowlist is required. Trusted CA remains server configuration; connection limits are server-owned and sync is manual. The selected CompanyDB is the **source to read**; it is not the MySQL database to write to.

## Safe flow
1. Administrator maps each company to `sap_data_sources`.
2. Validate the configured HTTPS Service Layer URL and company identity. Confirm user role. Resolve and validate destination addresses only when connecting; no manual server allowlist is required.
3. Retrieve secret from encrypted server secret store and `POST /b1s/v1/Login` (or v2 as configured). `POST` is permitted **only for authentication**, not business mutations.
4. Verify session; perform read-only `$metadata`/entity GET and `/b1s/v*/CompanyService_GetAdminInfo` only if endpoint method confirmed read-only; otherwise use supported GET object for connectivity validation.
5. Paginated object reads with `GET` and safe `$filter` by period and object dates. Confirm SQL/metadata field names on connected system.
6. Normalize/upsert into local MySQL SAP snapshots in source namespace; record run and query window; reject duplicates.
7. Logout session as supported; job-level retry/backoff. Never store session cookie in logs.

## Key object families (confirm availability in actual `$metadata`)
`JournalEntries`, `ChartOfAccounts`, `IncomingPayments`, `VendorPayments`, `Invoices`, `PurchaseInvoices`, `CreditNotes`, `PurchaseCreditNotes`, `BusinessPartners`, `Deposits` and supported internal reconciliations. Do not assume object aliases or properties identical across SAP versions.

## Configuration example — placeholders only
`SAP_SERVICE_LAYER_BASE_URL=https://sap-host.example.internal:50000/b1s/v2`
`SAP_COMPANY_DB=Z_PMI2`
`SAP_ENVIRONMENT=Testing`
`SAP_SECRET_REFERENCE=secret-store/faros/pmo/testing`

No real credentials included. TLS validation defaults on and remains required for Production. User's explicit Testing/self-signed preference may disable validation per source through the audited frontend control. SAP business data only read via GET and saved into FAROS MySQL.

## Period sync
Use document posting date for chosen business semantics, journal `ReferenceDate` if verified in metadata, and independent incremental checkpoint. A manual requested period must not be silently overridden by last sync checkpoint. Cross-period matching searches a controlled lookback window without pretending those documents were within requested sync date range.

## Phase03 implemented local setup

Existing SAP workspace uses actual registry/history, four tabs, no dummy runs. User's 17 November2026 instruction removes the mandatory server host/IP allowlist. Admin saves the URL and credentials without DNS or SAP network calls. On Test Koneksi/sync, normal private/public unicast IPs work directly; hostnames resolve through FAROS server DNS and validated results are pinned for each HTTP request. `FAROS_SAP_ENDPOINTS_JSON` is now an optional host:port DNS override for existing deployments/tests; an empty map uses normal DNS. No manual IP entry is required. Set trusted CA via FAROS_SAP_CA_FILE if private CA. The selected-source TLS form can explicitly disable certificate verification for Testing only, honoring the user's self-signed setup preference; default/Production remain verified. Register real FAROS company first, then Testing source and explicit /b1s/v2 URL. Source namespace cannot be edited; replacement creates a new source.

POST `/sap/sources/{source}/tls` requires current configuration Admin permission, active authenticated user, CSRF and boolean verify_tls. Existing encrypted credentials JSON stores optional boolean verify_tls; absent defaults true. No schema migration. Registry mutation rejects false for Production, preserves username/password, increments source version/clears last_test_at and atomically appends `source.tls_policy_changed` with version/status/changed-fields only. No-op is idempotent. Credential rotation preserves the flag. Client rejects malformed flags and Production false before transport; explicit Testing false skips certificate/hostname validation but retains HTTPS, direct DNS pinning, no redirects/proxies and exact read-only SAP policy. cURL certificate/handshake/timeout/connect errors map to sanitized codes via exception chain (Guzzle7 handler context or Guzzle8 numeric cURL prefix), never provider response or credential text. Successful tests remain actual metadata connectivity evidence only.

Target validation rejects userinfo/query/fragment/non-HTTPS/wrong API base, invalid port/hostname/ambiguous IP formats, loopback/wildcard/link-local/metadata/multicast and IPv6 transition aliases. Every resolved IP is checked, including mixed safe/unsafe DNS responses. Original hostname is retained for TLS; redirects and environment HTTP proxies are disabled so a proxy cannot bypass validated DNS pinning. IPv6 resolve destinations are bracketed per [libcurl CURLOPT_RESOLVE](https://curl.se/libcurl/c/CURLOPT_RESOLVE.html). DNS failure returns `SAP_HOST_UNRESOLVED` without credentials/endpoint details and leaves the saved source intact. Resolver timing follows OS DNS configuration; real network/SAP compatibility remains to be verified. Mandatory allowlist statements in historical Phase03 plans/deliveries are superseded by this user-requested amendment.

Enter credentials in Data Source at registration or replace them for the selected source. POST `/sap/sources` stores source and credentials within one transaction; POST `/sap/sources/{source}/credentials` rotates them using the existing registry/audit service. Both require current `sap.connection.manage`, authenticated active user and CSRF. Required string limits: username128/password1024; password is not trimmed. Web-generated reference is `SAP_` plus an uppercase UUID without hyphens. UI never receives stored credentials; no values are prefilled or included in responses/old input. The controller removes credential fields from request input before validation/error handling, with global `dontFlash` defense. Existing encrypted-array column is reused, no schema changes. Rotation increments version and clears last_test_at; queued jobs retain source-version checks. Registration/rotation do not make a SAP request. Signed audit keeps `source.registered` and `source.credentials_rotated` metadata only. `php artisan faros:sap:credentials <source-id> --actor-id=<configuration-admin-id>` remains an optional hidden-prompt CLI fallback.

Test reads metadata through Login/GET/Logout. Configured CompanyDB login is not independent external identity proof. Give separate sync operator permission and company view grant; Admin config alone cannot sync. Select explicit dates/objects and run worker: `php artisan queue:work database --queue=sap --timeout=600 --tries=1`. Database queue retry_after default900; deployment setting must remain greater than worker timeout. Scheduler `php artisan schedule:work` marks abandoned15-minute runs failed; retry uses new request key.

Exact business GET allowlist excludes actions/nested paths/batch/SQL. POST only exact Login/Logout. HTTPS/IP pin/TLS/redirect deny enforced on every request; pagination retains origin/base/entity/filter/order. OData metadata/date-field validation still required against actual SAP version. InternalReconciliations has documented keyed GET only; provide explicit IDs via validated request, never call POST to enumerate it. Its coverage cannot be assumed complete.

Limits: 366-day window, <=500 pages and10k records per object, bounded response/jobs, manual period only. No load test/atomic SAP source transaction claimed; source can change during paginated reads, so captured snapshot is extraction evidence pending business validation. Production remains disabled. Original Phase03 delivery had no live SAP access and used deterministic contracts. On17 November2026 the user's existing SMA Testing source completed actual Login/metadata GET/Logout after applying its explicitly requested self-signed Testing TLS preference (certificate verification false). This proves configured-endpoint metadata connectivity only, not independent certificate/identity proof, business snapshot completeness or financial UAT. No business SAP writes occurred.

Primary references reviewed: https://learning.sap.com/courses/leveraging-the-sap-business-one-service-layer/logging-in-and-logging-out-using-service-layer-api ; https://learning.sap.com/courses/leveraging-the-sap-business-one-service-layer/exploring-various-data-retrieval-options-using-get-request ; https://help.sap.com/doc/056f69366b5345a386bb8149f1700c19/10.0/en-US/Service%20Layer%20API%20Reference.html .


##18November2026 — bounded memory

SAP sync now validates20-record pages, bounds raw/decompressed response and decoder headroom, and spools encrypted temporary rows while hashing the exact existing JSON representation incrementally. Final source/permission/coverage checks and atomic immutable snapshot publication remain. No schema change. SAP worker needs explicit process memory headroom; see ../guides/SAP_SYNC_MEMORY_RECOVERY.md and ../reviews/SAP_SYNC_MEMORY_DELIVERY.md. Previous plain128M command in historical notes is superseded. Live retry not yet verified.
