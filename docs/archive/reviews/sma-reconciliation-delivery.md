> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# SMA Testing Bank / AR / AP readiness - 18 November 2026

Result: **PARTIAL FUNCTIONAL READINESS**. The data read/memory/selection/configuration defects are corrected. This is not full financial completion, not blanket SAP/UAT approval and not a new phase.

## Actual findings and before/after

- Original CSV clean/100%parse/100%validate already approved;259canonical bank transactions forOctober2026. No reimport or approval by agent.
- Source1/SMA/Testing has completed June?August and September?18November immutable SAP snapshots. Snapshotfa3c6228 holds10,706rows/133,988,312encrypted bytes. The134MB payload could not be read by128MiB web PHP. Existing fail-closed preflight contained the fatal but blocked Bank/AR/AP.
- SnapshotEvidence now has an explicit bounded **financial read**. It streams canonical JSON into a whole-content SHA, checks full original row hashes/namespace and required object coverage, retains stale/source-version/cutoff/coverage audit checks, then returns a narrow financial projection. Omitted fields still participate in integrity verification. Original encrypted immutable rows are untouched. The raw read contract/budget is retained for other consumers. Dynamic memory/single-row/projected-byte caps remain fail closed.
- Latest capture was the oldJune?August period. Default selectors now prefer latest period_end then captured_at, so currentOctober transactions remain visible. Explicit historical selection stays supported.
- Source-local currency config was empty. User explicitly confirmedIDR. Only source1 entry in FAROS_SAP_LOCAL_CURRENCIES_JSON was set. Signed source.local_currency_configured audit a8a0b518 recorded; no source-version/credential mutation or forced resync.
- Browser audit also exposed independently sorted CNY/IDR-control defaults. Controller now prefers confirmed localcurrency when present and derives availablecontrolaccounts from invoices in the selectedcurrency; direct POST still independently validates evidence. Dedicated mixed-CNY/IDR regression passed.
- Actual SAP COA uses AcctCurrency; AR/AP previously expected Currency only. Both compatible aliases are accepted; conflicts are rejected. No default currency is invented.
- Bank draft workflow also uses bounded financial reads and releases preflight payload before its independent prepare. AR/AP read-only controller preview reuses its freshly verified projection; all financial mutation paths still call prepare and independently re-read evidence. Settlement/matching arithmetic and approval policy are unchanged. Repeated controller-account analysis releases the earlier economic index.
- Canonical AR/AP UI now explains needs_evidence and history gaps. No extra modules/layout replacement.

## Actual data result at31October2026

| Menu | Verified result | Remaining prerequisite |
|---|---|---|
| Bank |259approved CSV rows;627GL lines throughcutoff,285inOctober;325same-direction candidates forfirsttx; read-only allocation preparation succeeds | User chooses correct allocations and performs existing review/approval. Match score70in inspectedcandidate is rulescore, not evidence of automatic settlement. No real draft or match created. Closing GL cannot be called final without historical evidence. |
| AR |All4control accounts analyzed;794invoices throughcutoff;1settled_evidenced,793unknown | Historical/application/cancellation evidence. No fabricated open total. |
| AP |5of6controls analyzed;125invoices,13settled_evidenced,112unknown | Sixth control blockedSETTLEMENT_OVERAPPLIED. Original snapshot metadata identifies3drawn-downpayment invoices withbase-linkedcredit, including2netzero invoices. Current wholecredit/netinvoice evidence model does not support this combination completely. No capacity bypass or SAP corruption claim. |

Snapshots startSeptember2026, firstSAPjournal29April2020; June?August snapshot is not auto-merged withSeptember?November. Missing history/application fields, cancellation and control-total issues remain explicit. Supporting drawn-downpayment/credit/withholding/reversal and verified baseline/composite history requires a separate reviewed evidence contract and relevant negatives; do not manufacture balances or relax existing capacity guards. Read guide for safe next steps. Per-object sync caps still apply; do not request a blind2020?2026single sync.

CLI actual probe128MiB: Bank/AR/AP peaks~74?78MiB. Bank read+draft preparation48.119s in last server probe; AR4controls129.414s/AP6controls187.153s across repeated complete integrity reads. Parallel test workload affected timings. No <2second performance claim. Existing loading navigation remains. Large raw-evidence Reports/WC/Holding paths remain separately bounded; no broad claim these are fixed by the financial projection.

## Verification and evidence

- Final focused75unique cases/557latest assertions,0failure,0skip across core, reader, transfer and direct dependency runs. Runs overlap; do not add counts asunique. Includes permissions, Production denial, canonical UI, stale/cutoff, full unused-field tampering, duplicate/competing applications, bank/GL capacity, exact decimals, identity stages, report/WC dependency guards.
- Initial core run43pass/1failure: new test attempted forbidden UPDATE of immutable snapshot. Corrected fixture to append a forged independently hashed row; immutable triggers retained. Final44case core passed, dependency33, delta4 and finalreader4passed. Summary merges latest percase.
- Actualfinancial service probes do not approve or store cases. Local finalaudit valid,18migrations,1approved statement snapshot,259transactions,0reconciliationcases. No SAPbusinessHTTP calls, directHANA or schema changes.
- Browser evidence status and captures are recorded separately in verification-summary/browser-results. First session expired; normal login was requested. Initial resumed capture found preview context and is retained as browser-preliminary-preview, not actual-source success. Final audit explicitly requires sap:1 and uses only normal source-context POST plus GETs, restores starting source/company, closes its own tab; original audit Chrome remains. Never label fixture screenshots as actual.
- Business UAT checklist statuses remain unchanged; technical fixture success is not business UAT or full real financial approval.

## Deliverables / rollback

[Scope/ownership/rollback](sma-reconciliation-plan.md), [manual and blockers](../guides/sma-reconciliation-readiness.md), [machine evidence](../../evidence/sma-reconciliation/2026-11-18/verification-summary.json), [changed files/SHA](../../evidence/sma-reconciliation/2026-11-18/changed-files.json). No Git executable/.git. Baseline ZIP covers edited application files; twoexisting test pre-edit hashes were not captured, recorded honestly in manifest. Newly added projection has no baseline. .env omitted from archives; only non-secret currency entry documented. Preserve newer overlapping source changes onrollback, never restore DB/permissions/imports/approvals. Revert only owned hunks after SHA comparison; configuration rollback removes only source1currency if itscurrentvalue stillmatchesthischange. Signed audit remains.

Relationship: Company -> Source(env/CompanyDB/version) -> completed sync/snapshot/encrypted rows -> complete integrity verification -> financial projection -> Bank/AR/AP; approved import -> immutable statement snapshot -> canonical bank transactions -> Bank. Existing financial review/approval -> FAROS immutable reconciliation. No migration/ERD/data dictionary change.

Actual browser final:4native captures in [gallery](../../evidence/sma-reconciliation/2026-11-18/index.html), normal source restore verified by audit script. AP default IDR control blocked; supported AP control captured separately. Latest selector regression6tests/68assertions, merged75unique/557latestassertions. Allsource screens retain canonical premium layout, no memory/fatal errors. No functional PASS is inferred from error-state screenshot.

Outstanding: source-specific AP downpayment evidence support, verified historical/cancellation/application coverage, performance profiling and user review/approval UAT. These are not hidden behind a completed status.
