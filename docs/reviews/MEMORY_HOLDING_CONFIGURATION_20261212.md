# Memory safeguards and explicit holding configuration — 2026-12-12

## Authorized scope before implementation

User requests durable SAP memory repair and an application location to designate actual holding companies. Existing phase maintenance only. No company will be designated by this delivery; an authorized administrator must explicitly select it.

Changed menus: SAP Sync worker startup; Administration → Company Access; Working Capital → Funding Holding. Direct impact: funding contributions/distributions, forecasts and their approval/source/capacity guards. No unrelated module sweep or new live annual SAP sync is planned: completed PMI snapshot remains evidence, not a new approval.

Ownership: SapRuntime and routes/sap-runtime.php startup safeguards; Company model and one additive companies migration; new HoldingConfiguration service, controller/route and admin partial/responsive CSS; WeeklyPlanning membership lookup, weekly controller and funding views; focused tests and delivery documents/scripts. Shared dirty files receive scoped hunks only. Prior work, credentials, source settings and financial records remain preserved.

Acceptance: managed worker establishes a finite process memory budget before consuming jobs, retaining adaptive paging and bounded spool; authorized admin can explicitly set/clear holding with version conflict protection and signed audit; legacy environment IDs remain defaults only for companies without explicit designation; inactive companies never qualify; server permissions, source/environment/currency isolation, independent approval, capacity and double-counting negatives remain effective. Mint UI explains status and links to configuration. Technical fixtures are not business UAT.

Schema: nullable companies.is_holding (null = legacy default, true/false = explicit choice); companies.holding_version (positive integer, default 1). No table/data reset. No designation backfill.

Rollback: restore only owned hunks from task preimages; stop/reload an idle managed SAP worker if required. Migration down refuses removal after any explicit designation/version change to preserve decisions and audits. Never reset other agents' dirty work or delete operational snapshots. Production schema rollback requires a reviewed forward repair if designation data exists.

## Evidence and delivery

Delivered on the existing local installation. No real holding company has been chosen. The source selector and historical PMI completion remain unchanged.

### Changed files

- SAP: `app/Services/Sap/SapRuntime.php`, `routes/sap-runtime.php` enforce a finite process memory limit of at least 512 MiB before acquiring a runtime lock/consuming jobs; low/unlimited CLI defaults become 512 MiB. Existing larger finite limits remain. Web/global PHP configuration is untouched.
- Registry: `app/Models/Company.php`, migration `2026_12_12_000001_add_company_holding_designation.php`, new `app/Services/WorkingCapital/HoldingConfiguration.php` provide explicit nullable membership, optimistic versioning, authorization and atomic signed audit. Environment IDs are only defaults for untouched companies.
- UI/routing: `AdministrationController.php`, `routes/web.php`, both administration Blade variants, new `workspace/partials/holding-configuration.blade.php` and `public/css/holding-configuration.css` add searchable, paginated controls; mobile rows display actions without horizontal scrolling.
- Consumers: `WeeklyWorkspaceController.php`, `WeeklyPlanning.php`, `weekly/funding.blade.php`, `weekly/funding-positions.blade.php` consistently use effective holding membership. Funding checks use current locked company reads; missing configuration links to the exact admin section for authorized admins or explains who to contact.
- Tests: new HoldingConfigurationTest/SapWorkerMemoryTest; one new WeeklyWorkspaceTest flow; one isolated fixture precondition repair in SecurityPhase02Test. Helpers: guarded holding migrator, read-only delivery/engineering audit script, synthetic Testing QA fixture and normal-login browser harness.
- Documentation: architecture/data dictionary, administration and PMI manuals, this review, new combined user guide, decision/current phase/handover entries. Exact code/helper SHA manifest and scoped diff: `docs/evidence/memory-holding/2026-12-12/owned-files.json` and `owned.patch`.

### Migration, relationships and audit

Additive migration applied to guarded MySQL8 Testing and local targets; existing 33 migrations remain Ran, new migration is batch30. Existing company IDs1–4 remain; all actual designations NULL/version1. No new table, no financial/source reset, no actual holding inference. Down refuses once explicit decisions exist. Runtime CRUD grants remain unchanged and tested; setup credentials stay process-only.

