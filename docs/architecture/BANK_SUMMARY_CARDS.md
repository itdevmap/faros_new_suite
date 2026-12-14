## Bank all-account movement latency ? 13 December2026

Authorized maintenance: initial page probes original authenticated daily caches for all scoped accounts instead of marking them pending unconditionally; cold daily build skips unused candidate catalogs, partial responses render immediately, versioned early polling/bootstrap with original source guards. Real SMA four-account net?5000; warm read1.696?2.049s; genuine cache-expiry partial3/4 at1.761s. Cold full source authentication still62.032s vs old65.858s, no instant-cold/SLA claim. 32unique/192assertions latest focused backend PASS plus7browser checks; initial2statement-file-integrity failures retained and isolated3case recheck passes, no integrity bypass. Desktop/mobile full and partial screenshots. No migrations, finance/SAP writes, permission/approval/TTL change, queue purge or phase/UAT advance. Existing Dashboard recovery preserved and dependent READY verified. Scope/ownership/rollback/limitations and diagnostic artifact refresh provenance: docs/reviews/BANK_MOVEMENT_SPEED_20261213.md; docs/evidence/bank-movement-speed/2026-12-13/. Preserve prior shared dirty changes; revert owned patch only.

## All-account movement scope - 12 December 2026

Movement card now uses BankWorkspaceSummary.movement_overview: active same-company/source/environment accounts, original signed comparison, Decimal grouping by currency AND actual window, nullable rows/partial subtotal, no shared-COA double count, absolute-offset warning. Existing difference field stays selected-account for compatibility; three matching counts remain selected-account. Exact per-account statement drill-through. Other-account work deferred on initial navigation; existing source-revision-checked async endpoint resolves portfolio using daily display evidence. No financial workflow consumes this aggregate. docs/reviews/BANK_ALL_ACCOUNT_MOVEMENT_20261212.md.

# Bank workspace summary -read model and shared calculation

No schema/migration/table change. A view-only array bankSummary is returned by BankReconciliationController for the canonical operational Bank page. Preview/absent/failed evidence renders unavailable without querying actual finance or inventing valid zeros. No policy, role, financial publisher, queue or SAP transport change.

```mermaid
flowchart LR
    U[Existing user company/source access] --> Q[Account + environment + snapshot start/cutoff transaction scope]
    Q --> S[Current matching states verified in batches of250]
    R[Authenticated matching run and reference-policy context] --> S
    S --> C[Exclusive Matched / Review / Unmatched counts]
    A[Approved statement and original scan/file proof] --> D[Shared original decimal comparison calculator]
    P[Fresh authenticated SAP context + encrypted immutable GL display projection] --> D
    D --> V[Movement difference / nullable historical closing / proven prior trend]
    C --> H[Four summary cards]
    V --> H
    V --> L[Existing Bank-to-GL route with exact comparison period]
```

Status count read uses a consistent transaction, existing company authorization, account/source namespace and publishedContext, signed current-state HMAC/latest-event verification, immutable run integrity, source version and bound reference-policy freshness. Bounded250-row chunks omit candidate/result payloads. No aggregate trust cache. A busy comparison build returns an explicit retry/unavailable state while authenticated status totals remain available; it never becomes a false zero or an unhandled header500. Finalized matches retain approved historical classification across policy revisions; provisional stale results become review. Missing states count Unmatched; hold/partial/returned/rejected require review. Categories are disjoint, counts sum to query total; pending_approval/finalized are subsets of Matched. List status/search/page do not restrict the header query. Existing workbench filter semantics and Command Center action metrics remain unchanged.

BankReconciliation.compare still obtains fresh readFinancial evidence for original comparison callers. Its existing decimal arithmetic and statement-window/hash/scan checks are extracted into private comparison(), with explicit approved-statement status required. displayComparison is view-only, authorizes via BankWorkspaceProjection.read, uses the same calculator and same statement proof, and refuses a comparison cutoff later than its authenticated projection. Financial workflows never use the display cache. Lines in the shared projection are filtered to statement end before summing. Existing source/row/code/currency/namespace-bound encrypted projection, expiry and invalidation remain intact. An encrypted daily sibling stores only exact signed totals per date, without payment/document/partner metadata. It shares the same context/code/row proof and original verified_at; projection_kind distinguishes full/daily and rejects ciphertext replay between the two. Warm comparison decrypts the small sibling, not the whole catalog. Financial workflows never consume either display cache. No plaintext data.

| View field | Meaning |
|---|---|
| verified | State summaries were authenticated; false displays unavailable instead of zero |
| counts.total / matched / review / unmatched | Integers for selected account/env/window, exclusive status partition |
| counts.pending_approval / finalized | Subsets of matched; no automatic approval claim from a provisional match |
| window | Snapshot start and selected cutoff for status counts |
| difference.available | Valid original comparison exists for a fully covered approved statement |
| difference.statement_id / currency | Account-scoped evidence ID and original currency |
| comparison.bank_movement / gl_movement / movement_difference | Existing exact decimal values; closing-opening minus signed GL movement |
| comparison.gl_closing / closing_difference / history_complete | Original nullable historical-balance proof, not inferred from movement |
| comparison.window | Exact statement period; can end before selected global cutoff |
| trend.direction / percent / previous_difference / window | Change in absolute movement difference across two verified contiguous, equal-shaped periods; null when missing or previous zero |

GET audits reuse bank.workspace_viewed with visible and summary_total/matched/review/unmatched counts plus environment/account/company scope only. No search strings, PII, provider payload, password or token added. Tests exercise original capacity/approval/source negatives through focused related suites. No canonical UAT mutation; technical fixture pass is not business UAT.

Rollback restores only owned source delta after comparing current hashes. Preserve all existing allocations, immutable snapshots, policy events, ongoing allocation editor changes and audit. No worker reload is needed for these view-only methods; original worker processes stay active. Cold GL projection build and explicit fresh Bank-to-GL reads can cost more than warm transaction switching; evidence distinguishes cold/concurrent from final isolated warm timings.


<!-- BANK_MOVEMENT_VISUAL_20261213 -->
## Detail presentation ? 13 December 2026

The shared movement detail now uses scoped mint account panels with a full-panel existing GET drill-through, accessible labels/focus, separated amount and period, and four/two/one container-responsive columns. The upper total article, summary selectors and async replacement contract remain unchanged. Unknown rows remain unlinked; shared-COA explanations remain visible. No calculation, authorization, source relationship, data dictionary, schema or migration change. Review `../reviews/BANK_MOVEMENT_VISUAL_20261213.md`.
<!-- /BANK_MOVEMENT_VISUAL_20261213 -->
