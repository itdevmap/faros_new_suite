> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Reference exception -changed files

No migration/table change. Owned source delta only; parallel allocation editor partial/assets are excluded. Workflow/routes share concurrent allocation changes: their source patch contains only the reference guard/route, while ZIP snapshots contain the complete current shared files. Do not restore shared files wholesale. Preserve source-before.zip/documentation-before.zip and compare latest hashes before rollback.

| File | Kind | SHA256 |
|---|---|---|
| `faros-app/app/Services/Reconciliation/BankCandidateGraph.php` | modified | `28e7c2f21916877f421ea5d2c59a99183c8f1f6c9923204dea7b142a175e6d8b` |
| `faros-app/app/Services/Reconciliation/SmartBankMatching.php` | modified | `f056dfe5309f3770d3b1db70aea058aa3df8da6b41c7e0032585005b38fc3845` |
| `faros-app/app/Services/Reconciliation/BankMatchingAutomation.php` | modified | `7cb84d317b18886620ba54617aec2058683e07c30d1e401d37defbc2d65d1574` |
| `faros-app/app/Services/Reconciliation/BankMatchingWorkbench.php` | modified | `d0a30211fe4fbce2f5ff66e8b7435c186c422410d7453d4b678de7e094b24670` |
| `faros-app/app/Services/Reconciliation/ReconciliationWorkflow.php` | modified | `2cc6955f096b41b289db82e325838527f2ef885193c6fd2b323d2c1505569c25` |
| `faros-app/resources/views/workspace/pages/bank-workbench.blade.php` | modified | `28598aff262429526be6cf4b46b2cab007afacde45c5fafc975ef0eaec2f987e` |
| `faros-app/resources/views/workspace/pages/bank-score-breakdown.blade.php` | modified | `f324f04953542dcea99475813a31a72b0387c4db462b37b94b9e8b8429f08bb3` |
| `faros-app/app/Http/Controllers/BankMatchingController.php` | modified | `2e4a5863e3231409388102db322dc91182949333fee3d41fc201fb483553b337` |
| `faros-app/routes/web.php` | modified | `ae7f8ef42b2438589f77f97081989f6949267a2d9940fe66372010a6f27e0c46` |
| `faros-app/public/js/bank-workbench.js` | modified | `ddda6acd6cc1b55b32c2ca071001b386ca62321561f094b20dc178cd72e4176a` |
| `faros-app/app/Services/Reconciliation/BankReferenceException.php` | new | `b6ccc8ad0e98a4b32520dbac7524ecbd59c9c0819afb4447b866d1b8653cc765` |
| `faros-app/tests/Feature/BankReferenceExceptionTest.php` | new | `3dbc1472574d28a147360bd6bba37065d7f8e2d2bd841f932594b2415eba5b0c` |
| `scripts/qa-bank-reference-exception.php` | new | `293131976e8200ef23ddc99b9d6d80227f7fd068b9e71ae23d6e52807f41a0dc` |
| `scripts/bank-reference-exception-browser.py` | new | `90d166a05a2d8a872e8a64aef2fe497932c1f2ad7344389ed13c5dc27a1944b8` |
| `scripts/bank-reference-exception-runtime.php` | new | `b5005b0c6b9868fceda52947d0d2d041a1704366997beae9820d3f0dc6cab565` |
| `scripts/bank-reference-exception-reload.ps1` | new | `5c21815fac0403c7481e520f90ca4976f860254bb01e30e3058487d2cb298bf8` |
| `scripts/bank-reference-exception-final-check.php` | new | `5c38ba2cfe1ed0f7d710d1ab8a74236b14d55203adbed8e733d1bef131a82376` |
| `scripts/bank-reference-exception-profile.php` | new | `1ba2ea3ee2c66e16076c11b83447265d70db5be872a199e4f4db7a5d8b00da5b` |
| `scripts/bank-reference-exception-delivery.py` | new | `335274e550dbd8079fae9fe91086369073e7fa9e0f7836bcebbc50be1a82ca0a` |
| `docs/reviews/BANK_REFERENCE_EXCEPTION_PLAN.md` | new | `ff182b16241b384af321219481ae66dd32570f5ad8dbf85b4ca8635984223e7e` |
| `docs/reviews/BANK_REFERENCE_EXCEPTION_DELIVERY.md` | new | `829b7776f7134458cc8865d9851a653a3fa84cd58a8be0362b9b5a3fd4235ac6` |
| `docs/guides/BANK_REFERENCE_EXCEPTION.md` | new | `a0e7e93ced53b44d9217f861ec34b1fe02bf44aa9f738252624a16b6dd82fad1` |
| `docs/architecture/BANK_REFERENCE_EXCEPTION.md` | new | `4905ee2cc9d3a12d7c25f6ce34c2dfa4ec8f07e0d010cbbea0daf3acd79a728e` |
| `docs/guides/BANK_RECOMMENDATION_SCORE.md` | modified | `e7ba6b49115a8bab6c7199c54cc72ccd2e0944dd497dcb017add170f0fe6e82e` |
| `00_START_HERE/README.md` | modified | `a9a47b4c7691db889249160343d3b21f67d4c9536566f88c49ca3a7f70bd5634` |
| `docs/CODEX_READ_FIRST.md` | modified | `e2716448eb0fed3314b6dde0124cc61b62db8264703ffce03c096a67a2e939c6` |
| `docs/CURRENT_PHASE.md` | modified | `6ae10b3e9d12cd44893ae9760688a441ca5b2da9f6145fc3ce68edec16ad2448` |
| `docs/DECISION_LOG.md` | modified | `b295ebed95c00a29960be916065505af5aee44f11cdfbcb4bfb8a58b86e89784` |
| `docs/HANDOVER_LOG.md` | modified | `c169378d54e0d5d31c20b2e93404b4605d76d4e91280d07b0fd3f24c7233fc51` |
