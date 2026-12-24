# Installment continuation - scope before coding

User decision 17 December 2026: approval amount is **total remaining contract schedule**. Approval is for schedule data only, no borrowing/disbursement authority. This unblocks contract16 within the existing authorized module; no production deployment or business phase change.

Reuse encrypted/signed cash_workflows and immutable cash_snapshots with a distinct loan_schedule kind. Existing schema already supports kinds and revision lineage; additive tables proposed in16 are unnecessary duplication and will not be created. Company/source/account/currency permissions, independent stages, audit and budget authority binding remain canonical. Master schedule is managed inside Budget Mingguan/Pengeluaran, not a new main tab.

Finance enters remaining principal/interest/fees per installment from a referenced external schedule and as-of date. Full remaining amount is the authority basis. No amortization is inferred. A prior AP-mapped installment must use verified AP selection, never manual expense. Weekly expense selections reference the frozen approved schedule and stable installment; remaining capacity across accounts/weeks and approved commitments is protected under existing company locks. Approved claims cannot disappear through a smaller draft or master revision.

Owned existing files and exact preimages: docs/evidence/weekly-installment-master/2026-12-17/scope.json and preimages.zip. New schedule service/controller/view/JS/tests are owned by this continuation; shared routes and ApprovalPolicy receive only necessary new-kind integration. Concurrent Closing work is preserved.

Acceptance: full-contract threshold bound in policy; independent draft/submit/review/approve/reject/revision and immutable snapshot; row selection/date/partial amount persists into native weekly budget; duplicate/source/date/currency/RBAC/concurrency negatives; daily forecast/actual/exports reuse; read-only SAP; screenshot/manual/audit evidence. Rollback only owned hunks/new paths, never financial or audit rows. Tests must use isolated Testing transactions; no actual finance approval performed.
