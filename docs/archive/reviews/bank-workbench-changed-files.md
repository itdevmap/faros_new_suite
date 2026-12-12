> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Bank workbench — changed files

No migration/table change. Baseline originals in source-before.zip and audit-verifier-before.zip; root handover headers preserved in documentation-before.zip. New evidence has task-owned paths; existing UAT JSON/Markdown hashes unchanged. Source patch covers implementation/new deliverables; existing documentation changes are additive latest-status blocks.

| File | Kind | SHA256 |
|---|---|---|
| `faros-app/app/Http/Controllers/BankReconciliationController.php` | modified | `887368872fcf0785fd55a3d19518cda378f8a5c2d2230999b1f5c59b2ece9237` |
| `faros-app/app/Http/Controllers/BankMatchingController.php` | modified | `043ebfea947416613a8e0435ae69be16f10e5753c9c400bf13193890e1575085` |
| `faros-app/app/Jobs/MatchBankAccount.php` | modified | `825bb6a121fee644066de55c5d370914e9cfdde1cd9b732cf0003b8b0dbb1e92` |
| `faros-app/app/Providers/AppServiceProvider.php` | modified | `edc596eee0985a02c624464512d8a092d745c5c11a5bfb9442a00fdd465fd421` |
| `faros-app/resources/views/workspace/pages/bank.blade.php` | modified | `a81d16f38cd11e2b5117bb1ce4c934591d573b11e3826af2ebd628dfe14fc6cb` |
| `faros-app/public/js/operations-v3.js` | modified | `22adf1a4103b15f76c397a848e4d2522126912ea4e531cfac10a4c5aa48089f9` |
| `faros-app/config/v2.php` | modified | `510436ebd06ff26e0277fd3a1a4f9e14d64cddf5ef1c11daff617ace9502e7c8` |
| `faros-app/routes/web.php` | modified | `77e510ebc7adbd59944d52fe32e9a9248c4681d1eda9cf5eb662f74e8b661980` |
| `faros-app/app/Services/Reconciliation/SmartBankMatching.php` | modified | `b3c790cff1b00c579822ea4cd5dadec3e8b19fb9ed0ffa1c265c2da1896d0593` |
| `faros-app/app/Services/AuditTrailService.php` | modified | `ab1c03a32f609cd19d134cd0658a33edfdef90d0edaff3673b539d011b8d96fd` |
| `faros-app/app/Services/Reconciliation/BankMatchingAutomation.php` | new | `65dbd1c4064fbbfc6e679a135f7b456903dd3c18058a1639bb56ec68cf480b37` |
| `faros-app/app/Services/Reconciliation/BankMatchingWorkbench.php` | new | `313064f80715894b9d41072001f3223abdf599877eab697a61fcbee0b330d8be` |
| `faros-app/app/Jobs/FinalizeBankMatchingRun.php` | new | `a70405ed13c9b2e73e1355f907103a65d0a7a84edd8f16bb4737d32c0eb15501` |
| `faros-app/app/Jobs/ProcessBankAutomationPublication.php` | new | `f2a5d3b056817fbad93c142b841213ab03c198fda0443000954ee8a3944ee292` |
| `faros-app/public/css/bank-workbench.css` | new | `9733dbfeac921cf95950d7df13879b99af289ae60a8781f65a205e8f8f27dc74` |
| `faros-app/public/js/bank-workbench.js` | new | `f9dfd1c66a31f4b75629329b91d0d46fc18f392825b0c0cd0cc65822afaaba16` |
| `faros-app/resources/views/workspace/pages/bank-workbench.blade.php` | new | `b498571398df6629193cff196da4802d62ad927b1d681fc93e90592ce6225717` |
| `faros-app/resources/views/workspace/pages/bank-workbench-allocation.blade.php` | new | `de28b3cb7925e22184eb9180fd49a505174fa8b66296235536bda6ed14d6d93c` |
| `faros-app/tests/Feature/BankWorkbenchAutomationTest.php` | new | `5d8b0d304feac56af6e65487c1f67272d0090d95594e5f8b0f9021f8eff90792` |
| `faros-app/tests/Feature/BankApprovalAuditPagingTest.php` | new | `bd1b3b956106a66bb8e22bb540814e4331d341ddcbb145d587dd384287b86cba` |
| `scripts/qa-bank-workbench.php` | new | `9a2f8e6a7906cc70f603407e949a3602707b96ef297a185bb45c97e85977b3f2` |
| `scripts/bank-workbench-browser.py` | new | `a5a7790e6ed997c72108e1a506dde83a600b6809ceb5e1f68cb7d23f91381d7a` |
| `scripts/bank-workbench-profile.php` | new | `136b9460df40e54120e8a2a1971b4af42574c75add0e7fe1e276338006190d29` |
| `scripts/bank-workbench-runtime.php` | new | `db786a70bed03b8b872f0c82062f7f092de671b8b623c153ebf62889d5fd760f` |
| `scripts/bank-workbench-reload.ps1` | new | `4c2547b7f23baa0588befcaddbad622e97ad38fb17d4ca4cb4065764c11fe28a` |
| `scripts/bank-workbench-final-check.php` | new | `62a0ccad6875002cd52dd8555e702b5d7d1f9be0297bec80a874b6893d7e3a75` |
| `scripts/bank-workbench-delivery.py` | new | `a7cd16f9705b39ba07eaa429e8c320d871aae5446af05fcac525ecddf559b234` |
| `docs/reviews/BANK_WORKBENCH_PLAN.md` | new | `70ef66a3eda52920e255747a1147d90a615190e784e26c03f8a94636a1bf6385` |
| `docs/reviews/BANK_WORKBENCH_DELIVERY.md` | new | `63be03a987f824f02e2829d0802e3a1478ded5cd8df82ab69959eadc5ec941be` |
| `docs/guides/BANK_WORKBENCH_AUTOMATION.md` | new | `8f30046dfa94ecef0ddecd2eeeec0cf0eae09ce45ac0acc474ccae31e06c1354` |
| `docs/architecture/BANK_WORKBENCH_AUTOMATION.md` | new | `99bdc044097a81fd704c5cc3c54a5506267bd0fe3e7924af55f71692a53ce44e` |
| `docs/CURRENT_PHASE.md` | modified | `ca4272f6b481681699a5e60b7d2ae510a3605c883a5e6a1c45964f8dcee0c80f` |
| `docs/DECISION_LOG.md` | modified | `f82ed55249af6398a81bc7fbb789b139cca60f1641a2bc124843c748519790b5` |
| `docs/HANDOVER_LOG.md` | modified | `f2e2c1876c380108d956205021a17754e70dc2c4e2ea4246e9f8a2eea9b4c481` |
| `00_START_HERE/README.md` | modified | `e70a52f27ff4309384785b015011b5cbba979ba1de1f4c4ce66229785c92b1b1` |
| `docs/CODEX_READ_FIRST.md` | modified | `9984a8cc984453b18857bd6cc41c6c65e32a1be1b0d8331ecc854215e3918324` |
| `docs/faros-v2/00-user-decisions.md` | modified | `0aaa6dd26ac549cf9b647cd9dfd8f6d524f49199f8f87cbd5cf09e39f76432b2` |
