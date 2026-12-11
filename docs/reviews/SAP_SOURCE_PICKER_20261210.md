# SAP configuration source picker — 10 December 2026

## Scope before coding

User reports that registered Production source cannot be selected in SAP Data Source. Confirmed code path: `ApplyGlobalSource` unconditionally replaces GET `source_id` for module `sap` with the applied global source. SAP configuration controller already authorizes accessible configuration sources separately; the dropdown deliberately lists both environments. Thus a legitimate explicit configuration selection is silently replaced by Testing.

Separate existing restriction: `GlobalSourceContext`, `SapRegistry::active`, `SapClient::session` and `SapSync` intentionally do not enable Production SAP operations. This patch does not remove those gates or activate/connect/sync any Production source.

Ownership: `faros-app/app/Http/Middleware/ApplyGlobalSource.php` (default only when configuration GET has no explicit selection); `resources/views/workspace/pages/sap.blade.php` (explain existing Production limitation, align disabled actions); dedicated `tests/Feature/SapConfigurationSourcePickerTest.php`; focused browser/evidence/docs/handover. Preserve prior WC search/format modifications. Browser investigation additionally confirmed `public/js/global-source.js` overwrites `.sap-source-picker` and sets it inert on mount, even after the controller correctly renders Production. Extend ownership to that shared helper, exempting only the existing SAP configuration picker form from automatic field pinning. All financial forms and server scope guards remain unchanged.

Acceptance: explicit authorized Production/Testing configuration selection persists across SAP tabs/refresh; missing selection defaults to applied global source; global financial source and financial query/POST isolation remain exact; invalid/foreign/unprivileged requests fail, never silently fall back; no SAP requests, source activation/version changes, sync/financial writes from viewing. Production activation/session/sync remain blocked and clearly explained.

Impact: SAP configuration four tabs, shared middleware default; directly related global financial source/isolation guards. No unrelated module sweep. No migration/schema/source-policy/approval/fingerprint/Production deployment changes. Relations unchanged: user/permissions → global session revision → financial scope; configuration GET source → existing authorized SAP controller → configuration view. Rollback only owned middleware/Blade/JavaScript hunks from preimages; remove additive test/helper if desired, never restore whole files over prior work.

## Implementation and user guide

`ApplyGlobalSource` now supplies the SAP configuration default only if `source_id` is absent/empty. Explicit IDs reach the existing controller validator and permitted-company query. Invalid, nonexistent or foreign IDs are not replaced silently. This configuration inspection does not change the global session or its financial source/revision. The four SAP tabs already include selected source IDs in their links; they now work as intended.

The shared global-source JavaScript now exempts only the existing GET `sap-source-picker` form from operational field pinning and inert state. Explicit configuration selection remains interactive and agrees with the server-rendered identity; financial forms remain pinned and server-authorized.

The canonical SAP view explains the existing Production limitation. Test/Sync and inactive-Production activation controls are disabled to agree with the unchanged server gates; an already active source can still be deactivated by its authorized configuration administrator. No source policy/service, credentials, TLS rule, environment, database namespace or runtime source data was changed.

After Ctrl+F5, open **Koneksi SAP & Sync → Data Source → Pilih sumber terdaftar**, select **#2 SMA Production**, then click **Pilih Sumber**. The Environment and CompanyDB shown below follow that source. Changing tab/refresh preserves the explicit configuration selection. The top global toolbar remains its applied financial context; inspecting configuration is not applying Production to operational menus.

Read-only inspection of actual local source metadata confirmed source1=Testing/active/version3 and source2=Production/inactive/version2/last_test_at=null. No credential or endpoint values were read into the report. Therefore registered Production configuration exists, but production connectivity/sync is not enabled. This patch does not claim a live Production connection or remove the existing deployment gate.

Audit coverage: existing source-context changed/rejected events and SAP mutation rejection/versioning remain; configuration reads do not create financial documents or source activation events. Engineering change tracked by this report, focused tests, preimages/checksums and handover. Schema/relationships are unchanged, so no new ERD/data dictionary table is needed.

## Verification

Initial focused regression reproduced the wrong selected source before the middleware change (expected failing baseline retained). Latest backend results: **5 focused tests / 57 assertions PASS**, plus **7 related regression tests / 182 assertions PASS**, total **12 tests / 239 assertions**. Covered explicit/default/invalid source selection, all four SAP tabs, permissions, company/environment isolation, stale/missing POST revision, Production activation/session gates, and SAP read-only policy. No HTTP sent by backend fixtures. Browser fixture helper `scripts/qa-sap-source-picker.php` creates only owned synthetic configuration/user/source rows in the guarded Testing database; no banking/financial fixture, SAP session or sync is needed. Runner: `scripts/sap-source-picker-browser.py`.


Final Chrome result: **16/16 checks PASS**, zero JavaScript exceptions. Native GET dropdown submission, interactive picker, tab navigation, refresh and return to Testing verified; applied global source remains Testing. Viewer cannot see administrative actions, Production sync remains disabled, source versions/activation/sync-history unchanged. No POST or SAP request during configuration inspection (normal login and explicit global Testing setup are separate). Owned synthetic users/company/sources retired; own browser/server stopped. No operational financial record changed.

Desktop 1672x941 and mobile 390x844 screenshots visually inspected: selected Production agrees with identity, disclosure explains the gate; mobile has no page overflow and tabs scroll within their container. Evidence: `../evidence/sap-source-picker/2026-12-10/browser/production-source-desktop.png`, `production-source-mobile.png`, and `results.json`. This verifies synthetic UI behavior, not a live Production connection/business UAT. Canonical UAT checklist is unchanged.

Three earlier browser attempts remain preserved: first fixture used an admin seeing over 100 retired sources and hit the existing configuration-list limit; second used an admin-only readiness predicate with a scoped viewer; third exposed the real shared-JavaScript pinning defect after the backend fix. All were retired/stopped and the final full browser run passed after correcting the harness and runtime defect. The unrelated admin-list 100-source cap was not changed. The runner's original results scope mentions inherited baseline/draft wording; no baseline or draft was created by this runner, and its descriptive label has been corrected for subsequent runs.

Migration status read-only: 33 existing migrations Ran; none added or executed. PHP lint for middleware/test/QA helper and Python compile succeeded. Git diff whitespace check succeeded. Preimages/manifest and verification hashes retained in the evidence directory. No Production activation/deployment, sync or SAP business write was performed.
