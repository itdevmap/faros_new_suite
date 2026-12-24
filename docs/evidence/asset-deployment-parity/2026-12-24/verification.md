# Server/local display and actual remote branch audit

The user supplied server screenshots: Worker & Scheduler markup is visible but lacks the new bordered surface/flex action layout; AR shows an explicit stale-analysis/source message. The user then explicitly requested verifying the actual Git merging branch. A successful authenticated `git fetch --no-tags origin merging` verified remote tip **ece55652eeaab18c8d2c518637c819b624b5c367**, matching local HEAD. No branch switch, reset, commit, push or server deployment was performed.

## What the remote branch proves

- Worker template, CSS and JS are tracked in the fetched commit. `faros-app/public/css/sap-v3.css` is 7,920 Git-blob bytes and contains both `.sap-process-controls` and `.sap-process-actions{display:flex`. Its SHA-256 is recorded in [sanitized audit metadata](remote-merging-audit.json). The new styling is present in actual origin/merging, not just an uncommitted local file.
- The same remote layout references sap-v3.css, control-v3.css and several other module stylesheets with unversioned URLs. An older cached CSS response can therefore outlive a newer PHP/Blade deployment. An incomplete public-assets deployment or a different document root can produce the same screenshot; server bytes/headers cannot be distinguished from Git alone.
- Remote AR workspace uses an mtime version for ar-workspace.css. AR_ANALYSIS_CODE_CHANGED is emitted by the analysis/source version path, independently from CSS.
- Local ArAnalysis.php and DocumentSettlement.php have CRLF while their fetched Git blobs use LF; their logical text is identical after EOL normalization. The 18-file raw-byte ArAnalysis::code formula produces local `1ea680fcb6f8c3e53221e65ece4c5949c7e50f69f51fdb4f5658d00d59d495ea` versus Git-blob `d91c30a17622dc48496594f8f03ad7aa62a392d8efbc2f436de64576dc64600d`. This is a concrete way the same commit can invalidate transferred analysis across checkouts. Server physical bytes and stored run versions were not accessed, so this is not claimed as a confirmed server diagnosis.
- The fetched tree has no deployment workflow configuration under .github/workflows or the other checked deployment-file patterns. The actual hosting/CD pipeline and served release cannot be established from this repository inspection.

## Local corrective change prepared

FrontendAsset generates URLs with a content-derived version while retaining Laravel asset URL handling. It only accepts CSS/JS public paths and explicitly reports missing deployment files. All 21 stylesheet references in the shared V3 layout and both AR/AP workspace references now use it. Stylesheet content/order, markup geometry, financial source/version rules, snapshots and data were not changed. The content version changes for changed bytes even if timestamp and byte count stay the same, and remains stable when only deployment timestamps change.

This patch is **local and uncommitted/unpushed** at completion. The fetched remote tip above still has the unversioned module URLs. The server must receive the patch and matching public assets before it can benefit from these new URLs. No private environment, operational DB, worker, scheduler, sync or operational analysis was changed/run. Existing raw-byte source-version/integrity checks and the original CRLF working files were deliberately retained.

## Actual verification

- FrontendAssetTest, WorkspaceAssetVersionTest and DocumentAnalysisPeriodTest: **16 tests, 345 assertions passed** on isolated QA. Tests prove stable content URLs despite changed mtime, changed URLs despite same mtime/size, rejected private paths, explicit missing assets, rendered SAP shared/module version URLs, and existing AR/AP stale-analysis behavior/workflows.
- Actual SAP page renderer capture: **1 further test, 8 assertions passed**, producing sanitized HTML only in ignored private runtime. Unique combined total: **17 tests, 353 assertions**.
- Existing real-JS process-control browser check rerun against freshly rendered content-versioned stylesheets: **27 checks passed**, desktop/mobile, with static loopback API simulation only. See the runtime-controls browser evidence; it does not represent server access or operational process execution.
- PHP syntax and Pint passed for the helper/two new tests; affected Blade compiled through rendering tests; diff whitespace check passed.

No frontend dependency/build or DB schema/relations changed. No screenshot/HTML/PII is added to Git. The earlier worker browser screenshots remain private. Only CSS URL resolution changed, so no layout redesign was introduced. Server response contents, cache headers, public_html mapping and deployed commit remain unverified; the user requested Git inspection instead of providing server access.

## Operator action and rollback

Deploy PHP/Blade and public assets from one release to the actual document root. Check that the served sap-v3.css contains `.sap-process-controls` and flex rules and matches the deployed release. Clear compiled Blade with `php artisan view:clear`, reload the page, and verify the versioned CSS response. Browser hard refresh/cache invalidation can assist diagnosis but cannot supply a missing server file. Do not clear financial data or re-run SAP sync to repair CSS.

For AR, establish consistent source bytes/currency/source/period and run analysis through the authorized UI if its version is stale. No result is declared valid by bypassing its code/source guard. EOL/source migrations are outside this asset-only patch. Rollback only the helper/template URL changes; no database rollback or credential change is needed.
