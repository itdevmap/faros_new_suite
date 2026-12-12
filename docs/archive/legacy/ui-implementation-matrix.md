> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Final Premium UI implementation matrix - 18 November 2026

Overall acceptance: **PARTIAL**, not COMPLETED. The current canonical UI proof is separate from missing functionality, external integration and business UAT. See [functional report](ui-functional-test-report.md), [visual comparison](ui-visual-comparison-report.md) and [delivery](../reviews/final-premium-delivery.md).

Owner authority: the attached FINAL PREMIUM UI IMPLEMENTATION instruction. Work was performed in the existing Laravel application at port8871, in UI-01 through UI-10 order. No new preview application, migration, SAP posting or business phase was introduced. Stage gates describe available local implementation/QA; they do not imply that unimplemented/external requirements were accepted.

| ID / menu | Canonical page for every source | Implemented / preserved | Local functional evidence | Outstanding acceptance |
|---|---|---|---|---|
| UI-01 Dashboard | workspace.pages.dashboard | KPI links, chart modes/weeks/axes, actual/forecast distinction, detail links, budget/closing/alerts/activity composition | dashboard-gate-final-clean:76 checks | Actual large-snapshot financial consumers remain capacity-limited; no live financial completeness claim |
| UI-02 Rekening Koran | workspace.pages.statements, statement-inbox | Three-panel inbox, server filters/private evidence selection, upload/progress/deduplication/quarantine/retry, existing PDF/mapping/approval/history | statements-gate-final:35; master-status-gate-verified:40; FinalPremiumInboxTest | Gmail pre-import attachment picker not implemented; live Google consent and scanner/OCR execution not established by UI fixtures |
| UI-03 Rekonsiliasi Bank | workspace.pages.bank | Paginated mutation table, source filters, candidate selection, bank detail, exact-decimal allocation preview/add/remove/reset, real draft/review/approval, transfer/GL panels | bank-gate-visual-final:33; bank-workflow-final:26 | Actual134MB encrypted snapshot exceeds128MB web budget; canonical safe error shown, no partial analysis |
| UI-04 Rekonsiliasi AR | workspace.pages.documents, module=ar | Invoice table, Incoming Payment detail, official source allocations, aging, source filters and actual FAROS evidence review | ar-workflow-final:29 | Source allocations are readonly; a separate editable local monetary allocation proposal editor was not added. Large actual snapshot read is blocked |
| UI-05 Rekonsiliasi AP | workspace.pages.documents, module=ap | Supplier bills, Outgoing Payment detail, official source allocations, aging and actual FAROS evidence review | ap-workflow-final:29 | Same distinction/limitation as AR; no SAP allocation writes |
| UI-06 Working Capital | workspace.pages.working-capital | Weekly budget, baseline/plan separation, actual bars, actual/forecast lines, cutoff/coverage/funding, existing independently approved workflows | wc-workflow:49; FinalPremiumChartTest | Live financial coverage/UAT not proven; null future actual remains unknown |
| UI-07 SAP | workspace.pages.sap | Real source/CompanyDB/environment configuration, encrypted credentials, TLS/test/sync/history forms; compact configuration disclosures | sap-credentials:34; SAP regression tests | Incremental sync explicitly disabled; no verified historical change-detection contract. No live sync executed for this UI audit |
| UI-08 Otorisasi | workspace.pages.administration | Roles/users/menu/actions/company/policy/audit tabs; role search in card, existing native dialogs/actions | admin-reports-workflow:64 shared with UI-09 | No real user roles/grants/policies changed for this task |
| UI-09 Laporan | workspace.pages.report-center; management-report for management detail | Six report kinds, real scoped filters/capture/history/export; common management detail page | admin-reports-workflow:64 shared, not counted twice | No dedicated report reference among the supplied ten PNGs; shared approved components used; actual external financial evidence remains separate |
| UI-10 Master Rekening Bank | workspace.pages.bank-master, embedded in Statements / Upload Manual | Company, masked bank identity, currency, environment, GL, status, real active/inactive form, pagination; verified SAP GL selector preserved | master-bank-workflow:24; master-status-gate-verified:40 shared with intake; BankAccountStatusTest | No dedicated master reference PNG; actual user banks were not toggled |

The official reference set contains eight numbered module references and two alternate dashboard/bank images, **not ten distinct module-specific reference images**. See the visual report for exact mapping.

## Available source/environment matrix

Actual authenticated browser: Fixture local, FAROS Testing, FAROS Production local data, SAP SMA Testing. Final accepted audit:224 page/tab records,1459 checks,0 failures. It compares canonical root/contract, KPI labels, tabs, table headers, panel frames/card titles and overflow. Private screenshot contents are masked. Raw methods/paths prove only navigation and global context selection, with no financial/SAP sync POST.

Synthetic guarded Testing database: Fixture, FAROS Testing/Production and two distinct Testing CompanyDBs; full final result is linked by [verification summary](../../evidence/final-premium/2026-11-18/verification-summary.json). Synthetic CompanyDBs are not live SAP verification. SAP Production, SAP Staging and other unavailable registered companies are **NOT TESTED**; none was created or activated merely for screenshots.

No reachable Legacy UI roots were found:11 canonical roots /42 reachable view dependencies, [code mapping and SHA256](../../evidence/final-premium/2026-11-18/canonical-code-proof.json), [71 runtime routes](../../evidence/final-premium/2026-11-18/routes.json). Older operations/premium root files remain on disk for rollback; embedded operations partials are still legitimate shared functionality. File presence does not mean a runtime fallback.

## Changes beyond presentation

1. Intake filters/selecting signed evidence stay in Inbox. Admin bank catalog pagination is independent of upload accounts; financial grants are applied before bounding the upload catalog. An authorized late account can no longer be displaced by unrelated admin-visible masters. Over500 upload accounts displays an explicit narrowing instruction.
2. Master status changes use the existing is_active field, POST/CSRF/source revision, admin.companies, locked expected state/source/company and duplicate active GL guard. Signed status audit contains sanitized metadata; financial history and quarantine are retained.
3. Actual-source audit exposed unbounded snapshot loading. SnapshotEvidence checks encrypted input size against available analysis memory, then reads bounded row batches. Existing row namespace/version hashes, whole-content hash, current snapshot/cutoff, coverage and audit checks remain. Oversized reads fail closed before allocating the134MB input; this is a controlled error, not a successful financial analysis.

Scope, ownership and rollback were recorded before each expansion in [plan](../reviews/final-premium-plan.md). [Owned source diff](../../evidence/final-premium/2026-11-18/owned-source.diff) and hash manifest preserve concurrent SAP work. No migration/schema change; existing18 migrations retained. Business UAT JSON was not marked passed by technical QA.
