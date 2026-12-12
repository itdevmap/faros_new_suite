> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- V2_CURRENT -->
> **Status 19 November 2026:** Hasil terbaru ada pada DELIVERY_V2.md dan delivery-summary.json; laporan bawah historis A. [Penyerahan aktual](delivery-v2.md), [panduan](user-guide-v2.md), [ERD](implemented-data-model.md). Isi di bawah dipertahankan sebagai audit/rancangan PHASE A bertanggal 18 November, bukan status runtime terbaru atau permintaan approval ulang.
<!-- /V2_CURRENT -->

# 17 — PHASE A execution and evidence report

Date:18November2026 WIB. Verdict: **audit/design deliverable complete, implementation not started**. Functional FAROS V2 acceptance remains NOT EXECUTED; known gaps/blocked source contracts are in [01](01-existing-system-audit.md) and [16](16-implementation-scope.md). Final artifact checks and current source comparison: [verification summary](../../faros-v2/evidence/verification-summary.json).

## Executed in this task

| Check | Command / evidence | Actual result / limit |
|---|---|---|
| Source baseline inventory | `python docs/faros-v2/evidence/audit_repository.py before` |397 first-party/reference files,1.112 PHP symbols; source hashes/versions saved; no git status available because no Git/.git |
| Local DB metadata/counts | `php docs/faros-v2/evidence/database_readonly.php local` | SELECT-only transaction rolled back;52tables/18migrations;1active company/1SAP source/2accounts/259bank transactions |
| Testing metadata/counts | Same utility with `testing` | SELECT-only;52tables/18migrations; retained synthetic history counts labeled, no live UAT inference |
| Audit chain/head | Existing authenticate method per event inside consistent SELECT snapshot, compare sequence/head | Local1.149/Testing7.275 authenticated events; both valid at read time. No FOR UPDATE or appended event; not a substitute for privileged trigger verification |
| Applied migrations | `php artisan migrate:status --no-ansi` |18 Ran in local, both DB migration tables18; no up/down/reset executed |
| Runtime routes | `php artisan route:list --json` |71 routes saved; introspection only, no finance/SAP action invoked |
| Test catalogue | `php vendor/phpunit/phpunit/phpunit --list-tests --no-progress --colors=never` |458 named tests/variants,63 Test files; **listed, not run** |
| Parser/scorer diagnosis | `php docs/faros-v2/evidence/parser_diagnostic.php` |6 observations; four1k-row parse scenarios and two scoring date probes;0 DB queries, no saved models/queues/HTTP |
| Server health | Anonymous GET loopback8871 `/up` |HTTP200; [health](../../faros-v2/evidence/health.json), does not prove authentication/business/source health |
| Docs/evidence validation | `python docs/faros-v2/evidence/verify_artifacts.py` |Final exact checks/counts in summary; numbered docs, links, source references, evidence consistency, no runtime diff and30-topic plan |
| Source after comparison | `python docs/faros-v2/evidence/audit_repository.py after` |Exact differences saved, not inferred; no task-owned app mutation |

## Diagnostic actual vs expected

For1.000 valid CSV records, both manual and auto returned1.000/0errors and validated source. This is a parser-only observation, not pipeline or UAT pass. For990valid+10invalid dates, manual returned1.000/10errors/source invalid; auto raised PARSER_DATE_AMBIGUOUS without per-row returned ledger. The first preserves error/null behavior, the second confirms the P0 inventory gap. Date+7/+8 scorer probes both returned70 from exact amount/reference: no proposed±7 filter exists today. No claim that either score alone is safe to match.

Reproduction uses explicit synthetic labels and transient model instances; synthetic CSV was deleted from its owned evidence path after use. Frozen date applies only to that PHP process. Original business files and data were not opened/copied or changed by the diagnostic.

## Historical evidence used, not rerun

[SMA readiness verification](../../evidence/sma-reconciliation/2026-11-18/verification-summary.json): prior75unique/557latest assertions plus separately recorded currency delta; actual Bank/AR/AP results still partial. [Dashboard verification](../../evidence/dashboard-operational-verification/2026-11-18/verification-summary.json): prior actual55checks/17captures and separate synthetic/backend evidence. Earlier447-case failure/skips and later deltas remain history; this task makes no clean-full-suite claim or sums overlapping cases.

No fresh authenticated screenshot/browser interaction was needed for documentation. [Visual index](../../faros-v2/evidence/visual-reference.html) contains current reference inspection and explicit historical links; reference/mock numbers are synthetic. No pixel-perfect, actual V2 GUI or end-to-end financial acceptance claimed.

First artifact-check attempt failed because the checker used a greedy Markdown-link regex and combined several valid adjacent links into one target. Corrected the checker, retained [attempt01](../../faros-v2/evidence/verification-attempt01.json), then reran validation. This was a documentation-check utility defect, not a runtime test failure or a reason to hide failed evidence. PHP audit utilities separately passed syntax checks.

## BLOCKED / NOT EXECUTED

New V2 row-ledger pipeline, automated matching/unique reservations,10-user load/concurrency, full30-topic regression, actual13companies/60accounts, source metadata/DP/composite history verification, Gmail consent/live fetch, real EICAR/OCR/provider verification, privileged trigger visibility and Production/Staging certification are not completed by PHASE A. Missing runtime services/gates remain disclosed rather than simulated. Canonical UAT JSON untouched; no reported business case was upgraded to passed.

Current scope changes documentation/evidence only. No regression suite run is appropriate to claim financial safety for code that has not been changed; the proposed future test plan specifies the necessary per-slice checks.
