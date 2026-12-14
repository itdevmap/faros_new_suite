# Explicit holding company configuration

Maintenance within the existing weekly planning phase. See [review and evidence](../reviews/MEMORY_HOLDING_CONFIGURATION_20261212.md).

```mermaid
flowchart LR
  User --> UserRoles --> Roles --> Permissions
  Permissions -- admin.companies --> HoldingConfiguration
  HoldingConfiguration -- versioned explicit choice --> Companies
  HoldingConfiguration -- atomic signed event --> AuditEvents
  Companies -- active legal entity membership --> WeeklyPlanning
  WeeklyPlanning --> BankAccounts
  BankAccounts --> SapDataSources
  WeeklyPlanning --> CashWorkflows
  CashWorkflows -- independent review and approval --> CashSnapshots
```

Data dictionary additions to existing `companies`:

| Field | MySQL type | Default | Meaning |
|---|---|---|---|
| is_holding | nullable boolean / tinyint(1) | NULL | NULL uses explicit legacy environment ID default; 1 designates holding; 0 explicitly designates operating company |
| holding_version | unsigned integer | 1 | Optimistic version incremented with each actual explicit designation change |

No new table, FK, source binding or financial balance column. No designation backfill; existing companies keep NULL/1. ORM mass assignment does not allow these fields: the authorized service sets them explicitly. Inactive companies cannot qualify, including via environment defaults. Multiple explicit holding companies are supported as before; a funding leg must connect one holding with one operating company.

The application service authorizes before company lookup, locks actor/role/target company, checks current version and active state, then persists decision and authenticated `company.holding_changed` event in the same transaction. Current idempotent choices do not emit duplicate events. Stale saves fail even if the submitted choice coincides with the current choice.

Funding save and submit/review/approve validate the current designation. Scoped company locks and current locking reads prevent a stale REPEATABLE READ snapshot from silently approving a removed designation. Existing source/version/environment/currency, cutoff, two-company access, independent actors, capacity, timing and double-counting checks remain. Existing approved snapshot payloads are not rewritten by a configuration change.

Migration `2026_12_12_000001_add_company_holding_designation.php` is additive. Down refuses whenever any explicit choice or changed version exists. Preserve signed historical decisions and use a reviewed forward repair once choices exist. Runtime DB account retains CRUD-only grants; the guarded loopback migrator uses separate process-only setup credentials.

Worker startup memory uses no schema: a finite CLI process budget of at least 512 MiB is required before runtime lock or queue consumption. Existing decoder guard, adaptive collection paging, encrypted spool caps and exclusive managed worker lock are retained.
