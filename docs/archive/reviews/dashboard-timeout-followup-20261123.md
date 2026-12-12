> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Dashboard timeout follow-up — 23 November 2026

Scope before action: user confirms Kas & Laporan Keuangan tab. Read startup/current/decision/handover, Dashboard monitoring architecture, prior Dashboard period delivery, and active BANK_GL_VISIBILITY_SCOPE_20261123.md. Financial overview GET and directly related reporting/source-proof reads only. Phase09 unchanged; 33 migrations remain Ran; git unavailable.

Findings: actual local user4 requests at15:04:47,15:06:03,15:06:34,15:07:49 UTC (22:04–22:07 WIB) hit PHP30-second fatal deadlines while reading/decrypting/projecting source evidence. New September source is published15:01:18UTC, periodSeptember1–30,5554rows. Other retained snapshots/periods remain separate; a September sync alone does not create one combined September–October snapshot. No claim of failed SAP sync solely from this Dashboard error.

Concurrent change ownership: active Bank Difference visibility work modified OperationalDashboard and added a web-only60-second overview GET execution budget in ManagementReportController.page at22:08WIB. Preserve that work. Existing normal-login browser evidence in docs/evidence/bank-gl-visibility/2026-11-23/browser/checks.json now records native financial-period submit200 and seven checks passing after the change. Do not claim those are newly run browser tests in this follow-up.

Own files: this review, focused retained-data read-only probe/evidence, documentation status notes. No runtime mutation planned unless current verification reveals a reproducible remaining defect. Acceptance: actual SMA Testing October and extended period can calculate with exact parameters, no missing evidence converted to zero, no finance/security changes or SAP HTTP. Confirm the existing web budget is limited to GET overview and source/permission/financial POST guards are unchanged. No broad unrelated test suite.

Rollback: documentation/owned helper only; no finance/source/session/approval rollback. Do not restore concurrent controller/service edits. No DDL or ERD change.

## Verification completed

No additional runtime edits were necessary: the concurrent, already-applied web-only60second overview GET budget directly addresses the logged30second fatal. Runtime hashes were captured before this follow-up and remain unchanged. Do not claim this follow-up introduced that controller change or overwrite its owner.

New retained-data probes (guarded local DB, actor4/company1/source1/Testing/IDR, CLI—not authenticated browser):

| Period | Time | Queries | Financial/security fingerprints | External SAP HTTP |
|---|---:|---:|---|---:|
| 1–31 October2026 |14.087s|1023|unchanged|0|
| 24September–31October2026 |10.765s|1021|unchanged|0|

Probes include ManagementReports.calculate plus OperationalDashboard.build, including current Bank Difference and AR/AP adapters. No finance mutations, source sync, approvals, permission changes, migration or production activation. Bank259transactions retained;2historical allocations qualify at31October, later approvals are excluded. Missing historical AR/AP evidence stays unknown. Cold Bank Difference projection was initially pending/null, then existing warming made the same-date pair available; no fakezero inserted. Do not equate these display checks with financial approval or business UAT.

Fresh automated tests: **3 passed/56assertions**,13.98seconds, isolated guarded Testing DB. Native overview period submits for available providers, reversed-date feedback, global company/environment rejection and readonly preview remain valid. Evidence:tests.xml/tests.txt; actual probes:october.json/extended.json. These are new results; prior browser seven-case200 evidence belongs to the Bank GL visibility task and is cited only as existing related evidence. No new screenshot or authenticated browser pass is claimed here.

User recovery: open /dashboard?mode=operational&monitoring=0, refresh once with Ctrl+F5, confirm SMA/SAP SMA Testing, set the date range and apply once. Wait for the actual loading state to finish; no re-upload or repeat sync needed for this Dashboard timeout. Missing period-specific evidence remains visibly unavailable. If another failure occurs, preserve exact range/time/request ID for diagnosis rather than attributing every generic error to timeout.

Limitation: no arbitrary-period/concurrent-user performance SLA; current source authentication still takes about11–14seconds in the inspected CLI scopes. Current native browser200 evidence covers October after the controller change, not every possible selected range. Existing statements, source completeness and funding inputs remain separate requirements. Canonical UAT unchanged.
