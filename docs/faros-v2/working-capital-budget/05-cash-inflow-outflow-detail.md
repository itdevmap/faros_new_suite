# Inflow/outflow contracts

AR/AP selections reuse WeeklyInvoiceCatalog and WeeklyPlanning: native document/run/snapshot identity, partner, due date, original/outstanding, chosen amount/date, probability or priority, PIC and notes. Probability does not reduce the nominal plan; weighted AR remains a separate original forecast.

Non-AR receipts: optional `data.receipts[]` in the existing cash_workflows payload: UUID id, unique reference, configured category, description, payer (`payee`), exact amount, ISO date, PIC/note and non_ar declaration. UUID is deterministic from request key/reference when the API omits it, preserving retries. Existing company locks protect duplicate references across active plans, accounts and retained approved commitments. No receipt is actual merely because it was planned.

Non-AP expenses retain original validation and categories, extended with installment, leasing and CAPEX. They are audited weekly obligations, not an invented SAP AP bill or automatic recurring loan schedule. A controlled recurring installment master is not present in the existing schema; no amortization/loan schedule is fabricated.

Source, planning, approval and actual states are displayed separately. Non-AR actual uses an approved plan and validated incoming bank evidence, rejects internal transfers/native AR linkage, and shares existing bank cash allocation limits. AR/AP actual still requires native invoice/payment relationship proof.

Optional `restricted_cash` is an exact portion of the existing gross `minimum_cash`, bounded 0..minimum_cash. It is disclosed separately without a second deduction. An omitted field from an older client preserves the previous breakdown; explicit null means unknown. No borrowing authority or new recurring master is implied.
