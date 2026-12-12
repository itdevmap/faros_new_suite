> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Phase02 / UI08 delivery

Completed locally under explicit sequential user approval. Active phase may now transition to Phase03; Phase09+ excluded.

RBAC (8 roles), independent company grants, locked service authorization, deny audit, SoD readiness, real administration UI and transactional signed append-only audit implemented. Existing local user1 configuration Admin; no financial privilege. No real companies seeded. Six accepted-page PNG hashes equal before/final (`accepted-ui-preservation.json`).

Executed: 101 PHPUnit tests / 1608 assertions PASS; browser 42 PASS / 0 FAIL, 19 screenshots. Runtime CREATE/DROP TRIGGER denied1142; SQL audit update/delete denied45000; four-process concurrent append preserves unique chain; full chain verification valid. Empty testing migration down/up executed before audit population. Existing five migrations unchanged, one additive migration/seven tables applied local/testing. Runtime CRUD only. Actual evidence: this directory's PHPUnit, browser, runtime-privilege-denial and concurrent-audit artifacts. No live SAP/email proof.

Initial failures retained: Blade directive whitespace/EOF, changed403 expectations and audit-actor retention baseline counts, wrong same-origin CSRF expectation. Resolved without bypassing negative controls. Cross-origin request without token returns419. Failed test XML sanitized to exclude HTML/ephemeral tokens. Signed QA identities/one synthetic role retired, not deleted.

User guide/visual comparison: docs/ui/UI_08_AUTHORIZATION.md and docs/guides/USER_MANUAL_ADMINISTRATION.md. ERD/dictionary/security/matrix/flows updated. Exact changed/new files in inventory-diff.json. No git/commit available; source backup session.json. Scope source hashes/accepted preview assets retained.

Limitations: finance workflows not yet implemented here; approval guard is foundation. Independent backup/retention and privileged DBA threat controls require deployment hardening. Company/user selector lists cap100; user/role/audit/grant tables paginated. No load/WCAG certification claimed. Production deployment excluded. Runtime migration rollback unavailable by design; populated signed history must not be dropped. Local/testing credential files not modified or included in evidence.

Preauthorized gate accepted; continue only to Phase03 after this handover. No further routine permission needed. SAP unavailable => local contracts first; Gmail OAuth later with actual credentials/consent pending.
