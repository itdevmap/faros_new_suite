> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# AP outstanding and due correction — 22 November 2026

Fixed locally under the user's instruction to investigate and repair missing outstanding/due values. The dashboard now displays SMA Testing/IDR native outstanding **Rp277,061,257** and overdue **Rp30,166,107 /7 invoices**. These are captured invoice portfolio values at extraction21November2026 23:42:43WIB, with document cut-off18November; not current22November/full-company/historical ledger certification. No SAP business request/write or new sync was needed for this correction.

## Root cause and independent evidence

The shared native portfolio implementation rejected all drawn-advance invoices before establishing whether their current invoice residual was already independently zero. AP had45such invoices; the aggregate correctly refused a final total when any balance was unknown, so both top KPI were entirely hidden. Authenticated raw encrypted source investigation found all45had `DocumentStatus=bost_Close` with exactly equal valid `DocTotal` and `PaidToDate`:39had0/0, six had equal nonzero net totals/paid including an exact0.05rounding amount. The source itself supports zero native residual without reconstructing gross/tax/DP applications. Evidence: [diagnosis](../../evidence/ap-outstanding/2026-11-22/diagnosis.json).

SAP describes [A/P invoice total down payment as deducted from the invoice total, and Balance Due as unpaid/uncredited amount](https://help.sap.com/docs/SAP_BUSINESS_ONE/68a2e87fb29941b5bf959a184d9c6727/44fc3ba3270541aae10000000a114a6b.html?locale=en-US). SDK documents the [native document amount/currency fields](https://help.sap.com/doc/089315d8d0f8475a9fc84fb919b501a3/10.0/en-US/SDKHelp/SAPbobsCOM~Documents_members.html). Our narrow closed-and-exact-equality contract is based on those field meanings plus the captured evidence; it does not prove gross/historical DP settlement or exhaustive IR.

An independent calculation reads authenticated source again and computes native `DocTotal−PaidToDate`, with active/currency/status guards, without calling ApPortfolio or subtracting OP/CM/DP. All45positive invoice contracts are single-installment/non-DP and reconcile independently. [Arithmetic evidence](../../evidence/ap-outstanding/2026-11-22/independent-calculation.json):

| Component | Result |
|---|---:|
| Selected invoices |328|
| Native settled / canceled / positive open |269 /14 /45|
| Unknown native balance / unknown due |0 /0|
| Outstanding |277061257.0000|
| Overdue >0days /invoice count |30166107.0000 /7|
| Due on snapshot date |5580000.0000 /1|
| Future due, including next7days |241315150.0000 /37|
| Due Soon next7days |28343874.0000 /13|
| Aging notdue /0–30 /31–60 /61–90 />90 |241315150 /35246107 /500000 /0 /0|

Partition:30166107+5580000+241315150=277061257; five aging buckets also sum to277061257. DueSoon is a subset of future due. Day0 is included in0–30 but is not overdue. No supplier payment is subtracted twice.

## Changed files and impact

Runtime changes only `app/Services/Reconciliation/ApPortfolio.php` and `resources/views/workspace/pages/ap-workspace.blade.php` under faros-app. AP wrapper adds a signed per-invoice balance_evidence contract only after the parent validates native currency/cancellation/amounts, only for closed exact equality. Open DP invoices, missing/invalid/overpaid fields and unsupported currencies remain unknown. Shared AR monetary code and historical DocumentExposure/DocumentSettlement remain byte-identical. Dashboard displays explicitly labeled known subtotals if other unknown invoices remain, only when authenticated selected-source coverage and a common extraction date allow it. Final monetary summary values stay null when incomplete.

One existing AP portfolio feature test file extended; new AP portfolio unit test, diagnostic/independent/runtime/preservation/browser/audit helpers, scope/manual/delivery and startup handover additions. No schema or migration:32migrations/72tables unchanged. Existing signed AP history retained. New signed run `0b285669-cd18-4f68-8931-078d9f212490`,3totalAPruns/1866results (+1/+622). Immutable source snapshot unchanged: `a34a0cf2-8453-4c0a-b5e9-405a15e29026`, source1/version3/company1/Testing.

Relationship flow unchanged: authenticated SAP snapshot → AP signed analysis/portfolio → AP authenticated dashboard/filter/table. Historical applications → original allocation/approval/snapshot → Bank/WC evidence remain separate. No table/column/FK changes; no ERD migration needed. Native zero does not create a matching claim or approval.

## Focused validation

- 23portfolio tests/142assertions and11related guard tests/67assertions: **34unique tests/209assertions PASS**, actual JUnit/logs in this task's evidence. Guards cover DP discovery remaining historically unproved, AR unchanged, approval/snapshot behavior, duplicate capacity, unknown values, revoked permissions/source version and same-native-key CompanyDB isolation. No unrelated full-app sweep.
- Actual16read-only AP HTTP journeys/filters (including45outstanding,7overdue,13soon,37future,1today), KPI texts, source controls and five viewport geometry checks PASS. Desktop/mobile screenshots visually inspected; no page overflow or KPI overlap. [Browser evidence](../../evidence/ap-outstanding/2026-11-22/browser-checks.json), [desktop](../../evidence/ap-outstanding/2026-11-22/browser/final-1672.png), [mobile](../../evidence/ap-outstanding/2026-11-22/browser/final-390.png). Own browser logged out/closed, no financial forms submitted or SAP sync requested.
- Independent exact arithmetic and aging partition PASS. Original AR fresh signed run still1172invoices/631matched/native outstanding1881500251.9400; all3APhistory and5Bankcase signatures authenticate. Actual5cases/5snapshots/223Bankallocations; zeroAR/APclaims/settlements/tasks/cash plans unchanged. Role/company fingerprints unchanged. [Preservation](../../evidence/ap-outstanding/2026-11-22/preservation.json).
- Managed idle reconciliation/SAP workers cooperatively stopped and reloaded to12144/5148 so future analysis uses new AP code; existing web8871 retained. Health active and own queues empty. Full local/Testing audit-chain verification and lint/package evidence recorded separately.

## Limits, user guide and rollback

Historical unknown169 and payment residual unknown146 are unchanged;45closed invoices no longer falsely suppress current/native KPI. AP older-open/DP/exhaustiveIR/official reports are still incomplete in the retained AR-mode source.12other real company configurations and reports remain user-preparation, Gmail pending configuration, business UAT/Production certification not claimed. Canonical UAT untouched.

User guide: [AP outstanding and due](../guides/ap-outstanding-and-due.md). Reload AP and use **SAP saat snapshot**; source/cut-off/basis context stays visible. No further approval gate requested because user explicitly authorized this fix and autonomous work.

Rollback: scope runbook/preimages/SHA/diff in docs/evidence/ap-outstanding/2026-11-22. Restore only owned current-hash-checked runtime/test deltas, reload idle workers, retain all populated signed analysis/source/audit/financial history. No destructive DB rollback. Reanalysis is idempotently guarded in this task helper; do not rerun historical generators over this newer correction.
