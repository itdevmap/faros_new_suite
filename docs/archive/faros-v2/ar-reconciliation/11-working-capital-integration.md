> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../../README.md) untuk kondisi implementasi terkini.

# AR input to weekly cash planning

Phase B implementation record - 19 November 2026.

Existing CashEvidence.invoice is reused: it requires an approved AR reconciliation snapshot, exact source/company/environment/currency/cut-off, authenticated source and a positive known current open amount. AR display status or due date alone cannot provide approved cash input.

The only new eligibility guard authenticates every AR allocation claim for the source/invoice/currency, including released rows, and rejects active UNAPPLIED_PROPOSAL amounts as a prospective receipt. Those funds have already arrived; presenting them again would double count future cash. SOURCE_ATTRIBUTION of existing SAP applications does not add settlement a second time. Unsigned release/mode changes cannot hide claims.

The AR planning link normalizes to the previous weekly Sunday (or preserves an existing Sunday). The UI explains that an approved AR review must use the same weekly cut-off. It does not silently prefill an invalid midweek cut-off. Planned receipt date, probability, allocation capacity and independent plan approval remain the existing Working Capital workflow.

Budget Mingguan, Budget vs Actual, Rencana AR/AP, Forecast and Funding Holding remain distinct. Forecast formulas, budget approvals, actual bank cash and funding logic are unchanged. WorkingCapitalIntegrityPhase09 regression and new claim-tampering negatives provide focused evidence. Historical unknown/open totals cannot become a forecast by rendering this new dashboard.
