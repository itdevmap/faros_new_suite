# Activate NIK login

User requests completing the previously prepared NIK feature now, including login and related user administration.

Scope: primary NIK login form and server authentication, rate limiting/auditing/session/CSRF preservation, administration display/assignment and new-user NIK input, deployment-safe additive migration and documentation. Preserve all unrelated dirty work, passwords, roles, company grants, bank matching and operational financial data.

Transition: no fabricated NIK values. Users without NIK may continue signing in with their existing email through the same field; once assigned, they use NIK with their existing password. Retain cached email-form compatibility for unmapped users. NIK is a trimmed uppercase unique ASCII string (leading zero preserved, max 64): letters/digits first, followed by letters/digits/dot/underscore/slash/minus. No whitespace, controls or @ to avoid an email alias collision. No assumption of a fixed 16-digit national identifier; real mappings are entered by an authorized administrator.

Acceptance: assigned/active users authenticate by NIK; inactive users and wrong/malformed credentials fail; email is accepted only for unmapped users; NIK/password stay out of flashed input, logs and public serialization; alias/case variants share rate limits; privileged NIK changes are audited and duplicates rejected. Sessions regenerate and auditing fails closed. Existing unmapped accounts remain accessible before/after migration.

Verification: inspect actual configured DB metadata without secrets/PII; apply only the exact NIK migration to the isolated QA schema, run focused authentication/NIK/admin tests, inspect actual Blade with a safe browser, then apply the same additive migration to the verified configured application database if absent. No account identity assignments without supplied real NIKs. No rematch, financial action, queue restart, dependency change or broad migration run.

Rollback: retain accounts, assigned NIK data and credentials; revert only owned form/auth/administration behavior if needed. Do not drop a populated identity column as an application rollback.
