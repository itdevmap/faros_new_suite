# Database dan evidence

**IMPLEMENTED** dengan MySQL 8, Eloquent dan migrasi. Versi yang sudah terpasang harus diperiksa per deployment.

| Area | Tabel dan relasi |
|---|---|
| Kontrol | Company, users, roles, permissions dan company grant |
| Intake | `statement_imports` → parse run → `bank_statements` → approved snapshot → `bank_transactions` dan statement links |
| Kartu | `credit_card_accounts` → `credit_card_statements` → parse run, transaksi dan approved snapshot |
| SAP | `sap_data_sources` → `sap_sync_runs` → `sap_snapshots` → `sap_snapshot_rows` |
| Rekonsiliasi | Match run/result, reservation dan current state → case → reconciliation snapshot dan allocation. AR/AP juga menyimpan analysis result, settlement dan claim |
| Payment | `faros_payment_intents` dan `faros_payment_attempts` menyimpan kontrak/jejak QA atau histori |
| Operasional | Mailbox, fetch run, pesan/lampiran, audit stream, session, cache dan queue sesuai konfigurasi |

Evidence mengikat company, source, partisi, currency dan identitas SAP sesuai domain. Persetujuan menggunakan hash, transaksi serta constraint/trigger sesuai migrasi. Aritmetika nominal memakai desimal. Gunakan akun migrator yang terpisah dan buktikan restore di lingkungan terisolasi.

Sumber [migrasi](../../faros-app/database/migrations), [model](../../faros-app/app/Models) dan [SnapshotEvidence](../../faros-app/app/Services/Reconciliation/SnapshotEvidence.php).
