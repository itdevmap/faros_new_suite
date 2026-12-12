> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../../README.md) untuk kondisi implementasi terkini.

<!-- AR_PORTFOLIO_CURRENT_20261121 -->
21NovemberUTC/22NovemberWIB: AR now has separate operational SAP-extraction portfolio and strict historical cutoff basis. Native current amounts/aging/due/collection schedule are analyzed without promoting header paid-to-date to historical evidence. Current [design](../../reviews/ar-portfolio-design-20261121.md), [delivery](../../reviews/ar-portfolio-delivery-20261121.md), [guide](../../guides/ar-portfolio-analysis.md), [test provenance](../../../evidence/ar-portfolio/2026-11-21/test-results.json).63unique focused tests/418assertions PASS plus affected read/render reruns; native actual outstanding199/Rp1758399527.71, overdue55/Rp524483130.66, due-soon17/Rp28711538.58; full portfolio scope/date limitations apply. Earlier historical accounting definitions below remain valid for the cutoff basis. Canonical business UAT is unchanged.
<!-- /AR_PORTFOLIO_CURRENT_20261121 -->

# Outstanding and AR aging

Phase B implementation record - 19 November 2026.

Outstanding is the existing source settlement engine's native currency open amount as of cut-off, including actual valid payment/credit applications and proven cancellation/history. It is not total invoices minus unrelated payment totals, nor a current SAP PaidToDate backcast.

Days overdue uses due_date and cut-off: future due dates -> not_due; due on cut-off or 1-30 days past -> 0_30; 31-60 -> 31_60; 61-90 -> 61_90; >90 -> 90_plus. Missing/unproven due date -> unknown. No invoice-date substitution. Tests cover day 0,30,31,60,61,90,91 and future/missing boundaries.

Only positive proven open amounts enter known aging/customer subtotals. Any unknown invoice/source keeps the final outstanding and final overdue aggregate null with coverage notice. A known subset is never presented as a complete company total. Current canceled documents with uncertain historical state remain unknown coverage. Aging counts and click filters derive from the same indexed results.

Currency is explicit and native. The UI analyzes one currency at a time; it does not sum IDR/USD or invent a consolidation rate. ALL permitted sources retain source identity in rows/customer hashes; no cross-company allocation. Missing snapshots/analysis/code versions are listed as incomplete.

Working Capital may consume approved valid open rows but requires an explicit planned date, probability and matching weekly cut-off. Due date/outstanding alone never means expected cash next week. Receipt claims prevent already-received unapplied funds being forecast twice.

Due Soon is separate from overdue: positive proven open balances due from cut-off through cut-off+7 days are counted as known due-soon exposure. A future due date beyond that range is Not Yet Due. The invoice detail and overdue KPI show this distinction without treating it as expected cash.
