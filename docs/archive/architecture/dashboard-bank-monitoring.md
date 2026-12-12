> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Bank monitoring periods and receipt counts

No schema/migration/data-dictionary change. Original finance engine and workflow remain authoritative. This correction changes only shared Dashboard/Bank Command Center presentation and aggregation.

```mermaid
flowchart LR
    A[Actor company rights + global source/environment] --> B[Active scoped bank accounts]
    B --> C[Latest approved bank statement period or explicit dates]
    C --> D[Existing signed BankMonitoringProjection]
    D --> E[Transaction / origin / review counts]
    B --> F[Non-superseded validated statement documents overlapping period]
    F --> G[Existing StatementEvidence check + source/currency namespace]
    G --> H[Actual document count and accounts without documents]
    B --> I[Existing signed StatementCoverage rules]
    I --> J[Scheduled obligations or explicit unknown]
    K[Independent authorized SAP portfolio default cutoff] --> L[Existing Dashboard AR/AP portfolio]
    E --> M[Existing six mint cards and monitoring table]
    H --> M
    J --> M
```

Actual documents and expected obligations are different units. `metrics.received_documents` and `receipts[account_id]` count valid distinct statement rows once; `accounts_without_documents` counts accounts whose valid document count is zero. Neither proves full-period coverage, approval or financial matching. Original `received_statements`, `missing_statements`, expected/pending/invalid obligation fields and calendar calculations retain their nullable semantics. Original latest-statement default is restored for bank; controller computes portfolioDefault independently instead of overwriting bank dates. Explicit date/cutoff requests retain original behavior. An exact source_id predicate is now also enforced directly in the shared account read query, after existing company and environment restrictions.

Read audits retain signed `bank.command_center_viewed`, extended with fixed-format period label and aggregate received/error counts through the existing sanitized allowlist. No source payload, description, PII, credential or arbitrary user text is logged. Existing signed state cache, freshness, current state HMAC, actor permissions and GET/POST isolation remain. GET does not dispatch matching, approve statements, synchronize SAP or write financial rows. Receipt proof failures cannot inflate received count; warning and missing-document status are displayed. No new HTTP endpoint, async process or queue configuration.
