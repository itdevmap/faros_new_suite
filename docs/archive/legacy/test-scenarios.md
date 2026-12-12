> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Synthetic test cases
`demo/data/scenarios.json` contains 150 scenario IDs/titles (45 Bank, 45 AR, 45 AP, 15 integration) and deterministic scenario identifiers. **These are catalog/test-plan inputs, not fully seeded relational SAP transactions nor precomputed test passes.** During Phase 03 onward, Codex must implement true relational fixture factories and independent assertions against real service methods, documenting all 150 cases and corner cases. Never mark matched merely by dummy JSON status.
