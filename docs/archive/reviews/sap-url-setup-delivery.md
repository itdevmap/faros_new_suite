> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# SAP setup from frontend URL — 2026-11-17

User requested removal of manual address/IP registration in the server allowlist. Admin can now save CompanyDB, HTTPS Service Layer URL, username and password directly in SAP → Data Source. Saving validates URL syntax and stores encrypted credentials atomically without DNS lookup or a SAP request. Test Koneksi performs DNS/network validation and Login/read-only metadata/Logout. A hostname resolution failure leaves saved credentials intact and renders an actionable DNS/network/VPN message. Existing credential rotation, source namespace/version, source/company permissions and Production gate remain enforced.

This supersedes the mandatory SAP host/IP allowlist policy in historical Phase03 documents and the initial SAP500 troubleshooting note. No network allowlist or manual IP entry is needed. Existing `FAROS_SAP_ENDPOINTS_JSON` remains an optional DNS override for deployments and deterministic fixtures. Private/public unicast IPs can be used directly. DNS results are validated and pinned per request; malformed/userinfo/query/fragment/protocol/path/port targets and local/metadata/multicast/transition aliases are rejected before credentials can be sent. Original hostname/TLS checks, redirect denial and direct transport (no environment proxy) remain. No TLS-disable control was added in this scope. cURL IPv6 destination formatting follows its [official documentation](https://curl.se/libcurl/c/CURLOPT_RESOLVE.html).

Related HTTP500: sanitized log inspection found a compiled shared profile-menu `@endif@if` parsing error in the concurrent Phase10 layout work. That layout was corrected by the concurrent task before this task edited it; its correction was preserved and only the affected compiled view was refreshed. Read-only local SAP GET returned200 with the credential form intact (`../evidence/sap-save-500/2026-11-17/local-render.json`). Local source count was0, with sanitized `SAP_ENDPOINT_NOT_ALLOWLISTED` audit rejections: the old restriction had rejected saving before any SAP login. No posted username/password was recovered, displayed or replayed. User must save the intended configuration again.

Owned files and impact:

- SapPolicy: URL/address validation separated from connection-time resolution; mandatory map lookup removed; every resolved IP checked.
- New SapHostResolver: server DNS/intranet name resolution, mockable without real network calls.
- SapRegistry: save validates URL only, retains authorization/atomic source+encrypted credentials+audit.
- SapClient: validated DNS pinning, bracketed IPv6 destinations; numeric IPs connect directly; TLS/redirect/proxy settings enforced.
- config/sap.php: endpoint map documented as optional; no actual env/config/credential file changed.
- OperationMessage and SAP Blade caption: actionable messages and no server allowlist requirement in the form.
- Existing SapPhase03Test/SapFrontendCredentialsTest plus new Unit/SapEndpointPolicyTest: retain business-write/source/permission/pagination/credential negatives; obsolete mandatory allowlist negative replaced with unsafe-target negative. Previous HTTP500 regression now exercises unsafe-target rejection and renders the error redirect without secrets.
- SAP architecture/security/manual/UI07 docs, decision/handover append, scoped plan/delivery/evidence.

No migration/table/relationship change. Existing Phase10 migration000012 was pending locally and was not applied or edited by this task. No roles/permissions altered and no financial/local dummy records created. Existing company/source/environment/CompanyDB isolation and encrypted-array column remain authoritative.

```mermaid
flowchart LR
  A[Configuration Admin frontend] --> V[Validate Service Layer URL]
  V --> S[Existing source and encrypted credentials]
  S --> E[Existing signed audit events]
  S --> T[Test Koneksi]
  T --> D[Resolve DNS or numeric IP; validate targets]
  D --> P[Pin validated address; retain TLS hostname]
  P --> R[SAP Login; metadata GET; Logout]
```

Audit: existing source.registered/source.credentials_rotated and connection tested/failed/rejected events retain only allowed source/version/status/reason metadata. No DNS IP list, raw SAP response, username/password or session enters audit. Save rejection does not leave a partial source; DNS failure does not delete saved configuration. Financial approval and SAP posting behavior do not change.

Evidence under `docs/evidence/sap-url-setup/2026-11-17/`:

- First focused execution **31 tests / 387 assertions PASS**, before the additional direct-proxy assertion (`phpunit-first.txt`). It covers seven new target-policy tests, frontend registration with empty endpoint map/no DNS, fake connection through resolved IPv4+IPv6, TLS/redirect/pin options, safe rejection rendering, DNS failure preserving encrypted credentials and existing SAP isolation/read-only/pagination negatives.
- Browser **34 PASS / 0 FAIL**, eight desktop/1024/mobile screenshots. Existing browser script invoked with a distinct output folder and **empty server endpoint map** (`browser-invocation.json`); actual frontend registration and rotation succeed without allowlist. No real SAP request; synthetic Testing records only, retired with valid audit. Own browser/server processes stopped. Screenshot03 inspected visually.
- PHP formatting check PASS (`pint.txt`).
- A later focused rerun overlapped independent Phase10/shared-schema testing and recorded a MySQL1213 deadlock during test fixture user-role insertion (`phpunit-final.txt`), not a failed application assertion. Evidence retained; no negative test disabled. Final confirmation **31 tests / 390 assertions PASS**,0 errors/failures (`phpunit-confirmation.txt`), including the additional direct-proxy assertions. No application fix was needed for the earlier fixture deadlock. Do not run independent browser/PHPUnit writers concurrently on the same Testing schema.
- Local audit chain/head verification PASS (`audit-local.txt`). No broader full-suite pass is claimed by this scoped amendment.

Manual: [SAP setup](../guides/user-manual-sap-setup.md). Refresh SAP → Data Source, fill intended company/environment/CompanyDB/URL/username/password, save, then Test Koneksi. No manual host/IP server registration. Connection success is not independent external financial verification. A private CA/network/VPN/DNS still needs to work from the FAROS server. No actual SAP endpoint/credentials were supplied for live verification; no live connection or Production certification is claimed.

Rollback: [scope/acceptance/rollback](sap-url-setup-plan.md), scoped source-before.zip/hashes and source diff. Restore only owned deltas after reviewing intervening Phase10 work; retain shared layout/current-read fixes, credentials, sources/snapshots/audit and all migrations. No DB reset/delete, no key change and no other task's process stopped. Review screenshots/setup; no business-phase transition is performed by this amendment.
