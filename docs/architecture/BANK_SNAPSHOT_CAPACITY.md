# Bank snapshot projection and catalog capacity

13 December2026 maintenance. No schema/migration/relationship change;35existing migrations remain Ran. [Delivery](../reviews/BANK_SNAPSHOT_CAPACITY_20261213.md), [manual](../guides/BANK_SNAPSHOT_AND_CATALOG_RECOVERY.md).

```mermaid
flowchart LR
    Raw[Entire immutable SAP publication] --> Verify[Ordered raw hash + every row hash/namespace + signed publication]
    Verify --> Bank[BankFinancialProjection]
    Bank --> JE[Complete related journals and complete payment links]
    Bank --> Headers[Every document identity/name/currency/cancellation/date/amount header]
    JE --> Engine[Existing Bank graph and document allocation rules]
    Headers --> Engine
    Engine --> Pack[Lossless shared-column catalog encoding]
    Pack --> Cache[Encrypted scope/code-bound cache, <=8MiB JSON per entry,900seconds]
    Cache --> Read[Restore exact ordered row arrays]
    Read --> Page[Authorized filtered15-row catalog with current capacity]
    Page --> Draft[Existing server resolve and independent approval]
    Web[Cold scoped display] --> Job[Existing unique job carries requested projection kind]
    Job --> Verify
```

BankFinancialProjection is used only when SnapshotEvidence.readBank binds an active mapped BankAccount. It retains all bank-used document headers (DocEntry/DocNum/DocDate/DocCurrency/CardCode/CardName/Cancelled/DocTotal/DocTotalFc), without coercion or inferred defaults. Every document remains available, including conflicting partner names/types and unavailable standalone documents. Complete payment allocations and complete relevant journals use the existing FinancialEvidenceProjection. Invoice item, installment, due/outstanding/base-document/DP settlement fields remain available to the unchanged AR/AP/general FinancialEvidenceProjection, not to Bank's view of evidence. Every original field is authenticated before projection; dropping unused retained fields never bypasses full canonical integrity. Existing16MiB retained budget, decoder headroom, line limits, currencies, cutoff and source freshness stay enforced.

The documents sibling stores a shared ordered field list plus each row's exact values. No numeric conversion, null insertion, row sorting/truncation, deduplication or financial change is performed. Heterogeneous future row schemas fall back losslessly to the legacy representation; every stored document entry must fit the existing8MiB JSON cap. Decode rejects duplicate/non-string fields and mismatched row lengths before reconstructing normal associative arrays. Expiry, encryption, scope, current permissions, complete row-identity digest, source/config/code binding and current capacity checks remain. An oversized catalog is rejected instead of returning one synchronous success that cannot later be read from cache.

The existing WarmBankWorkspaceProjection carries full/documents/lines/partners/daily kind. Old queued payloads default to documents; a cold build still prepares all companions. Subsequent jobs read their requested cached companion instead of repeatedly requiring an oversized full payload. Execute-time authorization and the existing cross-actor unique scope remain; no new queue engine or automatic finance action.

Browser requests have20second transport timeout and at most240pending responses within10minutes. No new requests while hidden; visible resumes, navigation/source revision discards stale responses, explicit retry retains unsaved selected amounts. Search remains body-only CSRF/source-bound POST; no financial POST replay. These are bounds, not a latency SLA or permanent infrastructure guarantee.

Local PMI/source3 currency was explicitly confirmed IDR by the user and added only to its FAROS environment mapping with signed configuration audit. No currency is inferred from bank/COA currency. No SAP business write or source snapshot amendment. Existing SAP/reconciliation workers were cooperatively reloaded to read the setting/code; source/finance history and queued jobs remain intact.
