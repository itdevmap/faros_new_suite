> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Global source switching — 2026-11-17

User explicitly requests source switching globally rather than per module. Previously the header Company/Source controls were disabled and operational mode was mostly carried by URLs. The new shared header has an authenticated Company/Source picker and **Terapkan Global**. Actor-bound session context carries mode, company, source, environment, source version and a fresh form revision. No schema/migration, permission grant, real bank account, SAP sync/business write or new business phase is introduced.

## User journey and behavior

Refresh → choose company/SAP SMA Testing in the header → Terapkan Global → source overview → navigate modules. Selecting SAP selects the matching company/environment. All finance pages switch to operational mode even if an old URL says preview; configuration menus retain the selection. No local fixture is substituted when a source has no business snapshot. Configuration-only Admin lands on a source overview, and finance403 keeps the source picker while retaining403 and showing no financial data.

Simulation can be explicitly chosen in local/testing. It clears the prior source/company and blocks live financial mutations; reports/exports that are intrinsically operational return to the simulation Dashboard. Production SAP choices remain gated, and simulated mode is not available in a production application. FAROS operational all-source options retain deliberate consolidation/Holding/funding workflows with original peer permissions. An explicit SAP selection restricts all supported queries to one source.

The initial user session is not silently changed. Actual registered sources are offered according to rights; the user applies their own choice. This task does not claim new real financial snapshots or external UAT. Existing SMA metadata/GL connectivity evidence remains separate.

## Enforcement and audit

Routes GET `/context` and POST `/context/source` use existing auth/active/session/CSRF. Selection validates permitted companies from active role/company access, source namespace/version/active state and environment. Revalidation occurs on each request. Revocation/deactivation/version changes invalidate the context and require an explicit new selection; no silent fallback to simulation. Contexts are bound to actor IDs, so an account cannot inherit another actor's choice.

The web middleware normalizes mode/company/environment/source for financial GETs, rejects conflicting namespace inputs and guards financial POSTs with the current context revision. JS attaches that revision before ordinary and XHR form serialization; old tabs fail409. Existing controllers/services still enforce permissions, approval separation, cut-off, double-counting and source evidence. No permission bypass or alternate financial engine was added.

Request-bound Eloquent scopes cover SAP source/snapshots/runs, bank accounts, statements/imports/transactions/mailboxes/fetch runs, reconciliation cases/snapshots, cash workflows/snapshots and AR/AP settlements. Indirect records bind through their actual bank account. Report queries restrict environment and company membership. Full report payload reads/exports additionally require source identity; new captures bind context in encrypted payload and recompute their canonical content hash before creation. Existing captures are never rewritten. Historical metadata can remain visible within permitted company, while incompatible/unknown-source payloads require all-source context. Console jobs have no HTTP context; existing explicit queued-job source/version guards remain authoritative.

Metadata-only signed events: `workspace/source_context.changed`, `.rejected`, `.invalidated`, in addition to existing access-denied and capture events. No usernames, SAP credentials, cookies, bank numbers or provider response bodies are added to audit. Source context does not authenticate balances or approve external evidence.

## File and migration impact

New: GlobalSourceContext service; ApplyGlobalSource middleware; GlobalSourceController; shared picker, overview and403 views; global-source.js; GlobalSourceTest; global-source-browser-check.py; manual/plan/delivery/evidence. Narrow changes: bootstrap middleware/403 renderer, AppServiceProvider request scopes/capture hooks, authenticated routes, shared header, V3 shell and Dashboard mount, source-picker responsive CSS, legacy management source input, lazy Bank GL details-open loading. Source archive/diff/hashes list exact deltas, with other Report Center/RBAC and SAP amendments preserved.

No new table, column, foreign key, index, migration or relationship. Entry schema17 migrations, including independent approval-policy work. Existing session storage and signed audit are reused. New report JSON field `global_source_context` contains only mode/company_id/source_id/environment/source_version; revision/actor IDs are session data and not copied into report identity. Report financial calculations, approvals, hashes of existing records and encryption keys are unchanged.

