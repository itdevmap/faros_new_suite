> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# AP parity delivery — 22 November 2026 WIB

Implemented and enabled locally in SMA Testing under the user's explicit instruction to make AP analysis/calculations/UI equivalent to the current AR. Implementation is delivered; financial/business acceptance remains partial because source evidence is incomplete and the attempted live AP refresh timed out. No Production deployment or SAP business write.

## Delivered behavior

AP now has the current AR structure: six KPI, matching progress, five aging buckets, source/balance-basis controls, server-filtered invoice/payment list, authenticated detail and recommendations, outstanding/due analysis, supplier priorities, four-week contractual due schedule, exception/review, approval/history and report links. Supplier/Outgoing Payment/Purchase Credit Memo/Purchase Down Payment replace customer/IP/AR families. Native links are analyzed automatically; source-evidenced matched invoices require no manual matching action. SAP status, FAROS matching and workflow remain separate.

Shared financial algorithms and existing assets/CSS/JS are reused. AP-specific signed orchestration and sidecars isolate company/source/environment/CompanyDB and native identities18/46/19/204. Standard OP posting-date evidence and aggregate multi-control capacity checks follow AR, with AP supplier-debit/invoice-credit direction. Account payments/customer refunds are excluded from supplier unapplied funds. One-to-many/many-to-many/partial allocation, installment residual sums, exact identity, cancellation/currency/cut-off, duplicate/capacity/hold/approval guards are tested. No amount-only automatic settlement or Bank reference waiver is introduced in AP.

AP claims use the original approval/SoD/snapshot publisher. Already-paid unapplied proposals cannot be planned again as future Working Capital outflow. Bank catalogue adds permission-gated AP drill-through. Holding retains its independent clearing evidence, roles and original action routes/publisher; its new bounded signed-evidence display fixes the actual30second timeout encountered on the legacy raw-snapshot path.

## Actual data and limits

One real configured source: SMA/company1/source1/version3/Testing/IDR. The existing signed SAP snapshot is a34a0cf2-8453-4c0a-b5e9-405a15e29026, captured21November2026 23:42:43WIB; document cut-off18November2026. It contains330 purchase invoices across currencies and819 vendor payments; the selected IDR AP analysis contains328 invoices and294 supplier payments.394account payments and131customer-type payments are excluded from supplier-payment KPI. Source AR open-item mode did not collect older open AP documents or PurchaseDownPayments exhaustively; this is a captured invoice portfolio, not a whole-company supplier ledger.

Latest signed AP run73fc1cca-598f-4bcf-9091-dd2d1dad296b:

| Metric | Actual captured-scope result |
|---|---:|
| Source-evidenced matched invoices |159 /Rp383,512,846.60|
| Invoice system waiting / review / discrepancy |155 /7 /7|
| Strict historical invoice balances unproved |169|
| Known native outstanding subtotal |Rp277,061,257.00|
| Native invoice balances unknown |45 — drawn-DP monetary contract guard|
| Known overdue subtotal |7 invoices /Rp30,166,107.00|
| DueSoon next7days |13 /Rp28,343,874.00|
| Due today at extraction basis |1 /Rp5,580,000.00|
| Not yet due, including DueSoon |37 /Rp241,315,150.00|
| Known unapplied OP subtotal |Rp284,640,149.00|
| Payment residuals unknown |146|

Native invoice states224settled,45open with known balance,45unknown and14cancellation/reversal excluded are distinct from159historical source-evidenced FAROS matches. Current extracted balance is not proof of18Novemberhistorical balance. Final outstanding/overdue/unapplied totals remain null while relevant evidence is missing; known subtotals are explicitly identified. Four-week due amounts are contractual scheduling, never an approved payment forecast or guaranteed cash movement.

The explicit read-only AP source refresh46ee952f-f4a4-458d-b374-b9742ba99886 failed with SAP_CONNECTION_TIMEOUT,0fetched rows, no new snapshot published. No live AP open-item/DP/dependency completeness PASS is claimed. The AP collector and its controls passed synthetic tests, and the action remains available for a later authorized retry once the connection works. Do not relabel the existing AR-mode snapshot as AP-complete. Official SAP AP Aging/GL/historical IR reports, complex DP gross/net/tax/withholding/multi-base/FX contracts,12additional real company configurations and business UAT remain pending; no repeated configuration question.

