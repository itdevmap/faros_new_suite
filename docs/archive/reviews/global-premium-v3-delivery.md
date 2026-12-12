> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Global Premium UI V3 — implementation and handover

Execution17–18November2026. Status: **IMPLEMENTED_LOCAL_QA_VALIDATED_REAL_SOURCE_ACCEPTANCE_PENDING**. User authorized one premium application across every source; no new business phase. Earlier global checkpoints saying Bank/AR/AP/WC pending are superseded by this delivery. Do not claim universal source acceptance or100%reference precision yet.

## Root cause and correction

WorkspaceController chose premium fixture pages vs operations pages by mode/environment; the shared shell also selected different classes/styles/JS mounts. Missing fixture could return layouts.app legacy roots. This made the same module a different UI after source switching.

The application now uses one canonical root per module, data-only adapters for fixture/operational evidence, one source-independent shell and component-based mount. Controllers retain financial services, permissions, source/version/query scopes and action routes. Report simulation gets a safe empty provider before any financial calculation/history query. Source switching keeps named module/tab, discards old account/import/case/filter IDs and uses serialized partial navigation with loading/error states. Error/restricted pages also use the shell.

Dashboard, Statements, Bank, AR/AP, Working Capital, SAP, Admin, Reports and embedded multi-bank master are covered. Bank/AR/AP gained the reference's list/evidence/insight composition; Statements has three-panel inbox; WC has weekly table/chart/insight. All operational forms, quarantine/scan/parse/approval/history/export remain. Frontend Testing workflow buttons reflect existing TestingWorkflowAccess rather than hardcoded actor separation; backend rules unchanged.

## Files, contracts and relationships

- Full changed-source inventory: GLOBAL_PREMIUM_V3_CHANGED_FILES.md; machine SHA manifests source-before/source-after/changed-source-files JSON in evidence.
- Canonical routes/providers/components and relationship diagram: ../UI_GLOBAL_STANDARD.md.
- Baseline route/legacy inventory and root-cause audit: ../UI_SOURCE_INDEPENDENCE_AUDIT.md.
- Manual: ../guides/GLOBAL_PREMIUM_V3_USER_GUIDE.md.
- Comparison matrix and deviations: ../UI_SCREENSHOT_COMPARISON.md; gallery evidence/global-premium-v3/2026-11-17/index.html.

No services/jobs/models/routes/config/migration source changed; protected-source-check.json confirms. Existing18migrations in local and Testing remain; no schema/ERD/data-dictionary change. Recent concurrent OperationalDashboard correction was preserved, not rolled back. No Git/.git available; SHA/ZIP baseline used.

## Verification and audit evidence

Latest results across234unique regression cases:234PASS/0FAIL,3595latest assertions. The broad234run had3Blade compilation failures in Report Center after a late UI edit; whitespace correction was followed by52affected tests/1092assertionsPASS. regression-latest-summary.json explicitly merges latest per-case results; not a claim of one clean234test invocation. Earlier presentation tests were updated to canonical contracts instead of obsolete preview JS/legacy fallback assumptions; guest/inactive/source/permission/Production/no-write/unknown negatives remain.

Final main browser sweep:672PASS/0FAIL/204PNG; a harness CSS selector error interrupted the terminal404check. Corrected states-only gate:15PASS/0FAIL/4PNG. Latest changed-page gate:127PASS/0FAIL/38PNG, including real non-vacuous four-KPI null assertions and Bank x/y/width parity. Earlier stage gates are retained separately and overlap; do not sum as unique UAT. All main/tab roots compared across fixture, two synthetic Testing CompanyDBs and FAROS Testing; mobile, loading/error/retry/source rejection/restricted/missing/multi-bank captured. 31PHP source files lint clean.

Both signed local/Testing audit chains valid;18migrations each; user web8871/loginHTTP200. All own QA servers/browser processes stopped; synthetic users/grants/sources/company/bank metadata retired; no original upload/financial approval performed. No user role/source/credentials changed. No scan bypass, queue job execution or SAP write/live request. Existing deferred Testing jobs preserved by no workers in QA harness.

## Security and performance limits

Existing RBAC/company grants, namespace (`company_id`,`sap_data_source_id`,`environment`,`company_db`), stale-source revision, approval/version/capacity and external evidence tests remain. Preview financial POST409 remains. Real403/404 and JSON security responses verified; safe errors contain no raw exception/credential payload. Existing financial services and signed evidence remain authoritative.

Source switch uses one serialized POST followed by its server redirect GET through existing partial navigation; browser document stamp remains unchanged across all4choices. Server pagination and existing component-specific background behavior retained. No new cache/unbounded query/poll loop. Existing bounded bank-consumption lookups are moved out of Blade without changing business behavior; no performance benchmark or elimination of all pre-existing N+1 claimed.

## Remaining acceptance and next operator

Local metadata audit found active company SMA and one Testing source with historical metadata-test timestamp. **SMA real-session screenshot NOT TESTED**: isolated QA harness has no existing user's authenticated browser session/credential. PMO/Production sources and Staging runtime unavailable, NOT TESTED, never PASS. Nothing activated or seeded in Production for screenshots. Synthetic results do not establish live SAP reachability, completed workflow UAT or100%pixel fidelity.

Open web8871, Ctrl+F5, log in normally and select SMA–Testing. Check the same Dashboard/module/tab composition against gallery, then record actual-source visual acceptance. Continue functional UAT using existing checklist, never mark67cases from UI screenshots. Approval of final visual delivery remains with user; no phase advance or deployment follows automatically. Preserve any parallel UAT results.

Rollback: review current hashes, restore only owned changed files from source-before.zip, remove only confirmed new owned files and clear compiled views. Retain finance/audit/uploads/history, migration state and other agents' work. Legacy roots stay on disk as rollback references, not runtime fallbacks. No database rollback.


## Fresh reverification - 18 November 2026

Supersedes earlier SMA visual NOT TESTED and management detail exception. Read docs/reviews/UI_REVERIFICATION_RESULT.md. Actual authenticated registered SMA Testing plus all other available source choices captured; five legacy/empty-state gaps fixed; all final deep-structure checks PASS. No UI-source acceptance claim is inferred from older partial/merged runs. Current proof:46tests1759assertions, actual224pages/1458checks,34interactions and synthetic1865checks. Financial UAT and unavailable SAP Production/Staging remain separate.
