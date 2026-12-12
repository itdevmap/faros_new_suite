> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# B1 — inventory implementation checkpoint

18November2026. User has preapproved all B1–B8; this checkpoint is not a new permission gate. Next B2/B3 work proceeds sequentially.

Implemented: additive immutable/encrypted statement_import_rows; signed per-run inventory manifest/counts; source-record/physical-line provenance including quoted multiline CSV; tolerant normal run path retains invalid dates/amounts/ragged rows instead of discarding accepted records; strict direct parser callers retain existing exceptions; normal statement validation/approval unchanged. Private canonical inventory page provides50-row server paging and disposition filter, with original-source/history navigation. New parser version marks inventoried CSV/XLSX runs; PDF is not falsely inventoried as zero records. Legacy completed runs are unchanged and are not silently labeled complete V2 inventory.

Focused result:54tests/344assertions pass, including new1k/990+10/multiline/encrypted storage/immutability/tamper/cross-company HTTP cases plus CSV/parser/workflow/HTTP/auto-submit regressions. Evidence phase-b/b1-focused.xml. First24-case attempt retained b1-attempt01.xml: forged-row fixture omitted created_at; corrected fixture, no guard disabled. No full-suite/UAT claim.

Migration000016 applied to guarded Testing first, then local, each now19migrations. Original18 files/history preserved. Inventory flag enabled by default only local/testing after focused pass; server flag FAROS_V2_ROW_INVENTORY=false disables new inventory path/page. No actual source reimport/reparse/approve, SAP call, role grant, worker/browser restart or financial state mutation by B1. Header failures/unsupported encoding/limits remain explicit failed import/run with original file retained; do not claim row-level completeness for an unresolved file format. Further UI/browser/performance and direct Bank dependency verification remain part of authorized subsequent stages.

Manual: Rekening Koran → existing result/history for a newly completed CSV/XLSX run → Inventaris Accepted/Rejected/Duplicate/Unresolved. Total identified equals exclusive four dispositions; source record count also includes context/header/blanks. Accepted is normalization, not financial approval. Rejected/unresolved/duplicate require source investigation; incomplete source cannot be submitted/approved through existing guards. Raw record detail is authorized, private and HTML-escaped; no raw content in audit. Old approved sources retain original evidence; do not reupload merely to obtain new inventory.

ERD/dictionary: source import → parse run → immutable import rows, each bound to company/account/environment/source/checksum. UUID primary, unique(run,source_row), scope/count indexes, encrypted raw+normalized payload, nullable physical spans for XLSX, content hash and restrictive FKs. SQL/model update/delete guards. No actual cash/AR/AP/allocation table changed.

Rollback: disable new flag; keep populated ledger and immutable/audit history; restore owned code deltas only after checking concurrent hashes. Migration down refuses populated row evidence. Source records/canonical transactions remain untouched. Exact changed-file evidence will be finalized across B1–B8 with refreshed ownership per shared integration.
