> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# CSV auto-mapping execution — 17 November 2026

Authority: user requests automatic mapping and reprocessing existing CSV, and permanently directs impact-based checks on changed/related menus only. Persist this testing instruction in AGENTS and handover. Existing scanner/security phase fix is complete; this is a narrow authorized CSV usability fix, no new module/phase or SAP write.

Read-only audit: local18migrations, git unavailable/no .git. Existing clean upload1cf8ae3b uses comma, header row7: Tanggal Transaksi/Keterangan/Cabang/Jumlah/Saldo. Amount contains explicit DB/CR; date dd/mm needs year from original period range. Current parser only accepts separate debit/credit and full dates and lacks this adapter. No raw account/transaction values copied to evidence.

Ownership: new CsvAutoMapper; minimal CSV-only StatementParser integration, StatementParsing mode/version, existing review partial auto action/advanced controls and result guidance, safe errors, targeted tests, existing-file retry script with exact namespace/clean guards, AGENTS + docs. Preserve scanner, PDF/XLSX, approval, reconciliation and source scopes. No schema changes or profile persistence table.

Acceptance: detect delimiter/header/aliases/locale/dates/order, adapt explicit DB/CR to debit/credit, infer missing year only from unambiguous source period; refuse ambiguous direction/date/number/duplicate columns, preserve original rows/checksum and no silent transaction loss. Show preview, not auto approval; missing source metadata remains incomplete. Existing user upload rerun with current permission and signed clean proof through existing queue, no upload duplication. Do not publish real transaction values in screenshots/logs.

Impact tests: Rekening Koran Upload/History + Spreadsheet Mapping + Review/Approval; direct Bank Reconciliation approval/source consumers only. PDF/XLSX parser compatibility because parser facade is shared. No broad AR/AP/WorkingCapital/report-suite rerun. Use synthetic fixtures and isolated Testing DB, permission/quarantine/checksum/ambiguity/duplicate/cutoff/approval negatives. Capture synthetic screenshot and summarize real rerun counts/status without PII.

Rollback: source-before archive/hashes; restore owned deltas only after current source review, never overwrite concurrent work. Keep original CSV, failed parse history and new draft/audit; no automatic supersede/approval/deletion. No migrations/relationship changes. Record user guide, decision/current/handover, test evidence and limitations.


Execution note: history live-preview link requires one additional operations-v3.js polling expression; source backed up before that edit. First owned auto draft had correct rows but unrecognized Kode Mata Uang label. v2.1 adds that verified source alias; explicit --retry-incomplete only permits the same actor's incomplete draft from this adapter, never an approved/submitted/external draft. Existing audited supersede behavior retained for this one repair, no deletion or completed-result rewrite. Targeted currency-negative checks added; unrelated modules remain excluded.
