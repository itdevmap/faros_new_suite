# Group candidate selection

Request: use the same group recommendation UI and one-click manual-allocation selection for every bank account, including 1:N, N:1 and N:M groups.

Observed source: proposals with `group` render as read-only details and skip the allocation button; older proposals with `group_allocations` explicitly disable it. The single-candidate handler resolves only one GL for the selected mutation. This is independent of the bank/company identity.

Implementation scope: shared group presentation; authenticated, current-result group-to-document selection through the existing catalog endpoint; atomic population of the existing unsaved manual editor. Preserve current financial save/review/approval logic, immutable evidence, company/source/environment/currency scopes and stale/held/case restrictions. No operational rematch or financial writes.

Acceptance: one action selects every group leg with the proposed amount across all its mutations, including shared GL legs; no silent partial selection, duplicate rows, or overwrite of unsaved conflicting choices. Old/new proposal shapes use the same UI. Single-candidate/manual pick behavior remains available. Wrong account/source, stale results, forged candidates and unavailable capacities are refused.

Validation: isolated MySQL QA for group catalog and Blade contracts; browser editor checks against synthetic HTTP responses and actual JS, no operational business requests. Rollback only the owned new service/partial and changes in controller/editor/view imports/tests/docs; retain existing unrelated work. No schema migration.
