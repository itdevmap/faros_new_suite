# Master Cicilan & Leasing - operational guide and integrity contract

Inside Budget Mingguan, open the selected company's right editor and find Master Cicilan & Leasing. Its company/source/currency follows the focus account; other companies remain visible in consolidation. Click Buka / Perbarui Master. List and AP lookup are prepared in the existing display worker, with bounded polling/error/retry; no full SAP sync or per-row Service Layer access.

1. Choose + Master Jadwal. Enter creditor/lessor, unique contract reference, type, source schedule reference/location and as-of date.
2. Enter every remaining installment, including overdue unpaid obligations: stable reference, due date, principal, interest, fees. No amortization or nominal is guessed. All rows across all future weeks comprise **total remaining contract schedule**, the approval threshold basis.
3. If an obligation is already a SAP AP invoice, use Pilih AP and search the real local mirrored vendor/document. An AP-linked installment is paid through Pembayaran AP. It cannot be added as another non-AP expense.
4. Confirm the source completeness and Save Draft Master. Ajukan Review, independent Review and Approve Data Jadwal follow existing role/amount authority. Return requires comment. Draft withdrawal/rejection and revision preserve all history. Approval is only for schedule data, never loan signing or payment execution.
5. Approved installments show a frozen source, remaining unallocated amount and planned date/partial input. Tambah ke Budget adds the selected installment to original non-AP expense draft; original autosave, manual Save Draft, submit/review/approval, daily forecast and reports apply. Edit its amount/date in Biaya Non-AP; the source link is preserved. Removing a draft selection does not release a prior approved commitment.
6. Budget vs Actual remains the original approved-baseline matching/independent attribution workflow. No paid flag is introduced. Source, schedule-data approval, weekly planning approval and actual remain distinct.
7. Create a master revision using the latest document. Refresh the source/as-of when new verified settlements exist. Old frozen versions remain unchanged. New approved source requires reselecting any still-draft budget line that points to a superseded version. Riwayat shows revisions, status, amount and timestamps.

## Remaining amount, reservations and verified settlement

Approval amount = sum of entered remaining principal + interest + fees for the entire contract at that version's as-of. It is never one week's amount and never principal alone. External schedule reference and completeness declaration require independent review; FAROS does not certify a lender document solely from this text reference.

Each installment keeps an immutable ID. A confirmed incoming/outgoing planning amount never decreases debt. Only independently approved native weekly actual, tied to a frozen selected expense and currently fully matched outgoing bank evidence, can support verified paid metadata. Evidence whose reconciliation cutoff is after the requested as-of cannot be used retrospectively as proven at that earlier cutoff.

For a revised remaining schedule: gross capacity ceiling = declared remaining installment + verified paid captured at that version. Authority still uses declared remaining only. Gross reservations per account/week use the larger of the latest draft/approved commitment and verified actual at that slot; slots are summed. This includes actual overrun above plan. Unallocated = max(ceiling - reservations, 0). No paid cash is reopened merely by refreshing a schedule; no smaller unapproved revision releases approved commitments. An already allocated line can be reduced/removed only to the extent that independently verified settlement supports it. A zero remaining schedule may be approved as a revision; a new empty master is refused. This does not by itself certify contractual discharge.

## Data dictionary / relationships

No migration or new table. Existing cash_workflows(kind=loan_schedule), encrypted signed payload and cash_snapshots hold versioned source. Root workflow ID is contract_id; revision_of_id always points to the root for this kind. Revisions still use a monotonic number compatible with existing account/week uniqueness. Canonical weekly expenses reference schedule_snapshot_id + installment_id + derived loan_contract_id.

```mermaid
erDiagram
    cash_workflows ||--o{ cash_workflows : loan_root_revisions
    cash_workflows ||--o{ cash_snapshots : approved_schedule
    cash_snapshots ||--o{ cash_workflows : weekly_expense_reference
    cash_workflows ||--o{ cash_snapshots : approved_plan_or_actual
```

| Signed schedule field | Contract |
|---|---|
| contract_id / reference | Stable root UUID / case-normalized unique contract reference per company/source/environment/currency |
| as_of / evidence_reference / payee / schedule_type | Source date, required creditor source reference and installment/leasing type |
| installments[].id / reference / due_date | Immutable identity, case-normalized unique row reference and actual due date |
| principal / interest / fees / amount | Exact Decimal4 amounts; amount is sum of components, never float |
| ap_id / ap_run_id / ap_invoice_key | Optional authenticated local AP identity; aggregate mapped amount cannot exceed source outstanding |
| settled_before / settlement_snapshot_ids | Server-derived proven payment amount and immutable actual snapshot references at the source cutoff |
| amount / approval_basis | Entire declared remaining contract sum / remaining_contract_schedule |
| schedule_data_only / planning_only | Explicitly true; no loan authorization or bank/SAP execution |

Existing account/source versions, maker/reviewer/approver, version/status/comments, approval bindings, signatures and immutable approved snapshots are reused. Company locks serialize master revisions and cross-account/week reservations. Server checks always rerun at save and transitions; cache is not authority. Reader rights do not permit mutations or AP access. Currency and CompanyDB/source isolation remain canonical.

Safety bounds: 120 rows/master, 10 roots/page, 100 history entries per request and 2,000 company-source relevant versions/actuals before an explicit limit error. No silent truncation. Need to raise these only with a measured migration/index/read-model review. Retained approved obligations and audit are never deleted to satisfy a bound.

Rollback: own continuation hunks/new files only, using evidence/weekly-installment-master/2026-12-17 preimages; preserve original budget master changes, concurrent Closing, new real plans/snapshots/approval bindings and audit. No automatic production deployment or financial approval.


AP source fields are derived on the server; unrecognized child metadata cannot forge an AP mapping or settled amount. An open AP obligation cannot be removed from a revision or relabelled as non-AP through a new installment ID. Removal requires the authenticated current closed/zero AP portfolio at a compatible as-of, not merely absence from the open-invoice list. That zero source balance still does not declare a bank payment actual. Catalog context is reused within each command, avoiding full source verification per row.

New due dates and principal/interest/fee fields start blank. Finance explicitly enters zero for a genuinely absent component; an unknown component is not silently a zero. New installment/leasing budget lines require an approved master; existing approved historical lines remain frozen and readable. The selected expense carries the exact schedule snapshot and installment identity in the amount drill-down. Draft creditor/type changes do not relabel an approved source used by the budget.


Reviewers and approvers can inspect the entire submitted/reviewed schedule in a read-only component/date/AP table without edit permission. The separate approved choices never use creditor/type from an unapproved revision. AP lookup displays native extraction as-of; the extraction day can differ from the requested snapshot period-end. A source extracted later cannot prove an earlier master as-of.
