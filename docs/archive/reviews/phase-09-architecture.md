> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Phase09 — Working Capital implementation and data dictionary

Existing Laravel13/PHP8.5/MySQL8.4/Blade/local CSS/JS. Existing WC preview and canonical nine tabs retained. Explicit mode=operational, automatic in production, uses only scoped real local records. No SAP HTTP/business writes, authentication rebuild or matching/AR/AP engine change. Source contracts/positive malware scan in QA are explicit Testing doubles; scanned-PDF OCR tests from Phase05 still run genuinely on Windows.

## Normalization and relationships

Rather than duplicating all nine blueprint rollup tables, use five additive tables and existing immutable source records. Budget AR/AP/reserve and reason are encrypted signed workflow input; selected invoice plan is a distinct collection and indexed by immutable cash_plan_lines. Cutoff and actual are derived from signed statement/SAP/bank proofs and frozen in reports, not manually editable amount tables.

```mermaid
erDiagram
 companies ||--o{ cash_workflows : own_scope
 companies |o--o{ cash_workflows : funding_counterparty
 bank_accounts ||--o{ cash_workflows : scoped_bank
 sap_data_sources ||--o{ cash_workflows : namespace
 users ||--o{ cash_workflows : maker_reviewer_approver
 cash_workflows |o--o{ cash_workflows : revision_parent
 cash_workflows ||--o{ cash_plan_lines : selected_invoices
 reconciliation_snapshots ||--o{ cash_plan_lines : approved_AR_AP_review
 cash_workflows ||--o| cash_snapshots : independent_approval
 cash_snapshots ||--o{ cash_actual_classifications : immutable_versions
 bank_transactions ||--o{ cash_actual_classifications : canonical_once_per_version
 users ||--o{ cash_reports : captured_by
```

Migration000011, original13 preserved. Ten SQL guards: UPDATE/DELETE denied for snapshots, plan index, classification index, reports; workflow DELETE denied, input/namespace immutable and approved workflow UPDATE denied. Empty dedicated Testing down/up only; populated history retained, forward repair. Runtime CRUD-only, dedicated exact loopback migrator holds DDL separately. No fresh/reset/seed of local finance.

| Table | Keys, fields, constraints |
|---|---|
|cash_workflows|UUID PK; kind16 budget/classification/funding/funding_realized/funding_cancel; restrictive company/optional counterparty/bank/source/userFKs; environment16/companyDB128/currency3; week_start/cutoff dates, revision uint, nullable self revision_of_idFK; maker/reviewer/approver; status24, optimistic version uint; encrypted longtext payload, SHA256 content_hash/request_key; UTC timestamps(6); unique maker/request, bank/kind/week/revision; company/env/kind/week index|
|cash_snapshots|UUID PK, unique restrictive workflowFK; kind/company/peer/bank/source/namespace/currency/week/cutoff/revision/approver copied and bound to signed input; encrypted input+hash+result; content_hash64/UTC approved_at(6); company/env/kind/week index|
|cash_plan_lines|UUID PK, restrictive workflow/reconciliation-review/sourceFKs; ar/ap module2, invoice_key128, exact DEC20,4 amount, expected_date, probability0–100, priority16; unique workflow/module/invoice; source/module/invoice capacity index; compare every index row to signed payload before publication|
|cash_actual_classifications|UUID PK, restrictive cash snapshot/canonical bank transaction/company/sourceFKs; environment/companyDB/currency/category24/exact DEC20,4 amount; unique transaction+snapshot; signed revision parent allows correction without update/delete; report chooses one latest valid revision, never sums versions|
|cash_reports|UUID PK, creatorFK, environment/currency/cutoff/as_of/weeks, JSON member companyIDs including funding peers whose data used; encrypted exact payload/hash/requestkey/captured_atUTC6; unique creator/request; env/currency/cutoff index; SQL JSON subset restricts history to authorized companies|

Header models CashWorkflow/CashSnapshot/CashReport hide payload/requestkey from serialization. Immutable indexes use scoped QueryBuilder inside services. Signed namespace includes primary company/source/environment/CompanyDB/bank/currency and explicit target company/source/environment/CompanyDB/bank plus both master versions. IDs from HTML are normalized to integer before hashing/storing, so both funding legs use identical typed identities. Actor IDs are retained, not removed to clean QA.

## Calculation/evidence

Asia/Jakarta ISO Monday–Sunday; reports select Sunday cutoff, as_of<=today,1–13following weeks, one currency, permitted company/account scope. Up to100active accounts and100plan lines. No automatic FX or invented13-company coverage. Duplicate active bank→same source/GL mapping invalidates WC master so two accounts cannot reproduce one GL balance as group cash.

Cutoff VERIFIED: authentic approved original statement ending exactly cutoff, clean scan signed evidence/parse/correction/approval provenance, and current signed same-namespace SAP full historical GL closing equal bank closing. Current COA balance is never historical truth. Last earlier statement PROVISIONAL with separate last_known; explicit override permission and audit required for scenario inclusion. Missing/invalid never0. Full history unavailable under extraction bounds stays unknown; a configuration approval cannot supply the missing baseline.

Current covering SAP snapshot selected by signed sync sequence, avoiding tied timestamp ambiguity. Approved bank economics retained after resync only when original signed historical source plus latest current covering GL line remain exactly equal. No second allocation. Source/master changes or conflicting economics invalidate eligibility.

