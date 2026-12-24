# Approval and actual verification

Original transitions remain draft → submitted → reviewed → approved, or changes requested/withdrawn and new revisions. Existing maker/reviewer/approver permissions and separation apply server-side. Submit checks valid cut-off, outstanding/capacity, dates, completeness and reserve. Approved snapshot is immutable; stale source revision/version cannot overwrite it.

Manual receipt creation/revision is signed inside the same cash workflow. Duplicate reference validation runs under existing company locks at save and transitions; a smaller unapproved revision cannot release another plan's approved reference. Retry keys remain idempotent.

Actual uses approved weekly_plan only. WeeklyActualLink validates current namespace, matched cash, direction, source relationships, transfer legs, date and remaining bank/document capacity. Non-AR incoming receipts cannot reuse verified native AR documents. A separate classified actual workflow requires independent review/approval. Variance and accuracy remain unavailable until the original completeness rules pass; known subsets are labelled separately.

Audit events reuse cash.created, cash.transitioned, cash.snapshot_completed, signed comments and exports; additive cash.weekly_display_prepared records actor/scope checksum, without customer data or credentials. Display never confers approval or evidence validity.

Worker actor resolution is installed after the synthetic request is bound into the application: binding resets request resolvers. An anonymous-Auth unit roundtrip and the actual managed queue both passed after this correction. Cached view data never authorizes a save/transition; commands revalidate original source, permissions, allocation and version inside the original transactional workflow.
