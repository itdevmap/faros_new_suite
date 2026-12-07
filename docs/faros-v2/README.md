<!-- FAROS_V2_VPN_CURRENT -->
Current19November2026: [delivery](VPN_CONTINUATION_DELIVERY.md). Earlier evidence and manifests below are historical; VPN/SAP readiness and implementation have advanced.
<!-- /FAROS_V2_VPN_CURRENT -->

<!-- V2_CURRENT -->
# FAROS V2 - hasil implementasi lokal

Mulai dari [DELIVERY_V2.md](DELIVERY_V2.md), [panduan pengguna](USER_GUIDE_V2.md), [ERD/data dictionary](IMPLEMENTED_DATA_MODEL.md) dan [galeri screenshot](evidence/phase-b/screenshots.html). Seluruh fase telah diotorisasi pengguna dan dikerjakan; acceptance SAP live/business UAT tetap sebagian. Catatan PHASE A di bawah adalah arsip sebelum persetujuan tersebut.
<!-- /V2_CURRENT -->

# FAROS V2 — PHASE A audit and design

**Update18November2026: seluruh B1–B8 disetujui pengguna dan sedang dijalankan berurutan.** Lihat [rencana implementasi aktif](PHASE_B_PLAN.md) dan `docs/CURRENT_PHASE.md`. Catatan menunggu persetujuan di bawah adalah hasil PHASE A sebelum persetujuan terbaru, bukan permintaan approval ulang.

Tanggal18November2026 WIB. **Audit/rancangan selesai; implementasi PHASE B menunggu persetujuan scope.** Tidak ada perubahan runtime atau data keuangan. [Hasil verifikasi](17-test-execution-report.md) membedakan pemeriksaan baru, histori, gap dan hal belum diuji.

Keputusan pengguna: SMA Testing; exact auto-match menunggu review/approval;±7hari; statement harian/bulanan untuk semua rekening; approval individual/batch; sekitar15.000transaksi/bulan dan10pengguna bersamaan. [Provenance lengkap](00-user-decisions.md).

Mulai dari [01 ringkasan audit](01-existing-system-audit.md), [16 scope implementasi](16-implementation-scope.md), lalu [18 panduan review/rollback](18-rollback-and-deployment.md). Rekomendasi gate berikut: review **B1 inventaris CSV**, bukan langsung seluruh schema/fitur V2.

| No | Dokumen |
|---|---|
|01|[Existing system audit](01-existing-system-audit.md)|
|02|[Dependency impact matrix](02-dependency-impact-matrix.md)|
|03|[Multi-company bank architecture / ERD / dictionary](03-multi-company-bank-architecture.md)|
|04|[CSV import completeness](04-csv-import-completeness.md)|
|05|[SAP data source mapping](05-sap-data-source-mapping.md)|
|06|[Smart matching engine](06-smart-matching-engine.md)|
|07|[SAP recommendation engine](07-sap-recommendation-engine.md)|
|08|[Bank / AR / AP workflow](08-bank-ar-ap-workflow.md)|
|09|[Green Premium UI specification](09-green-premium-ui-specification.md)|
|10|[Navigation and page mapping / Command Center](10-navigation-and-page-mapping.md)|
|11|[Role / approval / audit matrix](11-role-approval-matrix.md)|
|12|[Snapshot / cut-off design](12-snapshot-cutoff-design.md)|
|13|[Working Capital integration](13-working-capital-integration.md)|
|14|[Performance benchmark plan](14-performance-benchmark-plan.md)|
|15|[Regression test plan](15-regression-test-plan.md)|
|16|[Implementation scope for approval](16-implementation-scope.md)|
|17|[Execution report and evidence](17-test-execution-report.md)|
|18|[Rollback / deployment / reviewer guide](18-rollback-and-deployment.md)|

[Execution plan/ownership](PHASE_A_PLAN.md), [original master prompt](evidence/master-prompt-original.txt), [visual reference index](evidence/visual-reference.html), [machine-readable verification](evidence/verification-summary.json), [file hashes](evidence/deliverable-files.json).

Principal gaps: row-level inventory/counters when auto parsing fails, durable current status for every approved transaction, payment/JE economic graph and provisional reservations, account coverage/assigned exceptions/batch orchestration. Source-specific DP/credit/composite history remains blocked pending verified evidence. Current configured companies/accounts and existing screenshot/catalogue results do not establish13-company/60-account V2 acceptance.
