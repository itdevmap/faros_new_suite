# Manual statement upload account selector - 14 December 2026

Scope before implementation: diagnose missing Akun bank choices in Rekening Koran / Upload Manual, compare actual authorized account catalog, global company/source/environment and upload grants, then repair the demonstrated cause. Direct impact: Akun Bank & Identitas and statement history/navigation; upload POST must retain source revision, company grants, active account and file validation. No SAP call, financial approval, permission changes or schema changes are authorized by this maintenance.

Ownership: new focused test and diagnostic/evidence files; only necessary hunks in IntakeController, canonical statements view and a new shared selector partial if indicated. Preserve existing dirty AR/AP/storage/auth/layout work. Existing 38 migrations checked Ran before changes.

Acceptance: eligible active authorized accounts appear in the correct selected namespace; inactive, other-source/environment and unauthorized accounts never appear or upload. Empty states explain the actual cause without suggesting nonexistent permissions are granted. Source switching, history filters, account masking and upload POST rejection remain covered. Record focused test evidence, actual read-only diagnosis, UI captures and audit.

Rollback: restore only owned hunks using captured preimages; retain all business/source/security/audit data and worker state. No data rollback or migration down. Existing maintenance phase remains unchanged.

## Demonstrated cause and resulting behavior

User confirmed MAP Production. Sanitized read-only diagnosis of the latest existing user4 session confirmed company4/source4/Production. Four MAP bank accounts12-15 are active. Existing user4 upload-company grants are1/2/3, not4; the same account has configuration rights, explaining why master metadata is visible while upload choices are empty. This is a correct server permission restriction, not missing bank masters. No role, company grant, source or bank status was changed by this task.

Only presentation/diagnostic auditing changed: the selector shows separate company-access, role-permission, inactive-account, missing-account and simulation explanations. Empty selectors are disabled and associated with accessible help. An authorized administrator sees a Company Access shortcut, with independent-admin guidance. Existing eligible query, max500 choices, source/environment isolation, POST guards and upload lifecycle remain unchanged. Shared partial keeps canonical and legacy presentation aligned. A synthetic company-grant recovery test ensures existing accounts appear without re-registration or approval rights.

```mermaid
flowchart LR
    Context[Global company/source/environment] --> Catalog[Existing active BankAccount query]
    Role[Existing upload permission] --> Catalog
    Grant[Existing company view grant] --> Catalog
    Catalog --> Choices[Eligible masked choices]
    Catalog --> Help[Specific empty-state explanation]
    Help --> Admin[Independent administrator Company Access]
    Choices --> Post[Original upload source/ACL/file checks]
    Post --> Quarantine[Original quarantine and scan]
```

No schema migration or ERD/data-dictionary change. Existing User→Role→Permission, User→CompanyAccess→Company, BankAccount→Company/SapDataSource relations reused. New signed `intake/upload_accounts.viewed` audit stores selected allowed context, reason and visible count only, without account numbers or credentials. Existing access-change/upload-denial/import audit remains authoritative.

Guide: docs/guides/STATEMENT_UPLOAD_ACCOUNTS.md. Evidence: docs/evidence/statement-upload-accounts/2026-12-14/. Actual source2/3 selector verification intentionally uses an unmatched document-history search to omit expensive unrelated document proof evaluation; all bank choices remain real and unfiltered by that search. Native static Blade screenshots are technical display evidence, not logged-in business UAT or live SAP verification.

## Final verification and concurrent administrative action

While this repair was being tested, independent administrator1 granted user4 MAP company view/approve access at17:45:27WIB through the existing signed security workflow, event0f16eadf-e9d2-4453-bfdc-0d1f6f2704db authenticated. This task did not perform that grant. Updated actual original controller rendering at17:46 confirms all4MAP Production accounts selectable/ready. Preserve both initial blocked and final ready evidence. Bank accounts, user roles and role permissions are byte-identical to baseline; company access differs for the authenticated independent action. No owned data rollback is appropriate.

Latest focused result21tests/287assertions PASS: existing multi-account/config-vs-finance/inactive/master/source-revision and canonical tab tests, plus permission reason/masking/Testing-vs-Production/source switching/forged POST/valid quarantine upload and synthetic independent grant recovery without approval permission.44native Chrome static display checks PASS (32initial,12actual MAP recovery) at1440/390; initial blocked desktop/mobile visually inspected, screenshots retained. PHP syntax and scoped diff checks pass. No business UAT checklist changes or unrelated module sweep.

Failed attempts retained: missing/duplicate synthetic credential reference, adjacent Blade directives causing a literal include (fixed with line separation), original placeholder assertion updated to the clearer label, scanner cache mutation refused by strict read helper (process-local array cache substituted), prior request source leaking into multi-render helper (cleared per render), and interrupted overlapping test/read attempts. These were corrected without changing runtime security or relaxing upload checks. Initial MAP cold display took62.844seconds; no performance SLA claimed. The final selected-scope MAP render took1.67seconds. Document-history filtering isolates this selector check; large unrelated document verification performance is not certified here.

Owned6runtime/test files and correct independent preimages/checked reverse patch recorded in delivery-manifest.json. Final manifest2a7f44db2017ec3323ce99392ef1c84c0cd44f6ffc9923031d4cad448226baac; authenticated engineering completion86285095-9853-4cd0-8bf8-87b744393339. Original35-migration AR delivery is historical; current38existing migrations all Ran, no new schema change. No SAP request/write, grant from this maintenance, approval decision or worker restart. Authorized maintenance complete, existing business phase unchanged. Reload Upload Manual under MAP Production; no re-registration or re-upload required.
