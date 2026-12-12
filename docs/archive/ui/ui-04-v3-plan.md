> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# UI-04 AR V3 — plan before coding

Latest user “sudah ok lanjutkan proses berikutnya” accepts UI-03 and authorizes only next V3 item, UI-04 AR/image04. Business Phase2/7 and UI-05 AP remain gated. Existing Laravel/Blade/local CSS/JS, auth and routes retained.

## Audit / scope

AR is an authenticated generic shell with five allowlisted tabs; no financial tables, payment allocation engine, source permissions, credit memo snapshots or approval services. Original private fixture has five invoice rows and one illustrative75m incoming candidate for PT ABC; invoice dates exist but due dates do not. One Settled row still has32m outstanding: flag conflict, never silently turn it to zero or treat it as eligible. Preserve original fixture/adapter. Add private clearly synthetic due-date metadata for local aging, not SAP data. Aggregate Dashboard8.42b is not the five-row subset; show row-subset totals, known aging and unclassified conflict separately. Unapplied actual unknown; browser remaining20m is only scenario.

## Ownership

Existing: WorkspaceController minimal AR view dispatch after original module/tab guards; dashboard-v3 layout AR branch; premium.js AR-only module mount; two existing presentation asset-scope tests; CURRENT/DECISION/HANDOVER/index/matrix docs. New: ArPreview presentation adapter, private ar-preview metadata JSON, premium/ar view/partials only if necessary, ar-v3.css/js, ArV3Test, UI-04 browser helper, plan/manual/comparison/evidence. Approved Dashboard/Statements/Bank view/CSS/JS, routes/config/auth/migrations/old adapters/fixtures/references/evidence stay unchanged. Session backup and before SHA inventory in evidence/ui-04-v3/2026-11-16/session.json. Git metadata/tool unavailable.

## Acceptance

1. Four KPI/five tabs/three-column invoice-payment-insight composition at1672×941; reuse accepted268 sidebar/56 topbar. Capture before/first/final, compare reference and fix observed differences. Validate1600/1440/1024/390 and protected page screenshots.
2. Existing Invoice/Incoming Payment/Credit Memo/Alokasi/Aging & AR-to-GL keys retained. Search/customer/status/aging/date-cutoff filters, local pagination, selection and empty context work without stale payment from another partner. Credit memo/GL unavailable, not zero. No bank matched→AR settled inference.
3. Source amounts/statuses preserved. Synthetic due dates and illustrative source dates clearly labeled, aging based on local cutoff ≤fixture snapshot. Future invoice/payment excluded from eligible allocation; invalid/future cutoff explicit. Conflict Settled+32m displayed and excluded from allocatable records, unclassified aging retained. Current+overdue+unclassified reconciles to row subset.
4.75m candidate supports multiple same-customer invoices, partial55m/remaining20m, add/remove and integer IDR checks. Reject blank/negative/fractional/unsafe/over-invoice/over-payment, duplicate, wrong customer/company/source/currency and after-cutoff documents. Zero remaining changes no source status. Scenario arithmetic is presentation, not business engine UAT.
5. Explicit browser-only draft/idempotence/storage errors; review/approve/SAP evidence/import disabled. Existing GET loading/skeleton/single-flight/error/retry/success, debounced local search busy, accessible labels/focus/empty/errors. No finance persistence/services/SAP requests.
6. Guarded PHPUnit/browser regression, cleanup and exact evidence; twelve mapping/manual/state/data/permissions/deliverables, file list, relationship diagram, no migration/ERD impact, rollback and handover. Stop for UI-04 review before UI-05.

## Rollback / audit

Restore only owned existing files from scoped backup; remove only new UI-04 sources after verifying resolved absolute workspace paths. Retain prior accepted work/evidence. No migration reset or DB/SAP rollback. Private metadata + original fixture → local/testing presentation adapter → existing auth+active GET → V3 AR → browser scenario only. QA runs own guarded testing account/port/processes, cleans only owned records; user8871/MySQL untouched. Work audit uses hashes/docs/results/screens, not fictional financial audit history.
