# Nama bank pada validasi rekening koran

Scope/ownership: shared statement-review Blade, focused render assertion, documentation. Affected menu: Rekening Koran > Review & Approval; shared fallback uses the same partial. No Bank matching/GL engine changes.

Acceptance: bank code/name and masked last six digits come from selected document authenticated StatementEvidence account, not global/filter account; full account number remains hidden. Workflow/validation state unchanged.

Rollback: reverse only added bank/account facts and test assertions using evidence preimage; preserve all existing concurrent changes. No migrations or finance writes. Existing Statement -> StatementEvidence -> BankAccount relationship reused.

Status: implemented. Shared review panel now displays Bank and masked Rekening/currency from selectedEvidence.account; no extra queries, schema, source validation, approval or SAP changes.

Verification: StatementWorkflowViewTest::test_signed_submission_and_maker_separation_are_clear PASS, 1 test/12 assertions (tests-final.xml). Initial test incorrectly prohibited original account identity throughout the entire authorized source preview; corrected assertion is scoped to the masked account field. Initial failure retained in tests.xml. No business UAT or authenticated browser screenshot claimed.

Manual: open Rekening Koran, select document, Review & Approval. Bank and masked last-six account appear above Periode in Validasi Sumber & Pemisahan Tugas. Refresh Ctrl+F5 if needed. Existing statement source/workflow audit retained; display-only change creates no financial audit event.

Evidence: docs/evidence/statement-review-bank/2026-12-12/. No migration or ERD change. Phase unchanged. Other menus not affected.
