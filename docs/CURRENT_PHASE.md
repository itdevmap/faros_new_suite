# Dokumentasi FAROS

Gunakan [indeks dokumentasi aktif](README.md). Versi terdahulu tersedia di [arsip](archive/legacy/current-phase.md).

Path ini dipertahankan untuk tautan atau tooling lama.

## Catatan upstream 10–11 Desember 2026

<!-- SAP_LARGE_SYNC_COMPLETED_20261210 -->
10December2026: read-only SMA Production annual2025 sync completed35,641records/11objects after audited compression/bounded pagination repair and exact retry. Current snapshot6bc82a09-4426-4626-9063-930ad8109bed/run1228747b; original failed run retained. Whole digest/all row hashes/namespaces and old Testing/snapshots verified. See docs/reviews/SAP_LARGE_SYNC_20261210.md and evidence/sap-large-sync/2026-12-10/verification.json. This supersedes earlier same-day no-Production-transaction-snapshot notes only; bank/local-currency setup and financeUAT remain incomplete. No new business phase or public deployment.
<!-- /SAP_LARGE_SYNC_COMPLETED_20261210 -->

<!-- SAP_PRODUCTION_ENABLED_20261210 -->
10 December 2026: explicit user instruction enables read-only SAP Production integration locally, superseding older Testing-only integration notes. SMA source2 active/version4; actual metadata connection and12-entity inspection succeeded. User explicitly requested TLS verification off; separate default-off server opt-out plus audited per-source false, not global certificate bypass. Source1 Testing unchanged. No actual transaction sync/financial approval/full-project Production certification. See docs/reviews/SAP_PRODUCTION_20261210.md and docs/guides/SAP_PRODUCTION_READ_ONLY.md. Existing phase/module work continues; no other business phase/public deployment opened.
<!-- /SAP_PRODUCTION_ENABLED_20261210 -->
