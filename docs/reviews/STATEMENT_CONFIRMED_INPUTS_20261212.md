# Confirmed PANIN PMI dates and DANAMON identity

Pre-code scope/ownership: new StatementAccountConfirmation service, optional checksum-bound identity confirmation in StatementValidation and its three call sites; focused tests and controlled local retry helper. Menus: Rekening Koran parsing/review, downstream signed bank evidence remains guarded. No matching engine, account master, source bytes, SAP, schema or financial approval changes.

Acceptance: PANIN PMI retry DMY using explicit user confirmation; DANAMON only the exact numeric leading-zero identity pair for this checksum/account/company/environment may be accepted after permission-checked signed confirmation. No generic zero stripping. Wrong source/account/company/checksum or tampered proof fails. Normal scan,13checks, submit permissions and separate financial approval retained. Repeat safe.

Rollback: reverse owned hunks/preimages only; preserve uploaded sources, signed history and already submitted documents. Do not delete audit events or manually downgrade approved snapshots. No phase advance.

## Implementation and actual result

User explicitly confirmed current PANIN PMI DD/MM/YYYY and DANAMON same full identity differing only by leading zero padding. New StatementAccountConfirmation validates admin.companies plus company bank.statement.upload, checks original authenticated clean source, numeric equality except zeros, rejects colliding active same-bank accounts, records HMAC-bound signed evidence (account/company/environment/bank/currency/master/source identity + source checksum). No generic normalization, plaintext account in audit, master edit or source rewrite. Historical validation without explicit checksum retains strict equality.

SourceChecksum is supplied to StatementValidation from StatementParsing, StatementEvidence and existing correction workflow. Shared review Blade explains supplemental confirmation. Existing 13 mandatory checks and normal parsing/auto-submit services are used. No schema or new endpoint; confirmation maintenance is CLI-only via exact local guarded helper.

Actual controlled execution: cooperative intake stop; verified worker+supervisor locks released; faros:intake:ensure restarted the single managed supervisor/worker. SAP, reconciliation and web services retained. Request helper idempotent. PANIN run0741975b-1999-4692-b9b4-26bbab93c279 completed8rows,13of13checks, parsing100/validation100, submitted. DANAMON run2aac0b4b-5723-4548-a127-84e589e17bc3 completed24rows,13of13checks, parsing100/validation100, submitted. Both approved_atNULL and approved snapshots0. All original upload checksums verified, original failed runs retained. DANAMON identity event26d57345-3734-43d5-8045-cb7934cbe4b0 authenticated; original master10digits remains.

Repeat request reused both completed runs: PANIN total2runs, DANAMON3(existingfailed+existingcompleted+newcompleted), no duplicate run or submit. Actual parse/date/identity/auto-submit audit events authenticated (verify.json). No SAP HTTP/write. MAYBANK unchanged: needs headers or verified official positional schema.

## Relationship and rollback

```mermaid
flowchart LR
  Statement --> Import[Original clean import + checksum]
  Statement --> Account[Unchanged encrypted BankAccount]
  Account --> Audit[Signed identity confirmation]
  Import --> Audit
  Audit --> Validation[13 required checks]
  Validation --> Submit[Automatic submit only]
  Submit --> Review[Separate review and financial approval]
```

Existing audit_events reused, no table/migration/data dictionary schema change. Confirmation stores only sanitized reason/entities/HMAC; complete identities stay encrypted or in private source. Revoke future acceptance by changing owned code only under follow-up; never delete audit history, original uploads or issued approvals. No financial approval issued by this task.

## Verification and limitations

Latest unique cases: 34PASS/133assertions, no failures. Covers signed confirmation/idempotency, wrong checksum/number/company/environment/master, no implicit normalization, admin denial, forged audit proof, collision, actual rendered confirmation note, automatic submit without approval; existing date-order guards and CSV/workflow regressions. Initial synthetic fixture errors (self-grant then missing upload role) retained; fixture corrected using independent admin and explicit actual roles. No production permissions changed. PHP lint PASS. Focused menus only; no unrelated sweep, business UAT status update or authenticated-browser screenshot claim.

Files: app/Services/Parsing/StatementAccountConfirmation.php(new), StatementValidation.php, StatementEvidence.php, StatementParsing.php, StatementWorkflow.php; resources/views/workspace/operations/statement-review.blade.php; tests/Feature/StatementAccountConfirmationTest.php; scripts/statement-confirmed-inputs.php; this review, manual, architecture and current/decision/handover notes. Paths relative faros-app unless scripts/docs. Owned preimages/evidence under docs/evidence/statement-confirmed-inputs/2026-12-12; shared Blade preimage reconstructed by reversing only the exact owned confirmation paragraph, preserving prior bank label. Roll back only owned deltas, never entire dirty files. Phase unchanged.
