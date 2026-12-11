# SAP Production enablement - 10 December 2026

## Authorization and scope before implementation
User explicitly instructed `aktifkan production` after the prior picker-only fix. This authorizes enabling the existing read-only Production integration and activating the already registered SMA Production source. It supersedes the older Testing-only operational gate for this integration; no permission to post SAP business data or deploy a public/remote application. No other business phase is opened. Preserve all existing picker/WC changes.

Changed menu: Koneksi SAP & Sync (registration/activation, Test Koneksi, Sync Periode, metadata, Riwayat), plus shared global source selection consumed by Bank, AR, AP, Working Capital and reports. Only source selection/isolation checks in related menus; no reconciliation math/approval/budget redesign. No new schema/migration; 33 existing migrations Ran before changes.

Ownership: config/sap.php and .env.example (default-off explicit server switch), SapPolicy (central supported environment gate), SapRegistry activation, SapClient session/send, SapSync enqueue/worker, SapMetadata persistence, GlobalSourceContext options/select, canonical sap.blade.php disclosure/actions. Local .env change only FAROS_SAP_PRODUCTION_ENABLED, never expose/persist environment secrets. Add focused Production tests, browser helper/runner, evidence and documentation. Extend ownership only if concrete dependency requires it and record why first.

Acceptance: disabled-by-default remains fail-closed; explicit enabled Production can activate/test/GET metadata/enqueue/complete same-source snapshots; global picker supports active permitted Production. Disabled/inactive/untested/revoked source rejected; workers recheck switch. TLS mandatory Production, no Testing self-signed bypass. POST/PUT/PATCH/DELETE business endpoints still rejected; auth Login/Logout exception only. Source/company/environment/CompanyDB, period, deduplication, permissions, stale revision, immutable history preserved. No test fixture in actual Production data. No financial approval or existing finance mutation.

Design/relationship: server environment switch -> existing SapPolicy -> source activation -> TLS-authenticated Login/GET metadata/Logout -> explicit-period queue -> source/version validation -> immutable FAROS snapshot and audit. Global session revision -> permitted active source/environment -> existing model scopes. Existing tables/relations reused; no ERD/table changes.

Rollback: first deactivate source2 via authorized SapRegistry (audited), set FAROS_SAP_PRODUCTION_ENABLED=false and refresh own managed worker only if needed. Retain all Production snapshot/audit history; never delete/import into Testing or overwrite historical snapshots. Revert owned code hunks from task preimages, which preserve preceding picker fix. Never restore entire shared files over independent work. Production contexts become stale and require reselection when switch disabled.

Verification plan: deterministic HTTP fake Production Login/metadata/GET/Logout and snapshot isolation with identical native keys in Testing; configuration gate off and malformed switch, TLS rejection, permission/source/revision/window/duplicate negatives, kill-switch on queued worker, metadata identity. Focused existing SAP policy/TLS/context regressions; browser desktop/mobile global Production selection and disabled-until-tested sync. Actual source activation and metadata-only connection test using stored credentials through existing service, sanitized reason code only; actual sync not automatically started without a requested period. Do not claim live connectivity on fixture results.

## Implementation / results
Central `SapPolicy` now supplies supported environments and strict-boolean deployment switches. Production remains disabled by default on other installations. Registry activation checks existing permissions, credentials and configured TLS policy. Client session/send enforce environment policy and the original exact business GET-only allowlist. Manual-period sync checks readiness, policy, source version/company/CompanyDB/environment at enqueue, execution and publication. Metadata inspect uses the enabled environment and exact source identity. Global options/select include active authorized Production only when enabled. Source configuration selection remains independent of applied financial context.

Canonical SAP actions follow the same gate. Sync is disabled with an actionable global-source hint if the inspected source differs from applied source/environment/company; it is enabled only for the permitted, active, successfully tested, matching source. TLS opt-out UI follows the explicit server policy and remains a source-specific audited setting. Testing labels/behavior preserved. No new financial mutation, approval rule, snapshot algorithm, schema or table.

Changed runtime files (9): `faros-app/config/sap.php`, `.env.example`, `app/Services/Sap/SapPolicy.php`, `SapRegistry.php`, `SapClient.php`, `SapSync.php`, `SapMetadata.php`, `app/Services/GlobalSourceContext.php`, `resources/views/workspace/pages/sap.blade.php`. Local ignored `.env`: only the two new feature flags enabled; no secret copy/log. Add `tests/Feature/SapProductionTest.php`, `scripts/qa-sap-production.php`, `scripts/sap-production-browser.py`. The previous picker runner additionally retains the REQUESTS collector required by its imported CDP class. Prior picker middleware/JavaScript and all WC changes preserved.

```mermaid
flowchart LR
 A[Explicit server switches] --> P[Existing SAP policy]
 U[Authorized source administrator] --> R[Source activation and TLS setting]
 P --> R
 R --> C[Login / metadata GET / Logout]
 C --> Q[Explicit period and authorized queue]
 Q --> V[Source/version/environment checks]
 V --> S[Immutable FAROS snapshot]
 G[Global source and revision] --> I[Company/environment/source query scope]
 I --> Q
```

## Actual activation and connection evidence
Local registered SMA Production source2 is **active, version4**, TLS verification **false** per the user's explicit instruction. Initial strict-TLS test failed with `SAP_TLS_CERTIFICATE_UNTRUSTED`; after the audited per-source change, real Login / metadata GET / Logout succeeded. A real metadata contract was parsed/persisted for **12 object families**, Production/version4. This proves configured-endpoint metadata access; certificate identity verification is disabled, so no claim of verified server identity or financial completeness.

