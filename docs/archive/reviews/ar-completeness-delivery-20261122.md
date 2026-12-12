> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# AR completeness delivery — 22 November 2026 WIB

Implemented and exercised against the existing SMA Testing source. The system now reads older open invoices and exact native dependencies, analyzes them automatically, separates noncustomer receipts from AR, fixes installment residual comparison, and provides explicit source-readiness diagnostics plus a controlled SAP-report comparison tool. This is a local/Testing delivery; whole-company historical/customer-ledger certification and business UAT remain waiting for external evidence.

## Actual SAP result

Source1/company1/version3/Testing/IDR; no credential, company or grant mutation. Successful read-only source refresh c1d8925d-e1b0-497f-88a2-2aacc8783020 published snapshot a34a0cf2-8453-4c0a-b5e9-405a15e29026 with11,364rows. Normal activity period1September–18November2026, plus current open AR documents dated through18November and native referenced documents. Captured21November2026 16:42:43UTC /23:42:43WIB.350seconds actual SAP job; not a page-load synchronization.

1,172invoices are now captured:246 additional identities versus the previous926;243 invoices/journals predate1September. Every searched invoice/DownPayment/document-journal dependency was found (all3 recorded missing-dependency counts zero). Open/period DownPayments returned0; an earlier capability GET found an older closed DP, so0 is not a claim that no historical DP exists. Source also retains1,299IncomingPayments,819VendorPayments,330PurchaseInvoices,15PurchaseCreditNotes,2CreditNotes,6,723JournalEntries and1,004COA rows.

Final signed AR run34a22f5e-e36e-4796-aed4-057a6a4d3836:

| Metric | Actual result |
|---|---:|
| Native open invoice balance |250 invoices /Rp1,881,500,251.94|
| Overdue at extraction-date basis |120 /Rp709,779,031.28|
| Due on extraction date |4 /Rp8,197,316.71|
| DueSoon next7days |14 /Rp55,546,281.30|
| NotYetDue, including DueSoon |126 /Rp1,163,523,903.95|
| Aging0–30, including4day0 invoices |64 /Rp563,154,493.06|
| Aging31–60 |20 /Rp55,853,417.99|
| Aging61–90 |21 /Rp72,353,843.56|
| Aging>90 |19 /Rp26,614,593.38|
| FAROS source-evidenced MATCHED |631 /Rp1,103,237,571.54|
| Invoice system WAITING_SOURCE |529|
| Invoice NEEDS_REVIEW / DISCREPANCY |6 /6|

Native open balances and aging are known for all captured invoices;910native zero-balance invoices and12cancellation/reversal documents remain distinct from631FAROS verified matches. Native balance is not proof of a historical cutoff. The541 strict historical unknown balances comprise the expanded population. On the SAME926old invoice identities,530→531matched,384→383system-wait,6review/6discrepancy unchanged:one historical unknown resolved, none of the old known balances became unknown. Do not compare396old unknowns with541new unknowns as if populations were identical.

217account receipts and6supplier receipts remain in the SAP snapshot but are excluded from customer-AR payments.1,076customer payments:963matched,11partial,83unapplied,17cancellation review and2system-wait. The previous602unknown residual display is now19 on the corrected current scope:17cancellations plus2non-invoice relationships. Known unapplied subtotal is Rp26,174,188.92; final total remains null, not manufactured. A bounded GET for the2native type46references did not return documents through cutoff; no alternative identity, amount-only match or money application was guessed. Signed report/IR evidence remains necessary for those relationships and historical cancellation state.

## Implemented changes

Source coverage mode and bounded encrypted collector; exact identity closure; MySQL-persisted JSON coverage authentication; automatic AR analysis after sync; atomic request/source checks; source-readiness panel and permission-checked refresh action; explicit account/supplier receipt classification and document-type conflict; correct same-invoice multiple-installment residual sums; optimistic existing-analysis lookup without mutation locks and bounded read retries; native invoice-row report comparison with encrypted private artifacts; separate managed SAP worker in startup; responsive KPI amounts/notes/grid height. No new UI framework or sidebar/logo/lighthouse asset change.

Bank must not confuse older AR dependency dates with complete journal history. New SapActivityWindow and Bank guards use the authenticated requested activity period for candidate search, eligible transactions and movement comparison. Historical GL closing remains unknown. Standard period snapshots keep their existing period semantics. The existing global/unlimited Bank automation and temporary reference waiver are retained. See [impact/schema/relationships/rollback](ar-completeness-design-20261122.md), [changed-file manifest](../../evidence/ar-completeness/2026-11-22/manifest.json) and [user guide](../guides/ar-source-completeness.md).

