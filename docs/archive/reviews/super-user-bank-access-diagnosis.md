> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Super User bank/report access diagnosis - 2026-11-17

Scope/ownership: read-only local permission, role assignment, company grant and active bank namespace inspection; this note and handover only. Acceptance: distinguish role capability from effective company-scoped access without changing grants. Rollback: documentation only; no runtime/schema/financial/SAP mutation. Current multi-bank audit phase gate remains unchanged.

Fresh local inspection supersedes earlier two-user snapshots. Active custom role super_user (role9) is assigned to user4, has bank.statement.upload and all six ReportRegistry view profiles/dependencies. However user4 has no user_company_access rows; effective upload/view company lists and report tabs are empty. Two active bank accounts belong to company1/SMA, source1, Testing. Bank master is present and active. User1 still has system_admin only, no upload permission or company grants. No account names, email, credentials or bank numbers collected.

Cause: missing company scope for the super_user account, not missing role upload permission. IntakeController intersects active accounts with AccessControl companyIds(bank.statement.upload). ReportRegistry also requires active can_view company grants. Both therefore return no selectable/report scope for user4. No cache invalidation/relogin workaround is needed for grant changes; authorization reads current DB.

Manual resolution: legitimate configuration Admin user1 -> Otorisasi & Audit -> Company Access -> select the actual super_user account (user4) -> SMA -> View Yes, Approval No unless separately authorized -> save. Then use user4 and refresh Upload Manual; both eligible active Testing accounts and Laporan tabs should appear provided global source/environment match. Do not change system_admin into an implicit finance superuser. User must distinguish existing Admin1 login from super_user4 login. No grant was automatically assigned by this diagnosis.

Validation: live local SELECT/service checks of active roles, effective permissionCodes/companyIds, role membership, ReportRegistry rights and available tabs; migrations17. This was diagnosis only, no new runtime test run, no fabricated pass claim or live SAP call. Earlier full-suite counts remain historical.
