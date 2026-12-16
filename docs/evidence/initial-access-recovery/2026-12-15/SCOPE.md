# Initial access 500 recovery -15December2026

User request: initial FAROS access returns500. Scope: root/login/session initialization, database readiness and local startup only; dashboard smoke/ACL routing directly affected. Preserve previous Dashboard1 optimization and analysis-only Dashboard2 scope, all finance/source/approval data and existing work.

Ownership planned: START_FAROS_APP.ps1, focused local MySQL readiness helper if necessary, precise DB-connectivity exception response, isolated regression tests, recovery manual/review/evidence and append-only phase/decision/handover/architecture notes. Determine exact final files before editing; capture preimages.

Acceptance: existing correct MySQL8 local3307 instance restored without initialization/migration/reset/credential or grant changes; / and /login return normal redirects/200, protected routes redirect unauthenticated visitors; temporary DB unavailability returns sanitized503 promptly, not generic500; session/CSRF/encryption/auth/approval boundaries retained. Test readiness/negative paths and real HTTP access, with no SAP business request/write or fabricated business UAT.

Rollback: revert owned source hunks only, retain current data and healthy processes. Do not stop MySQL5.5 on3306, delete session/cache/history, kill workers or install a new OS service. If starting existing correct local MySQL8, record binary/config/data directory checks without secrets; preserve server on completion. Existing schema migration count must be checked after connectivity recovers; no migration planned. Existing maintenance authorization, no new business phase.
