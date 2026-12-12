> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Bank summary changed files

No schema/migration change. Four existing source files modified; new view-only service/partial/CSS, focused tests, helpers and docs. Originals/source patch/hash manifest supplied; compare current hashes before rollback and preserve all financial/parallel work.

| File | Kind | SHA256 |
|---|---|---|
| `faros-app/app/Http/Controllers/BankReconciliationController.php` | modified | `e480078bf418ff22a3a24b74f8da8b36f04252b7e53ba0f0d3b213ecab396d93` |
| `faros-app/app/Services/Reconciliation/BankReconciliation.php` | modified | `f52ad29ad3377fecc965c053986a699cc2a0816310ab0a40bbbdf1fa199caf42` |
| `faros-app/resources/views/workspace/pages/bank.blade.php` | modified | `1b3fbb12389dff6f2d05bdd7f8a6be2c8cdca9fb17454bcdc22ce745ba014ec9` |
| `faros-app/app/Services/Reconciliation/BankWorkspaceProjection.php` | modified | `48a36b1fff6fbe1348981f780a4c5f1ecd7d24c5be7a1ac7067d35dd98951364` |
| `faros-app/app/Services/Reconciliation/BankWorkspaceSummary.php` | new | `8aec6844fa8e02803929e4ac1613a06a382bd9f138ffdc26efda50cb78092e4e` |
| `faros-app/resources/views/workspace/pages/bank-summary.blade.php` | new | `f5d5ad2b6c752bb58575c83623bf66f1055c70952450db130f270e02bb8965d6` |
| `faros-app/public/css/bank-summary.css` | new | `efde2a5f110488e43f7810555dbc1d658646ac61d4e78ee3112a20011a7a5d76` |
| `faros-app/tests/Feature/BankWorkspaceSummaryTest.php` | new | `afec81b478d156b0113077ba4ada686e492f3eca4a2a1771cfb948140dfdd2de` |
| `scripts/qa-bank-summary.php` | new | `e6be6a9593a4d978b06743740fb401ad817f75f7f5f5f57edf0cdaa7b0927b01` |
| `scripts/bank-summary-browser.py` | new | `b649fda0719f4fa4927ad4d64288b68a16c4a313300d22d4022999d120e73026` |
| `scripts/bank-summary-profile.php` | new | `1c7c4896e57193c03226dac6d4759b905fdf4e684a7f9604e4f992c584710a41` |
| `scripts/bank-summary-final-check.php` | new | `111d4d59a22f6165422da46dae48371ecd9313ce41dac4bdbe91d46366e5e5de` |
| `scripts/bank-summary-runtime.php` | new | `4b0fda429f6e1a789cd62e84a08fe1490f8a9f7ee2bf7e13756298615ad4827c` |
| `scripts/bank-summary-delivery.py` | new | `95228de9d93c4d18c209dfdd730ac8042fd4afde2aa05039bead45e2e8717434` |
| `docs/reviews/BANK_SUMMARY_PLAN.md` | new | `cac9a8c161033865a6617279bf6ef39064d4b8dd730653dca319d6f84551a559` |
| `docs/reviews/BANK_SUMMARY_DELIVERY.md` | new | `c62524395cf5b2ad357e1160e8df2623e4d20d1488bf932428ff1877bc759e49` |
| `docs/guides/BANK_SUMMARY_CARDS.md` | new | `fcfe9d497abd2b70576ba28bcdcb7de4741e42749edc420a0550591538d32d22` |
| `docs/architecture/BANK_SUMMARY_CARDS.md` | new | `126ef719f3693f2854869861a116660cfc2f902520afecac2a042353462525c9` |
| `00_START_HERE/README.md` | modified | `8ba0227f0f5f0d43cb2f3c82edbeca4152acd854357e28e0ca376ab764fc35c9` |
| `docs/CODEX_READ_FIRST.md` | modified | `ceec14ab9549d65d6aa67027168977a10b88e86e7206e5174b93daa43588fdd9` |
| `docs/CURRENT_PHASE.md` | modified | `4c5949e66a5fc2bca06ff73ef7140ad7b70ecdcfe6a553d7a901150151efe1de` |
| `docs/DECISION_LOG.md` | modified | `d69d6d8aa4a5a083a993548f042221a83c9490de03fd795e1249573da1d76417` |
| `docs/HANDOVER_LOG.md` | modified | `1543073a6a91b60ca036a56024d15bbc3295b27d7f5f406ba7561d6bd5f94995` |
