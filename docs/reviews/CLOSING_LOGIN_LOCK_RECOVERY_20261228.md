# Closing and login lock recovery

28 December 2026, Asia/Jakarta. Scope: `faros_new_suite_pak_vian`, database `faros_new_suite`.

The previous performance delivery had not proved that Closing completed. The user confirmed that Closing continued preparing. Follow-up database evidence found transaction 9483852 rolling back a long AR index publication while retaining the exclusive lock on admin user 4. Both a login `auth_events` insert and the Closing worker's audit append waited on that same user row. The Closing job subsequently reported `CLOSING_PREPARATION_FAILED`. Request telemetry independently identified HTTP 500 execution timeouts on `login.store`; these were not Closing permission denials.

The existing rollback was allowed to complete. No transaction was killed, force-committed or bypassed. Its remaining modified-row count decreased through 11236, 9240, 6279, 5361, 2635 and 588 before the account lock became available. Closing was then restarted cooperatively with fresh exact-scope requests.

## Changes

- `AccessControl::lockForReadPublication` takes shared locks on the same user, role membership, roles, company and company-access records and rechecks the exact permission inside the publication transaction. AR/AP derived index publication uses this method and a shared source lock. Configuration changes still require incompatible exclusive locks. The existing `lockForMutation` behavior for business actions remains unchanged.
- Only the derived publication stage of `ArAnalysis::execute` and `ApAnalysis::execute` uses this mode. Initial requests, source validation, canonical arithmetic, document results, manifests, idempotency and approvals are unchanged. Existing signed input code/version checks continue to reject obsolete pending analysis code.
- Both active app versions had `SESSION_COOKIE=faros_local_session` with different encryption keys. Port numbers do not isolate cookies. The target `.env` cookie was restored to `faros_pak_vian_session`; database settings and APP_KEY were retained. HTTP GET `/login` confirmed the distinct cookie name. This requires a one-time login in the new cookie namespace.
- Closing preparation now logs sanitized diagnostic class/file/line and SQLSTATE/driver number for unexpected failures, without logging exception messages, SQL bindings, credentials or financial payloads. Browser errors still receive only the existing sanitized reason code.

## Evidence and limits

- Three focused DB-free tests cover shared-only lock acquisition, exact permission recheck, revocation denial and rejection outside a transaction. Combined related unit run: 11 tests / 50 assertions passed.
- Actual two-connection operational lock probe: publication shared locks allowed a concurrent login-style shared lock, while an exclusive update/revocation lock remained blocked. The real AuthEventRecorder path completed in 0.234 seconds while the publication locks were held; its temporary event signature authenticated. The probe was enclosed in rolled-back transactions, with zero probe rows remaining. It did not perform or claim a real HTTP login.
- A single check of the password previously supplied in the conversation did not match the current admin account. No password was reset and no alternate credentials were tried. Actual authenticated browser verification therefore depends on the user's current login; no existing browser session was reused.
- No migration, permission grant, financial write, source snapshot edit or global MySQL setting change. Prior performance and Windows temporary-directory fixes retained. The completed-report status is tracked separately; running supervisors alone are not acceptance evidence.

Preimages and probe receipts: `.git/login-lock-recovery/`. Rollback only these owned service/call-site/test/diagnostic hunks and the target session-cookie setting. Retain source data, audit history and all completed work. Relationships unchanged: derived results remain attached to their existing analysis run and source; this changes lock compatibility, not ownership.

Follow-up target confirmed by user: Production SMA / November 2026. The Testing October report reached READY with cfReady=true and no issues; this is explicitly not acceptance of the Production target. Production preparation advanced from0/80 to8/80 and14/80. A second frontend cause was verified: metadata status reads around19-21seconds exceeded the previous15second browser abort. Closing status/detail GETs now retain context/terminal-error handling without an elapsed-request abort. Actual module replay additionally verifies a45second pending response is not aborted or overlapped.