Budget values independent of selected invoice plans. AR/AP lines require an authentic approved independent reconciliation review, same source/cutoff/currency, known positive historical open; settled/unknown row rejected. Gross sums across latest approved bank/week revisions cannot exceed remaining invoice capacity; pending drafts reserve nothing, approve rechecks under company/source/account locks. Reforecast creates immutable new input/version referencing current approved parent; concurrent stale revision rejected. First approved baseline always BvA, latest approved revision forecast. AR probability integerpercent, weighted exact amount truncated downward to4decimals; AP100% gross. No binary float backend money. Chart pixel scaling only is numeric presentation.

Actual uses canonical transaction IDs across overlapping approved statements, seven-day source coverage, verified historical week closing, fully approved bank matching, and independent AR/AP/other classifications. Paired transfer proof excludes cash from AR/AP; fee/other net separate. Same-category duplicates rejected; reclassification needs new three-actor revision and signed old/new lineage. Future/current actual final null; partial known amounts and coverage separate. Closed complete empty statements can prove0. AR variance actual−baseline; AP variance baseline−actual, positive can mean delayed payment. Historical ending uses complete actual net, including fee/transfer; incomplete historical week makes subsequent roll-forward unknown. Current/future forecast uses approved selected plan, not actual subset added twice. Later opening derived from forecast is PROJECTED, not VERIFIED; unavailable opening stays MISSING, genuine preceding complete actual can be VERIFIED_CARRY.

Ending = eligible opening + weighted AR − AP + approved eligible funding in − out. Reserve explicit nullable; free cash ending−reserve; shortfall max(reserve−ending,0). Unknown operands propagate. Explicit provisional output remains a scenario, not verified group evidence. Group cash sums only complete selected-account/currency inputs; missing company prevents total, no fabricated13entities. Internal funding paired contributions cancel in group; one-company view shows its own side only when viewer also has peer rights. If counterpart access is missing/revoked for approved funding touching the selection, calculation explicitly fails CASH_FUNDING_SCOPE_INCOMPLETE; it never silently excludes the obligation as0 or decrypts/discloses inaccessible peer data. Historical transfer actuals are retained per bank and excluded from external AR/AP flows.

Funding proposals require both company rights, distinct same-currency/environment banks, and independently approved source/target budgets. Draft may record insufficient readiness; approval requires verified cutoffs, reserves and target shortfall. Conservative source capacity subtracts max reserve, AP plan payments through proposed week, and ALL approved unclosed outgoing proposals (including other cutoff versions); future AR is not funding capacity. Sender/receiver locks serialize claims. Proposal affects forecast only at its own cutoff/eligible expected date; expired or rebased proposal not silently carried as available cash. Explicit cancellation releases proposal capacity, no bank money. funding_realized links an already approved opposite paired transfer after proposal cutoff, exact partial amount, both proposal and transfer capacity rechecked across claims. Actual transfer at its genuine date and remaining proposal are distinct; no second bank allocation or AP settlement. Phase08 attribution stays independent.

## Workflow/security/audit/report

Maker submit → different reviewer → third approver. Permission routes/services/queries, active role/company view, can_approve on both funding peers; maker/reviewer current grants rechecked and locked on approval. Optimistic version and request idempotence hash; conflicting replay denied. Full audit chain before approval/report, authenticated individual source events while reading. AuditTrailService now uses current locking reads for latest event and chain under its existing serialized stream lock: an older outer MySQL REPEATABLE READ view cannot incorrectly disagree with the current locked head. Two-connection tests reproduced both the false verification and append refusal before fix; all signature/head/immutability negatives remain enforced. RawSQL clean flags, reviewer edits or forged hashes cannot become evidence. New field values link to immutable encrypted prior/current input; sanitized audit stores IDs/hash/version/status/changed field metadata, no credentials/PII/raw financial source.

Permissions: working_capital.view/plan/submit/review/approve/classify/override_provisional/request_funding/funding.approve/export. Staff prepare; supervisors review; Manager approves. Bank classification/realization additionally needs bank.match.view+bank.statement.view; selected invoice preparation/review needs AR/AP view. Admin config still no finance bypass. Catalogue extension adds only new permissions/grants to system roles without removing existing/custom grants or assigning users.

Report snapshot: exact members/source IDs/baseline/current/actual coverage/cutoff/as_of/captured_at/calculationWC09.1; immutable and separately authorized export. Historical approval never asserts live verification. CSV no-store, permission per member/peer, audited, spreadsheet formula injection guarded, null “Belum tersedia”. Sensitive report history filtered by JSON company subset. All mutations+audit+approval snapshot/index publication atomic. Failed publication rolls back. Native single-flight pending/disabled/error/success and partial GET nav; no invented async progress.

Bounded synchronous calculation, no new job/provider/framework. Up to100source statements/account,10ktransactions/account and50k/report,1000active plan versions/funding closures,100selector candidates; overlimit refused explicitly. SQL/UI pagination15mainrows/10history. Performance is measured on synthetic local records, not live SAP or production/P95 certification. Real endpoint/metadata/identity/bank-document/scanner/Gmail/UAT/deployment still external prerequisites.