## Verification evidence

165unique latest technical cases /1,265latest per-case assertions PASS, no unresolved case. This is a provenance-preserving merge of focused invocations, not one fictitious full-suite run: AP73/421, directly related regression88/799, final source-context/Holding6/61 (two cases overlap the related run). Initial65-case fixture run failed27; incorrect mirrored debit/credit/base identities, an obsolete cloned route expectation and a code change during that first run were corrected. Three focused correction cases passed before the complete AP run. The initial erroneous route-test ID is explicitly mapped to its corrected expanded replacement in test-results.json; failures are retained, not silently discarded. See [test evidence](../../evidence/ap-parity/2026-11-22/test-results.json).

Related coverage: legacy AP settlement/HTTP/preview, AR source claims/portfolio/recommendations/unknown evidence, Bank allocation/capacity/true activity floor, Working Capital integrity, original role/source-revision rejection and genuine same-native-key two-CompanyDB AP isolation. No unrelated full application sweep, business UAT or15k/10-user P95 certification.

Actual isolated Chrome:22HTTP journeys/drill-downs all200 with expected counts, five viewports1672/1280/1024/768/390 pass no page overflow/KPI overlap, and desktop/mobile source controls retain CSRF/revision/permissions. Seven measured desktop panel rectangles are identical to current AR at1672x941 (all x/y/width/height deltas0); this is layout parity, not whole-image pixel identity across different financial data. The initial Holding500 and selector layout mistakes are retained in evidence and corrected. No browser financial form or SAP refresh submitted; only normal login/source-context/logout and read requests. Own browser logged out/closed; no credentials scripted. See [browser results](../../evidence/ap-parity/2026-11-22/browser-checks.json), [layout comparison](../../evidence/ap-parity/2026-11-22/layout-comparison.json), [desktop](../../evidence/ap-parity/2026-11-22/browser/final-1672.png), [mobile](../../evidence/ap-parity/2026-11-22/browser/final-390.png).

## Changes, preservation and rollback

Changed files and exact before/after hashes are in [manifest](../../evidence/ap-parity/2026-11-22/manifest.json); source-before/source-after ZIP and owned-source.patch accompany it. The initial baseline omitted public scripts; the one Bank JS preimage was independently recovered by removing only the owned AP line and verified byte-for-byte against the prior Phase B after-SHA. This correction is documented in additional-baseline.json. Git executable was unavailable; no commit is fabricated.

One additive migration creates4AP sidecars:32migrations/72tables, original31migration files unchanged. Testing empty down/up and populated AP/source-history rollback refusal pass. Runtime grants are unchanged. Physical relationships, dictionary, matching rules, audit coverage and impact are in [design](ap-parity-design-20261122.md); [scope/rollback](ap-parity-scope-20261122.md) and [user guide](../guides/ap-reconciliation-parity.md) describe operation and limitations.

Actual existing finance retained5cases/5snapshots/223Bank allocations; AR/AP settlements, claims, tasks and cash plan lines remain0. Two signed AP analyses/1,244result rows were added, with the first engine version retained as authenticated history. Original AR remains freshly authentic:1,172invoices/631matched/Rp1,881,500,251.94native outstanding. All5Bank cases authenticate; source/version and company/role grants remain unchanged. Canonical UAT, original AR monetary services/views/assets and original migrations protected by SHA evidence. See [preservation](../../evidence/ap-parity/2026-11-22/preservation.json), protected-files.json and final read-only audit-chain evidence.

Existing web8871 retained; managed reconciliation and SAP workers active, own queues empty at final capture. Failed refresh is visible source history, not a pending queue or fake successful sync. SAP read-only transport remains enforced. No policy, actual approval, forecast, SAP credential or real company-access change. Gmail remains explicitly deferred outside AP scope.

Rollback disables AP entry/automation and drains owned jobs first. Restore only owned current-hash-checked deltas; retain signed AP/AR/source/finance/audit history. Populated AP tables refuse rollback. Retain Bank activity-window guards while any AR/AP extended snapshot exists. Never rerun preparation/generator scripts over newer work, reset databases, drop populated sync metadata or reverse existing Bank approval. Implementation review is ready under existing authorization; business sign-off waits for the external evidence above, not another implementation scope approval.
