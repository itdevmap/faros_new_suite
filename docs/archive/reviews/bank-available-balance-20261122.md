> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Available balance display correction ? scope before coding

User correction: display available approved bank/GL subtotal as headline without withholding it because another account is incomplete. Ownership: Bank-to-GL balance overview Blade only, focused render tests, guide/status/handover/evidence. No service arithmetic, source proof, finance, schema, SAP or phase change.

Acceptance: partial bank/GL show available sum as main number with explicit partial coverage; complete totals retain total labels; proven zero stays numeric zero; absent evidence stays unavailable, never zero; incomplete overall difference remains unknown. Existing account details/source/currency isolation unchanged. Impact: Bank-to-GL presentation only and existing subtotal contract, no unrelated sweep.

Rollback: revert owned Blade/test/docs hunks from available-saldo/preimages.zip after checking newer changes; never restore entire shared files. No data or migration rollback. No ERD/data dictionary change. Git executable/repository unavailable; use preimages and SHA manifest.


## Delivery

Implemented only the overview Blade headline/partial labels. Changed application files: resources/views/workspace/pages/bank-balance-overview.blade.php and new tests/Feature/BankAvailableBalanceViewTest.php under faros-app. New read-only actual preview harness scripts/bank-available-balance-check.php; status/decision/handover/guide updated. No service arithmetic, controller, schema or permission changes. Read relationship unchanged: authenticated overview totals/subtotals ? Blade headline plus coverage.

Focused render tests:3cases/14assertions PASS, partial bank and partial GL, missing evidence, proven zero, complete total/difference, incomplete difference preserved. Initial test caught a label replacement miss, corrected before final run; initial log retained. No unrelated module suite. Actual retained SMA read still2accounts/1knownbank and64154337.3800subtotal; component preview regenerated with main available number. Screenshot is actual-data component-only, not logged-in browser/liveSAP evidence. Existing normal-browser9checks are prior delivery evidence and not claimed as rerun. No financial POST or live SAP request.

Manual: Rekonsiliasi Bank ? Bank-to-GL, refresh/Ctrl+F5; available Rp64.154.337,38 is headline with1missing account annotation; no new approval necessary. GL unknown remains unknown. Local schema33migrations/72tables unchanged; preimages, hashes, focused tests and component screenshot in available-saldo evidence directory. Engineering audit records view correction; usual workspace-view audits remain intact. Canonical UAT unchanged. No phase advancement or new business acceptance claim.
