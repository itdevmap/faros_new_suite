> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Premium V3 — screenshot comparison

Execution17–18November2026; evidence folder keeps task start date17November. Open [gallery](../../evidence/global-premium-v3/2026-11-17/index.html). All eight references were visually inspected, plus assets/ui08/09 for weekly budgeting. Main desktop captures1672×941; mobile390×844. Dashboard first gate also used1366×900/1024.

## Source matrix

| Scenario | Evidence / result |
|---|---|
| Explicit local fixture | All module/tab roots captured; read-only, no operational evidence fabricated |
| Synthetic other-company Testing, CompanyDB A | All module/tab roots captured in isolated QA schema; NOT live SAP |
| Same synthetic company, CompanyDB B | Same roots, same panel geometry; no CompanyDB template selection |
| FAROS Testing all permitted sources | Same roots; audited QA3-account metadata verifies multi-bank master; no transactions seeded by UI harness |
| Empty source | Premium panels remain present; unknown financial values remain unknown |
| Loading / failed request / retry | Premium loading and error captured; retry succeeds; source mutation is not auto-retried |
| Source unavailable | Rejected source returns premium context error, no stale finance page |
| Restricted role | Real403 with premium shell and no admin data; mobile also captured |
| Missing page | Real404 with premium shell |
| SMA Testing actual user session | NOT TESTED visually; local read-only registry audit found one active source with historical metadata-test timestamp. No current user browser credential/session available to this isolated QA harness |
| PMO Testing / PMO Production | NOT TESTED: no active local PMO source |
| Other actual Production / Staging | NOT TESTED: no active Production source; no configured Staging runtime. No source activated or business data created for screenshots |

## Per-page comparison

| Page | Target / composition inspected | Result and justified differences |
|---|---|---|
| Dashboard |01:4KPIs, chart+progress, budget/closing+alerts+activity | Same slots across providers; unknown points not fabricated. Breadcrumb/source filters and truthful labels add controls beyond image |
| Bank |02:transactions / candidates+allocation / insight | Shared3-column workspace. Empty prerequisite message moved into insight, avoiding extra source-dependent card. Existing real proof/filter fields retained |
| Statements |03:inbox / document / extraction | Shared3-panel inbox and6tabs; actual inbox stores provenance, not email body. No invented OCR confidence or clean-file status |
| AR/AP |04/05:list / evidence-review / insight | Shared3columns, correct module labels; extra empty card removed. Financial proof columns and service actions retained; not a recreation of illustrated totals |
| WC |06 andassets08/09:weekly table, chart, budget/risks/cutoff/funding | One table/insight frame, compact same filter slots, plan/actual chart. Extra source quality/reserve/evidence columns necessary; future actual null |
| SAP |07:configuration + sync and history | Same existing operational form, canonical root; no automatic test or sync during screenshot |
| Admin |08:roles, matrix, workflow and audit | Same existing authorized controls, canonical root; counts follow QA metadata, not picture numbers |
| Reports / Bank master |SharedV3 language, no dedicated targetPNG | Authorized report filters/history/export and multi-bank identity master preserved |

Inspected sidebar alignment, header, mint/white/green palette, card radius/shadow, tabs, filters, tables, action states, detail panels and mobile overflow. Automated geometry compares panel x/width across sources, latest Bank also y. Source content/row count and valid error/permission text differences are expected. Geometry equality is not proof of pixel-perfect reference reproduction or business correctness.

Corrections from comparisons: stable scrollbar gutter; shared bottom-card minimum height; all-source WC styles; no JS hiding source filter slots; one component mount; AR/AP and Bank empty explanations inside existing panels; null-aware report KPI; readable Dashboard alert labels. Final delta captures supersede earlier screenshots for changed Dashboard/Bank/Report pages.

## Evidence interpretation

Initial per-stage browser gates: Dashboard64/0, Statements87/0, Bank74/0, AR/AP143/0, WC126/0. They overlap later checks and must not be summed as unique UAT cases.

Final main sweep:672PASS/0FAIL,204PNG, then harness stopped on invalid numeric CSS selector while checking404. No app JS error; corrected selector checked in separate states gate15PASS/0FAIL,4PNG. Latest focused delta:127PASS/0FAIL,38PNG; rechecks final visual changes including all four null-aware report KPI slots and Bank panel x/y/width parity. Both raw results remain available; this is not described as one uninterrupted clean main run.

Functional UAT checklist remains revision1 and unchanged; technical screenshots do not pass its67functional cases. Actual source acceptance and user visual review remain open. No100%precision or SAP integration acceptance claimed.


## Fresh reverification - 18 November 2026

Supersedes earlier SMA visual NOT TESTED and management detail exception. Read docs/reviews/UI_REVERIFICATION_RESULT.md. Actual authenticated registered SMA Testing plus all other available source choices captured; five legacy/empty-state gaps fixed; all final deep-structure checks PASS. No UI-source acceptance claim is inferred from older partial/merged runs. Current proof:46tests1759assertions, actual224pages/1458checks,34interactions and synthetic1865checks. Financial UAT and unavailable SAP Production/Staging remain separate.