Local `FAROS_SAP_PRODUCTION_ENABLED=true` and `FAROS_SAP_PRODUCTION_TLS_OPT_OUT_ENABLED=true`; default sample remains false for both. Actual Testing source1 raw fingerprint unchanged during TLS/connection work. Finance counts before/after unchanged: 8 SAP snapshots,13 sync runs,5 reconciliation cases,5 reconciliation snapshots,7 cash workflows,259 bank transactions,12 AR analysis runs,6 AP analysis runs. No actual Production snapshot/data sync was started. Source2 has no local currency mapping and no Production bank accounts yet; these are distinct setup/data needs for bank/AR/AP balances, not a connectivity failure. Do not silently copy Testing balances/accounts, assume IDR, or reuse Testing evidence.

Existing SAP managed worker was absent; started only `faros:sap:work --env=local` hidden, after proving zero pending SAP jobs. Health reports running=true, queue sap, database connection, retry_after900. Web8871/intake/reconciliation/other applications retained. Worker remains running for user sync. No unrelated worker restart or global queue restart.

Audit: existing source.active_changed, source.tls_policy_changed, source.connection_failed/tested and source.metadata_verified retained. Added one sanitized engineering event source.production_support_enabled for explicit local switch activation. Eight relevant source/metadata events individually authenticated successfully. An initial read-only audit probe incorrectly used created_at; corrected to the actual schema/sequence without editing audit history or repeating activation.

## Verification and limitations
**44 unique focused tests / 596 assertions PASS**: final combined SAP suite41/511 plus related GlobalSource tests3/85. Final focused results and file hashes: `../evidence/sap-production/2026-12-10/verification.json`. Latest SAP suite plus focused context regressions cover Production enable/disable/opt-out, real method allowlist, TLS defaults/malformed values, permission and financial namespace/revision negatives, same-native-key Testing/Production snapshots, deduplication, cutoff, source version, idempotency, metadata identity, disabled-worker publication, config/UI and prior Testing flows. Snapshot/approval behavior unchanged; configuration test grants no finance approval permission.

Browser desktop1672x941/mobile390x844 uses owned synthetic Production source rows **inside guarded QA Testing MySQL**, fake metadata calls, normal login/global selection. No synthetic business row was inserted in actual local Production scope. Final screenshots must reflect corrected Production TLS label and footer; **23/23 checks PASS**, no JavaScript errors. QA identities/sources retired and own server/browser stopped. This is technical verification, not Production business UAT or 13-company/load certification. Canonical UAT remains unchanged.

Initial test failures preserved: replay test incorrectly read nonexistent plaintext request_key instead of retaining request UUID; HTTP fake callbacks stacked until reset; outsider global rejection intentionally redirects with error rather than403. Initial TLS regression expected the original TLS error precedence; fixed without weakening rejection. Later Testing label regression corrected by preserving its existing label. Browser collector initialization/full-navigation wait errors were harness issues; navigation correctly uses global revision for SPA. Visual review found an adjacent Blade directive rendered literal @else and a stale Testing-only Production TLS label; both corrected and rechecked.

Known limits: no actual invoice/payment/journal sync (period not requested), no native source2 local currency setup or bank master mapping, no financial UAT/complete-balance claim. Incremental sync remains unavailable; existing explicit period/max366day/page/record limits unchanged. Admin configuration dropdown retains existing100-source cap (actual source2 visible). No remote/public deployment performed. This is an authorized Production **SAP integration** enablement in the local FAROS runtime, not full-project Production certification.

Guide: `../guides/SAP_PRODUCTION_READ_ONLY.md`. Rollback/preimages above preserve the earlier picker patch and all signed histories. No further approval requested for this already-authorized integration scope.


## Explicit TLS instruction supersedes initial strict-TLS scope
During real connection testing the server returned SAP_TLS_CERTIFICATE_UNTRUSTED. No trusted CA/configured bundle exists in this workspace. User explicitly answered `gunakan sertifikat TLS non aktif` on 10 December 2026. Extend authorized scope to optional Production per-source TLS verification opt-out, disabled by default through a separate server flag FAROS_SAP_PRODUCTION_TLS_OPT_OUT_ENABLED. Enable this flag locally and set only registered SMA source2 verify_tls=false through existing audited/versioned SapRegistry::tls; do not copy credentials or alter Testing source1. HTTPS, destination pinning, no redirects/proxies and business GET-only policy remain. Production TLS stays mandatory for installations without the explicit opt-out flag. Tests cover both default rejection and explicit opt-out, invalid stored values, source version invalidation and outbound verification option. No schema changes. Earlier mandatory-TLS wording in this report describes the initial scope, superseded by this explicit user instruction.


Final evidence: `sap-tests-final.txt` (41/511), `context-regression.txt` (3/85), browser/results.json (23/23) and desktop/mobile PNG visually inspected after the final TLS-label correction. `production-tests-final.txt` is an overlapping focused11/190 run, not an additional test count. PHP lint9files/Python compile/diff-check passed. Read-only migration status33Ran/no new migration. Local web/login200 and managed SAP worker health running=true checked after final verification. Current data setup gaps are documented; no further activation/connection work pending for source2.
