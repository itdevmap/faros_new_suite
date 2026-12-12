> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# PHASE 0 — USER ANALYSIS CHECKLIST

- [ ] Approve visual style: blue FAROS identity with Odoo-style interaction patterns
- [ ] Approve grouped navigation and tab structure; no redundant routes
- [ ] Approve 7 local UI references in `assets/ui/`
- [ ] Approve distinct Bank, AR, AP workflow and snapshot status semantics
- [ ] Approve email+manual ingestion, PDF text/OCR, CSV/XLSX mapping paths
- [ ] Approve weekly Working Capital and cutoff-proof policy
- [ ] Approve SAP source definition, CompanyDB selectable, business read-only
- [ ] Approve human-readable table naming & ERD responsibility
- [ ] Approve RACI / RBAC / SoD access matrix
- [ ] Approve 150 scenario coverage plan, synthetic isolation
- [ ] Approve phased implementation and audit trail documentation at each gate

On approval, set `docs/CURRENT_PHASE.md` to Phase 01 and add signed ADR/hand-over note. Do not auto-approve.

## Additional review points — revision V0.2
- [ ] Semua menu UI memakai hijau muda konsisten, tidak lagi primary/sidebar biru.
- [ ] Working Capital tampil Budget Mingguan dan Budget vs Actual (bukan hanya planning AR/AP).
- [ ] Budget AR/AP, rencana AR/AP dan actual dipisah dalam data maupun UI.
- [ ] Week 46 contoh actual historis; W47+ actual not available, bukan Rp0.
- [ ] Cut-off verified/provisional/missing per perusahaan dan rekening.
- [ ] Draft Holding funding belum menambah saldo bank/proyeksi approved.
- [ ] ERD dan Phase 09 mendokumentasikan budget version, approval, actual evidence, variance dan funding.
- [ ] Green screenshots 08/09 terbaca dan preview Working Capital berfungsi.
