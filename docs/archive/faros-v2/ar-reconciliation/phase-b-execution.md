> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../../README.md) untuk kondisi implementasi terkini.

# Phase B — approved execution record - implemented locally

Authority: user **“lanjutkan phase B”**, 19 November 2026, approves the concrete scope in document14. The prior audit-only gate is satisfied. One active phase, B1–B7 are implementation increments, not requests for repeated approval. No Production deployment or SAP business write.

Ownership before coding: new AR services/controller/job/models/views/CSS/tests and one additive migration; minimal explicit hunks in FinancialEvidenceProjection, DocumentSettlement (only verified mapping/correctness), ReconciliationWorkflow (AR proposal kind/claim guards), WorkspaceController/FinancialPage/config/faros/routes/global source registry. Bank allocation/automation/reference exception, AP rules, WC arithmetic and all original finance/audit/UAT history are preserved. Shared files require fresh hashes before editing.

Acceptance: nine AR journeys and faithful reference composition using scoped real evidence; separated SAP/matching/workflow states; exact source/payment/credit balances, unknown preserved for unverified historical/DP contracts; deterministic candidate/group evidence and guarded many-to-many FAROS proposals; signed tasks/notes/private evidence/approval/revisions; SQL pagination/filter/sort/search; authorized Bank traces and WC planning links; targeted security/business/race/regression and visual evidence. Full completion never claimed for blocked external evidence/configuration. User authorization includes implementing all increments autonomously.

Rollback: feature disable/new job dispatch off; restore only owned source deltas after hash check. Existing AR source-review route and snapshot readers remain compatible. Additive populated data, signed claims/tasks/audit and approved history retained; release claims only by authenticated lifecycle, no deletion/reset. New migrations tested first in guarded Testing, local migration only after relevant checks. No SAP rollback exists because FAROS does not post.

Baseline and evidence: `evidence/phase-b/`; the Phase A evidence/manifests remain historical and are not regenerated. Capture source/doc hashes and archive before any runtime edit. Focused impact scope: AR plus directly related AP/shared settlement, SAP source/projection, Bank attribution, approval/permissions/audit, WC invoice eligibility and reports. No unrelated full application sweep.

Implementation increments B1-B7 delivered locally under the existing written approval. Read PHASE_B_DELIVERY.md and 15-test-results.md for final evidence and external acceptance limits. No next phase, Production deployment or business-UAT completion is implied.
