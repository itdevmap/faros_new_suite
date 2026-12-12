> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# TESTING & ACCEPTANCE

Fixture 150 scenarios: `demo/data/scenarios.json`: 45 BANK, 45 AR, 45 AP, 15 integrated. Synthetic test references, not SAP rows. Code must exercise service methods, NOT preset the match engine results.

Minimum test layers: unit parser PDF/CSV/XLSX; feature intake-email retry; bank/GL matching; AR/AP settlement as-of cutoff; interbank/intercompany; source and company isolation; access authorization; ledger precision; approval SoD; snapshots immutable; negative business-write guard; performance on 1k/10k/100k rows.

Acceptance gate: user-reviewed screenshots, manual guide, data dictionary/ERD, migrations rollback, passing automated tests and evidence, phase handover. No live test assertions unless connected test SAP and test DB are actually available and approved.
