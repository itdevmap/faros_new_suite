# Manual statement upload account selector - 14 December 2026

Scope before implementation: diagnose missing Akun bank choices in Rekening Koran / Upload Manual, compare actual authorized account catalog, global company/source/environment and upload grants, then repair the demonstrated cause. Direct impact: Akun Bank & Identitas and statement history/navigation; upload POST must retain source revision, company grants, active account and file validation. No SAP call, financial approval, permission changes or schema changes are authorized by this maintenance.

Ownership: new focused test and diagnostic/evidence files; only necessary hunks in IntakeController, canonical statements view and a new shared selector partial if indicated. Preserve existing dirty AR/AP/storage/auth/layout work. Existing 38 migrations checked Ran before changes.

Acceptance: eligible active authorized accounts appear in the correct selected namespace; inactive, other-source/environment and unauthorized accounts never appear or upload. Empty states explain the actual cause without suggesting nonexistent permissions are granted. Source switching, history filters, account masking and upload POST rejection remain covered. Record focused test evidence, actual read-only diagnosis, UI captures and audit.

Rollback: restore only owned hunks using captured preimages; retain all business/source/security/audit data and worker state. No data rollback or migration down. Existing maintenance phase remains unchanged.
