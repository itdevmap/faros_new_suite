# Read-only explanation of large SMA Bank-to-GL differences

User requests detailed cause analysis of four account differences at 10 December2026. Scope: existing approved statement transactions and authenticated SAP mirror GL lines for SMA/source2/Production; same-date signed historical opening. No source sync, SAP HTTP, matching actions, approval, finance/config/schema/phase mutation. Owned: CLI-only diagnostic and analysis evidence/docs. Acceptance: distinguish proven arithmetic/source rows from hypotheses, trace large residual amounts by date and journal, explain cross-account offset without assuming transfers. Exploratory amount cancellation is diagnostic only and must not publish matches. Rollback: remove only new diagnostic/docs if needed, retain evidence and all financial history.


## Detailed findings (actual retained sources, 1–10 December2026)

Every account has zero opening-balance difference. Thus these closing differences originate in this period's movements, not a missing opening baseline. Ten December bank transactions show:

| Account | Residual bank transactions driving the closing difference | Difference |
|---|---|---:|
| BCA5454 | Receipt10Dec +150,000,000 with no same signed amount GL counterpart within selected period |+150,000,000|
| PANIN0421 | Receipt10Dec +150,000,000; other38/39 bank amounts can cancel GL amounts diagnostically |+150,000,000|
| JATIM7778 | Two10Dec outgoing150,000,000 and two outgoing2,500; other17bank/17GL amounts cancel |−300,005,000|
| BCA2133 | Bank10Dec incoming50,000,000 and outgoing50,000,000 offset; GL7Dec incoming/outgoing3,534,000 also offset, so gross difference46,466,000 each direction |0|

Total principal inflows150m+150m offset Jatim principal outflows300m; remaining group bank-minus-GL −5,000 equals the two2,500 bank outflows. Strong pattern of internal transfer from Jatim to BCA/Panin, but exact source/destination relationship is not proved by amounts/date alone. No automatic match, financial approval or journal classification inferred. Need actual payment/transfer references and SAP document evidence to establish that relationship.

### Why BCA gross differences look different from the150m residual

Bank incoming303,904,050.40 minus GL incoming163,984,415.40 =139,919,635. Bank outgoing255,796,774 minus GL outgoing265,877,139 =−10,080,365. Net difference139,919,635 − (−10,080,365)=150,000,000. There are grouping/splitting and offsetting records in addition to the150m bank receipt:

- Bank7Dec receipts4,834,291+2,489,558=7,323,849; GL JE136742 amount7,323,849.
- Bank8Dec receipts3,646,552+3,820,203=7,466,755; GL JE136833 amount7,466,755.
- Bank10Dec receipts1,661,722+1,661,722=3,323,444; GL JE137054 amount3,323,444.
- Bank8Dec outgoing5,925,956 equals GL JE136938 outgoing5,923,456 plus JE137085 outgoing2,500.
- Additional opposite GL amounts net to zero. These are diagnostic arithmetic groups, not verified document relationships or approved matching decisions.

### SAP evidence after bank cutoff

Authenticated signed original archive run00cf0f54-b0fd-45dd-91d0-b72f8c0e95b2 inspected without new SAP HTTP. The stored archive through12Dec shows no mapped-bank150m transfer postings after10Dec. Bank-related11Dec JE137131/137132 are +1,232,500/−1,232,500 on BCA5454 and net zero. Four extra12Dec journals137146–137149 touch none of these four mapped bank COAs. Therefore the known four new12Dec journals do not explain the150m/300m differences. This corrects any possible impression that merely including those four rows would settle these bank differences. It does not claim SAP has never changed after this archived extraction.

### Proven versus unresolved

Proven: exact period/account/source isolation; source bank rows/GL arithmetic; zero opening differences; residual amounts/date; group −5,000; absence of corresponding postcutoff bank entries in authenticated retained archive; four12Dec journals not relevant to mapped bank balances. Unresolved: whether missing bank-side flows have SAP journal/payment evidence on another COA/date/source or outside retained data, exact two transfer pairings, validity of bank transfer purpose, cause of50m BCA2133 pair. Amount/date coincidence does not certify a transaction.

Finance should locate the source transfer vouchers for Jatim10Dec two150m outflows and their recipient credits, verify account references, then verify corresponding SAP journal/payment and bank expense5,000 on correct bank COAs. If source posting is absent, source recording is the Finance team's responsibility through normal controls; FAROS never writes SAP. A new sync displays newly available source evidence but does not create missing journals. No recommendation to force balances, approve incomplete evidence, or treat group net as full reconciliation.

## Evidence / checks / handover

docs/evidence/bank-gl-difference-analysis/2026-12-12/analysis.json contains dates, amounts, bank transaction IDs, GL journal keys, aggregated daily/movement and diagnostics with only safe description tags (no partner names or original memos). postcutoff.json contains authenticated original archive analysis. arithmetic-checks.json:14 independent Decimal assertions PASS (four accounts × residual/gross/closing bridge + group total + postcutoff bank exclusion). These are analysis checks, not new application regression/UAT. Existing application code unchanged; no screenshots required for a numeric explanation. No schema/migration/approval/source config/worker/phase change, no new SAP requests or business writes. Files: two CLI analysis PHP helpers, report generator, this review/evidence and appended documentation. Retain existing bank/GL signed proof, user UAT and concurrent dirty work.
