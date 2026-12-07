# FAROS — Laravel foundation

Actual Phase 1 application; separate from the synthetic `../demo/` and reference `../laravel-starter/`. Laravel 13.42.0 is locked with Composer; PHP 8.5.10/MySQL 8.4.3 were used for verification. Blade and public CSS/JavaScript need no Node build.

Start from the workspace root with `powershell -ExecutionPolicy Bypass -File .\START_FAROS_APP.ps1`, then visit http://127.0.0.1:8871. Create your account through `php artisan faros:user:create` from this directory; no default account/password. MySQL on loopback 3307 must be running. Do not print or commit `.env` / `.env.testing`.

On a new checkout: `composer install`, follow `../docs/guides/USER_MANUAL_FOUNDATION.md` to set up isolated local/test schemas, then run migrations explicitly. Composer scripts do not auto-migrate or seed. Default seeder is empty.

Tests: from the root, run `powershell -ExecutionPolicy Bypass -File .\scripts\check-phase01.ps1`. Browser QA: `py scripts/phase01-browser-check.py` with Chrome installed; uses only the dedicated testing schema and exclusive port 8872. TestDatabaseGuard refuses local/prod or cached configuration.

Implemented: session login/logout, inactive-user checks, login throttling, sanitized authentication events, user provisioning, companies foundation and authenticated mint module shells. Not implemented: company RBAC, full immutable audit, SAP clients, OCR/email, reconciliation, budget/forecast engines or financial approvals. No production deployment.

See `../docs/reviews/PHASE_01_DELIVERY.md` for exact scope, migration relationships, evidence and open limitations. Phase 2 needs user approval.