## Verification

Latest per-case provenance:241 unique technical cases /2,058latest assertions passed before the final packaging check; no unresolved case. This is a union of focused runs, not a fictitious single241-case run. The final AR/SAP suite passed103/712; after Bank activity-window protection the direct Bank/source suite passed72/460; added comparison-window negatives passed2/4. Report/coverage/runtime rerun passed22/64. Full evidence and exact final counters are in [test-results.json](../../evidence/ar-completeness/2026-11-22/test-results.json).

Initial failures remain recorded:missing fixture permission, persisted JSON-key ordering, a globally scoped fixture assertion, a guarded fake model ID, and an obsolete pre-existing BankV3 CSS-class assertion. Each was corrected and its affected tests rerun. BankV3 now asserts the previously accepted four semantic summary cards and unverified preview, without changing Bank presentation runtime or weakening a finance negative. Actual read deadlocks while Bank automation ran led to existing-run lock avoidance, actor/source lock-order correction and bounded transaction retry; later actual reads passed. No full unrelated application sweep, manual business UAT or13-real-company certification is claimed.

Actual Chrome account verification:8HTTP drilldowns all200 and counts correct (overdue120,DueSoon14,future126,>90aging19,outstanding250,payments1076,unverified19,historical1172). Five viewports1672/1280/1024/768/390 have no page horizontal overflow, no KPI-child overflow, correct header/summary ordering,5aging cards and one source-tools control. Source refresh is enabled for the authorized account; no browser financial form submitted. Customer display labels redacted in screenshots. See [browser checks](../../evidence/ar-completeness/2026-11-22/browser-checks.json), [desktop](../../evidence/ar-completeness/2026-11-22/browser/final-1672.png), [mobile](../../evidence/ar-completeness/2026-11-22/browser/final-390.png). Existing branding retained; additional basis/analysis controls mean no whole-image pixel identity claim. Eight HTTP timings include one5.166s request and the others0.671–1.171s; this is not a new15k/10-user P95 or SLA certification.

## Preservation, runtime and audit

One additive migration adds2metadata fields to sap_sync_runs;31migrations/68tables. Dedicated Testing up/down/up verified, populated-history down refused. Original30migration files, canonical UAT, security services and grants protected by SHA evidence. Original2,213-entry signed AR manifest and original source snapshot authenticate; stale engine is not recertified as current. Two new AR analyses/4,502results were added, while AR claims/settlements/tasks/cash plans remain0.

Source publication invoked the user's existing Bank automation:2additional Bank matches produced2cases/2snapshots/2allocations (3→5cases/snapshots;221→223allocations). These are disclosed authorized side effects, not a claim that every financial row stayed unchanged. All5Bank cases authenticate. The new allocations' dates are checked against the true activity window in [preservation evidence](../../evidence/ar-completeness/2026-11-22/history-cohort-preservation.json). No SAP business posting, approval-policy change, forecast creation or historical overwrite.

Existing web8871/intake processes retained. Reconciliation worker gracefully reloaded for current code; SAP worker is separately locked and active. Startup syntax, real already-running startup path and duplicate SAP worker refusal checked. Queue is empty at final capture. Full local/Testing audit chains valid; exact sequences and schema/security fingerprints in audit evidence. Own incognito browser logged out/closed; credentials not persisted in scripts. Source archives/preimages/normalized patch permit review; Git executable was unavailable.

## Remaining acceptance limits

The supplied source is still SMA Testing only;12company configurations and official SAP reports are explicitly not ready per the user's prior answer. Historical IR exhaustiveness, opening/manual customer-ledger entries, complex drawn-DP/multi-base/FX contracts and final SAP Aging/GL tie-out cannot be certified from missing evidence. The system searches/identifies native relationships and conservatively holds unsupported monetary contracts.541historical balances,6review/6conflict invoice cases and19payment residual reviews are visible, not silently closed. No report comparison was claimed against a nonexistent official report. Business UAT and production deployment are not completed by technical fixtures. Gmail remains waiting for configuration outside AR scope. No repeated phase approval requested under the user's explicit autonomous authorization.

Rollback must preserve published source and financial history and **retain the Bank activity-window guards while extended snapshots exist**. See the design runbook; do not restore all old Bank files blindly or drop populated metadata.