```mermaid
flowchart LR
    Picker[Global Company and Source picker] --> CSRF[Authenticated CSRF POST]
    CSRF --> Session[Actor-bound session context and revision]
    Session --> Check[Recheck rights and active source version]
    Check --> Queries[Company environment and source query scopes]
    Queries --> Modules[Operational modules and reports]
    Check --> Stale[Invalid context requires reselection]
    Session --> Forms[Reject old form revisions]
```

## Verification

Final executed evidence is summarized in `docs/evidence/global-source/2026-11-17/verification-summary.json`. Global browser checks cover preview→SAP A→all modules/configuration/reports→SAP B→old-tab rejection→preview→deactivation→explicit recovery, responsive widths1672/1024/390, no automatic SAP GL/test/sync/approval call. The separate Bank GL browser regression verifies its actual save path using explicitly synthetic SAP HTTP contracts. New PHP tests exercise query isolation even for two sources of the same company, permission revocation, source version changes, conflicting inputs, actor binding, old form revision, capture hash/source binding, CSRF and preview guards. No real user's context or financial rights are changed by QA.

Failures are retained honestly: a positive navigation test initially expected a403 from a role that legitimately has an admin tab; a later report-tab test needed an explicit synthetic granular report-view role. The first browser setup hit the existing self-access-expansion guard; it was corrected to use an independent ephemeral Admin, and the two partial QA setups were retired with audit. An early QA wait returned before POST navigation; waiting for a new context revision resolved it. Browser found a missing sidebar-toggle contract in the new overview, which was corrected without weakening JS-error checks. No negative test, role guard, company grant check or financial invariant was disabled.

## Manual, limits and rollback

Follow [the user guide](../guides/user-manual-global-source.md). The source picker is global; period/cut-off/object selection still serves each module's analysis and immutable historical snapshots. It does not guess bank identity, enable antivirus/workers, parse the BCA-specific layout, post SAP or fabricate business data. Source-specific context is for one namespace; choose all-source scope for legitimate cross-company analysis and legacy/mixed report archives. Context is per session, not a shared preference for all users/devices. No production/load certification or live financial UAT is claimed.

Rollback owned source deltas only after checking intervening work. End affected sessions or clear only the new context key/invalid marker when rolling code back; preserve accounts, captures, audit, source versions, encryption keys, migrations and other sessions. No database reset or populated rollback is needed. Local review is ready; no Phase11/12/Production transition is requested or implied.


## Final verification and session concurrency

Executed full suite: **361 tests / 4,106 assertions PASS**, 10:29.913, 118 MB (`phpunit-full.txt`). This run precedes the final authenticated-session locking and invalid-picker polish. After those changes, the final focused suite passed **65 tests / 547 assertions**, 31.488s, 100 MB (`phpunit-final-focused.txt`), covering global context, authentication/security, Bank GL, TLS and Report Center RBAC. The final browser run passed **43/43 checks**, with six screenshots, responsive layouts and no JavaScript errors. Separate Bank GL browser regression passed **24/24** after lazy GL loading/global header, before session locking. Final PHP lint passed eight files; Pint passed four owned PHP files; Blade compilation passed; existing app8871 login HTTP200.

Authenticated routes use Laravel native session blocking (120-second lease, 15-second acquisition wait) backed by existing cache_locks. A lock acquisition timeout returns423 with a reload message. Two independent QA PHP servers sharing one browser session confirmed that an older in-flight response cannot restore the previous context after a switch. This is bounded session serialization, not load/performance certification. Queued jobs retain their original explicit source identity and source-version checks.

Actual local read-only inspection: SMA Testing is offered to the existing configuration Admin; source version3; business snapshot count0;17 applied migrations; signed audit valid. The task selected no real user's context, changed no financial grants or source version, created no real bank account and made no SAP request. Browser QA masters were synthetic Testing-only, retired with signed audit; ephemeral servers/Chrome stopped. Screenshots and JSON are under `../evidence/global-source/2026-11-17/browser/`. `changed-files.json` and `source.diff` describe final source deltas against the pre-change archive; concurrent Report Center/ApprovalPolicy import formatting is preserved, not claimed as this feature's behavior.

Final screenshot review identified a Chrome captureBeyondViewport rendering artifact. QA now waits for two animation frames and captures the visible viewport; no application layout change was needed. Six added checks verify workspace/main/topbar positions clear of desktop sidebar. Final browser result43/43, cleanup/audit/process shutdown all verified.
