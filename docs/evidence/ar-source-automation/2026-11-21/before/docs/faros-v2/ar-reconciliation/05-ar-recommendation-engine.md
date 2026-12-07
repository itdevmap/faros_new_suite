# Recommendation scores and safe proposals

Phase B implementation record - 19 November 2026.

The displayed score is the sum of deterministic rule points, not a statistical probability and not approval authority. AR does not inherit the temporary Bank reference waiver.

| Component | Maximum | Points |
|---|---:|---|
| Same CardCode | 25 | 25 after same-customer candidate filtering |
| Actual SAP payment-to-invoice relationship | 25 | 25 only for established source application; otherwise 0 |
| Exact normalized nonempty invoice reference | 20 | 20 if a payment reference equals an invoice reference; otherwise 0 |
| Available/source applied amount | 20 | 20 exact target; 10 positive partial amount <= target; otherwise 0 |
| Date | 10 | Actual valid source application 10; unlinked candidate within 7 days of due date gets floor(10*(8-distance)/8); outside/missing 0 |

Example: same customer 25 + actual relationship 25 + no exact reference 0 + exact amount 20 + valid source date 10 = 80/100. Missing reference is visible. A score of 100 cannot override cancellation, unknown capacity, stale source, ambiguous/truncated search, held exception or missing approval permission.

Candidates are same BP and currency; actual linked payments are prioritized before a 200-payment pool limit. Display is bounded to 20 recommendations. Truncation is shown and disables automatic source acceptance. Multiple actual source payments summing to the invoice total form one group (up to 10 parts): group score is recomputed as 80 from its own rules, never the sum of payment scores. Source-group allocations preserve each original edge.

Credit memo evidence is shown separately as already counted source application, with no incoming cash capacity or accept action. DownPayment remains an explicit evidence exception until its source contract is proven. No heuristic creates SAP settlement, and ambiguous/unlinked funds require investigation and review.

See ArRecommendations.php and its executed unit fixtures for exact boundary behavior. The private search uses keyed hashes; raw customer/reference text is not placed in URLs or audit messages.

A bounded investigative group also considers all 2-10 available same-customer unapplied payments when their sum exactly equals a known open balance. This is not an exhaustive subset search. Each payment amount is preserved; overpayment proposals are capped to invoice open balance. These candidates are never eligible for automatic source matching: the separate Simpan Usulan & Review action creates a FAROS proposal only. Two or more possible investigative candidates force NEEDS_REVIEW with AR_CANDIDATES_AMBIGUOUS while keeping the known source open amount unchanged. An independent approval cannot turn them into SAP applications.
