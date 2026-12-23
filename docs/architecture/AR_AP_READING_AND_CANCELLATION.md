# AR/AP source reading and cancellation — 13 December 2026 request

Maintenance of existing modules; no business phase or schema change. Source remains company + sap_data_source + environment + company_db + snapshot + currency + cutoff bound. Thirty-five existing migrations; immutable source/result guards unchanged.

```mermaid
flowchart LR
  Raw[Immutable SAP snapshot: all raw rows authenticated] --> Projection[Compact AR/AP document projection]
  Projection --> Header[Source header: native amount, due, document and cancellation status]
  Projection --> Partition[Relevant control / partner / native identity partition]
  Partition --> Analysis[Read-only analysis: isolate invalid payment evidence to related invoices]
  Analysis --> Signed[New signed immutable analysis rows]
  Header --> Signed
  Projection --> Native[Native extraction-time invoice balance and aging]
  Native --> Signed
  Signed --> UI[AR/AP list, details, review, outstanding, aging, Dashboard]
  Raw --> Strict[Original strict financial prepare: capacity / duplicate / overapplication still rejected]
  Signed --> Guard[Proposal: cancelled and conflicting invoices rejected]
```

Edited 
`FinancialEvidenceProjection.documentRow` executes only after complete raw row hash verification. Invoice item base lines and unused journal narrative text are omitted from module retention. Every related journal sibling and monetary/identity field, credit base link, payment allocation/discount/date/instalment field, native invoice amount/paid/due/cancellation and advance fields remain available. Full financial and Bank projections retain their existing contracts. No new trusted source cache. Normal16MiB projected-byte, per-control document/line, worker memory and timeout guards stay in force. `DocumentEvidenceScope.controlObjects` keeps control, partner and explicit native identity journals, including wrong-account or malformed journals needed for negative checks. Unrelated control populations no longer consume the selected control's limits. Native transaction enum spellings follow SAP's documented `ttARCredItnote`, `ttDownPayment`, `ttPurchaseDownPayment`.

`DocumentSettlement.previewVerified(..., isolatePaymentConflicts:false)` remains strict by default. AR/AP analysis explicitly opts into isolation. Invalid duplicate/capacity payment evidence is removed from all its linked applications; every affected target records the reason and exact retained source capacity. Cross-payment invoice overapplication remains unknown/conflicting. Unaffected invoices continue through the existing exact decimal calculation. No tolerance, amount coercion or remainder release is introduced. Both proposal services reject `DISCREPANCY` and cancelled invoice targets; ranking cannot grant eligibility to them. Matching source attribution is separate from approval and SAP Internal Reconciliation.

`DocumentSourceFacts` reads authenticated extraction-time header fields independently of historical settlement. `Cancelled=tYES`, `CancelStatus=csYes` and `csCancellation` are excluded; unknown/inconsistent flags stay conservative. A cancellation document is separately identified as `CANCELLATION_DOCUMENT` while indexed SAP status remains `CANCELED`. Excluded records remain visible, have matching status `EXCLUDED`, no applications/candidates/source graph and no available payment cash. They do not inflate review/unmatched/progress denominators. Native portfolio exclusion is zero at extraction; cancellation effects at an earlier cutoff remain unknown. Historical totals therefore cannot become a proven zero simply because matching excluded current cancellations.

The shared AR/AP native portfolio reads a closed exactly paid drawn invoice as zero independently of gross settlement. An open drawn invoice is readable only under the new exact single-instalment native contract: active cancellation flags, native currency fields, one explicitly numbered instalment with matching signed native total, and consistent paid amount if exposed on that instalment. Its residual is native DocTotal − PaidToDate; no advance, credit or payment is subtracted again. A negative drawn invoice proves zero only when closed, native total equals native paid exactly, and the single instalment binds that signed total. Open negative, malformed, missing, conflicting, overpaid or unsupported multiple-instalment drawn contracts remain unverified. Aging still checks due dates and instalment consistency independently. These contracts never reconstruct gross exposure or historical applications.

Existing table relationships are unchanged. Optional signed result payload additions:

| Field | Meaning |
|---|---|
| source_header | Extraction-time basis, nullable exact native total/due date, native amount basis, document/cancellation status |
| reading_conflicts | Payment application/control/native capacity, invoice/control journal totals or overapplication evidence; technical IDs and money only |
| matching_status=EXCLUDED | Current cancelled/cancellation record displayed without matching processing; never Matched or final approval |
| portfolio.balance_evidence | Existing closed-zero or new exact single-instalment/signed-closed native residual contract; not historical settlement evidence |
| summary.active_documents / counts.EXCLUDED | Active matching denominator and separate excluded count |

Audit coverage retains source publication, analysis queued/started/completed, immutable row/manifest HMAC, existing workspace views/proposals and sanitized rejection events. Engineering delivery evidence is separate. Customer names, credentials and raw provider payloads are not included in diagnostic artifacts.

Primary SAP references: [cancellation enumeration](https://help.sap.com/doc/089315d8d0f8475a9fc84fb919b501a3/10.0/en-US/SDKHelp/SAPbobsCOM~Enumerations~CancelStatusEnum_EN.html), [transaction enumeration](https://help.sap.com/doc/089315d8d0f8475a9fc84fb919b501a3/10.0/en-US/SDKhelp/SAPbobsCOM~Enumerations~TransTypesEnum_EN.html), [down payment process, including negative invoice totals](https://help.sap.com/docs/sap_business_one/68a2e87fb29941b5bf959a184d9c6727/4520cad7a04f4c61e10000000a1553f6.html), [AP invoice native balance and applied amount](https://help.sap.com/docs/SAP_BUSINESS_ONE/68a2e87fb29941b5bf959a184d9c6727/44fc3ba3270541aae10000000a114a6b.html?locale=en-US). These support field interpretation; technical checks do not certify a live SAP report or business UAT.
