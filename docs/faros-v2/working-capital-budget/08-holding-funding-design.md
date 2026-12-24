# Holding funding

Reuse WeeklyFunding, HoldingConfiguration, holding_leg workflow and signed approved snapshots. Holding is explicitly configured, never inferred from an illustrated company name.

Leg A: eligible subsidiary account → holding account. Leg B: holding account → recipient subsidiary account, referencing the approved contribution pool. Existing source/target/currency/version, approval, pool amount/date, reservation and actual guards remain. No direct subsidiary-to-subsidiary funding shortcut or SAP/bank execution.

Funding candidates use daily post-approved-funding free cash and remaining daily shortfall; incomplete companies are not eligible. A chosen company's initial proposal is bounded to the selected eligible account. Deficit date is visible. Backend target need uses the same peak daily shortfall instead of weekly-end net, so later AR cannot conceal an earlier need.

Contribution capacity still excludes unreceived estimated AR/non-AR. Distribution is conditional planning; approval of a contribution does not certify holding receipt. Actual needs verified paired transfer evidence. Mechanisms remain intercompany loan/cash pooling/capital contribution with the existing policy-reference restriction; there is no automatic accounting classification.

Source feasibility also reserves all remaining obligations through the end of the selected week, including AP/expenses after the proposed contribution date. Future estimated receipts do not become available cash. Verified payments against those obligations reduce the remaining reservation exactly once. The dedicated future-payroll negative and approved two-leg positive tests passed; no source overdraft bypass was introduced.