Canonical [relationship diagram and dictionary](../architecture/HOLDING_CONFIGURATION.md). User → Role → admin.companies authorizes HoldingConfiguration → Company; atomic signed audit records before/after status/version/company; BankAccount → SAP source remains independently scoped; CashWorkflow → approved CashSnapshot remains immutable and separately approved. Current idempotent saves emit no duplicate event, stale/inactive/unauthorized changes fail, audit failure rolls back designation/version.

Engineering delivery event `7727032f-9af5-43a5-918b-421cc986e3c8` is authenticated and binds the code/helper manifest SHA. Browser designation events were authenticated in isolated Testing; QA identities were retired with history retained. No actual company configuration was changed by the delivery.

### Focused verification

82 unique latest technical cases / 564 assertions PASS, deduplicated by method/data-provider case in `test-verification.json`. Scope: holding form/service permissions, legacy defaults and explicit false override, inactive/absent/invalid/stale/idempotent decisions, audit rollback/signatures, environment/currency/one-holding-per-leg checks; full weekly planning/funding regression including independent approval, capacity, cutoff, double allocation, revisions and native actual links; managed runtime/launcher/control, heartbeat, adaptive pagination, compressed buffer and exact decimals. Admin finance isolation, company grants/revocation, CRUD-only runtime and last-admin/self-escalation negatives were checked. No unrelated application sweep or canonical business UAT update.

Raw unsuccessful attempts are retained: the new weekly fixture initially lacked its synthetic SAP account-contract transport, corrected without changing business validation; an existing last-admin negative assumed an otherwise empty Testing schema, but two pre-existing active QA admins existed. Its precondition now isolates those users only within the automatically rolled-back test transaction; no permission guard was relaxed and no other QA user's state was committed. The first browser harness had a malformed JavaScript selector after successful save/clear; corrected selector, fixtures retired on both attempts. Initial XML/browser results remain available; they are not counted as passes.

Real decoder guard under **128 MiB**: synthetic 105 rows, requested sizes100→50→50→50, progress50/100/105, exact decimals and ordering preserved, peak37,748,736 bytes. No external SAP calls. New worker helper subprocesses test128M/-1/1G; inadequate preparation refuses before queue/runtime lock. Existing caps, one-row failure and atomic publication guards remain effective.

11 normal-login/CSRF browser checks PASS: first page10/second page3, explicit choice and version/token, desktop1672/1366 and mobile390 without page overflow, authenticated save and clear, exact Working Capital configuration link, no environment-variable instructions or JS exceptions. Screenshots in `browser/holding-desktop.png`, `holding-desktop1366.png`, `holding-mobile.png`, `holding-saved.png` visually inspected; mobile controls are fully visible. All owned synthetic QA retired and browser/server stopped. PHP syntax16 scoped files PASS; Blade compilation PASS.

Preservation (`before.json`, `after.json`, `verification.json`): 11SAP snapshots, 7cash workflows, 0cash snapshots, 5reconciliation cases, 435bank transactions unchanged; PMI run4133e09b remains completed with no error, managed SAP worker healthy, queue empty. No duplicate annual sync was requested. Prior [actual PMI recovery evidence](PMI_SYNC_RECOVERY_20261212.md) remains the61,303-row source verification.

### User guide and practical limits

Open **Administrasi / Otorisasi & Audit → Company Access → Penetapan Perusahaan Holding**, choose the actual company, select Holding, save. Requires admin.companies. The Funding Holding warning provides a direct configuration link when allowed. Detailed [user guide](../guides/HOLDING_CONFIGURATION_AND_SAP_MEMORY.md).

Changing legal-entity classification does not provide finance/company access, approve a budget or transfer funds. It can invalidate current funding drafts/dependent revisions; approved history is retained. No company has been designated for the user. Technical fixtures do not certify business UAT or another deployment. Process memory remains bounded: exceptionally large single records or spool overflow still fail cleanly rather than publish partial snapshots. Existing healthy local worker already launched with512M; no active job was interrupted. No new phase was opened; this completes already-authorized maintenance without an additional implementation approval gate.
