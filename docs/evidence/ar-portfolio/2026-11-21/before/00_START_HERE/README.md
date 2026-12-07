<!-- AR_SOURCE_AUTOMATION_DELIVERED_20261121 -->
21 November 2026: user-authorized AR source automation delivered locally. Read docs/reviews/AR_SOURCE_AUTOMATION_DELIVERY_20261121.md, design and docs/guides/AR_SOURCE_AUTOMATION.md. AR now resolves native IP/CM/ARDP/JE/known-IR links automatically; fixes optional Poland-specific LinkDate and cross-control payment capacity; source/currency/customer/cut-off/cash/journal/duplicate guards retained. ArAutomation queues idempotent authorized cached-source analysis after compatible sync or missing/stale AR page; next AR source sync includes DownPayments, no full sync or row SAP request on page open. Source MATCHED needs no manual matching action; system WAITING_SOURCE is separate from business review. AP defaults, Bank unlimited/global policy/reference waiver, security/multi-company access and financial approvals unchanged.

Actual SMA Testing/source1/version3/snapshot fa3c6228-42d5-45a1-968b-478916f8c382/cut-off18Nov/IDR: new signed run0ec6aafc-0266-4f45-b9a8-3b7202a1a0c8 completed.926 invoices:530 MATCHED (Rp514535121.27),384 system WAITING_SOURCE,6 NEEDS_REVIEW,6 DISCREPANCY;858 native applications. Old925 unknown invoices reduced to396; final outstanding/aging still unknown where evidence is missing.1287 IP:593 matched/8partial/84unmatched/579system-wait/23review;602 residuals unknown. Native graph861 IP edges/2604 JE edges; actual2 CM scanned but no selected-invoice base link, no DP or exhaustive IR in old snapshot. Complex DP gross/net/tax not guessed. Additional live SAP probe timed out; no new source snapshot or successful DP read claimed.

Final frozen-code93 tests/717 assertions PASS (AR/AP/Bank link/Working Capital/SAP readonly/security), all9 native actual AR journeys HTTP200, automatic matched/detail/system-wait/payment tabs/pending refresh and desktop/mobile no page overflow verified. No business UAT or new15k/P95 claim.30 migrations/68tables unchanged; actual3cases/3snapshots/221Bank allocations/zero AR claims/settlements/tasks/cash plans, source/companies/security fingerprints unchanged; only1 new AR run/2213 result rows. All37 protected files including canonical UAT/30 migrations unchanged. Full local7762/Testing104152-event audit chains valid at final capture. Own browser logged out/closed, credentials not scripted; automatic review blocked temporary profile cleanup (blocked by policy). Idle worker16864 gracefully reloaded to local4464/512M; web/intake preserved, queues empty. Evidence/preimages/SHA/archives/patch under docs/evidence/ar-source-automation/2026-11-21. Rollback owned source only, preserve all signed/financial/audit history. External12-company/report configuration, historical/IR/DP proof and Gmail pending decisions remain; no repeat phase approval question needed. Do not rerun old delivery generators over these newer records.
<!-- /AR_SOURCE_AUTOMATION_DELIVERED_20261121 -->

<!-- MULTI_COMPANY_ACCESS_DELIVERED_20261120 -->
20 November 2026: user-authorized one-user/multiple-company editor delivered locally. Read docs/reviews/MULTI_COMPANY_ACCESS_DELIVERY_20261120.md and docs/guides/MULTI_COMPANY_ACCESS.md. Company Access now offers checkboxes and one atomic save for selected companies; unselected grants unchanged, view/approval/role permissions and self-escalation guard retained. Existing pivot/route/AccessControl reused, legacy single-company API preserved, active choices independent of inactive registry history. No migration (30/68), SAP operation or actual access/role/financial change. 19 focused tests/256assertions and16 native browser checks PASS, desktop/mobile no page overflow. Complete local7714/Testing104152 audit valid; actual security fingerprints/source/finance unchanged, own QA retired/processes stopped, canonical UAT and30 migration files unchanged. Runtime ownership: SecurityAdministration, AdministrationController, canonical pages/administration, scoped control CSS and new company-access partial. Legacy premium administration restored unchanged. Before hashes/preimages/diff/manifest under docs/evidence/multi-company-access/2026-11-20. Preserve earlier source blockers, Gmail decision and P95 limitation. Rollback owned source only after current hash check; no data reset. Explicit request authorizes implementation; no repeated phase approval needed.
<!-- /MULTI_COMPANY_ACCESS_DELIVERED_20261120 -->

<!-- PENDING_CONTINUATION_DELIVERED_20261120 -->
20 November 2026: authorized pending-work continuation delivered locally. Read docs/reviews/PENDING_CONTINUATION_DELIVERY_20261120.md and docs/guides/PENDING_CONTINUATION_20261120.md; evidence docs/evidence/pending-continuation/2026-11-20. MySQL8/3307 was already starting and preserved; intake2220/reconciliation13504/SAP26056 recovered, expected commands and scanner health verified, current jobs empty. Existing web8871/MySQL5.5/3306 retained. SAP metadata read-only probe succeeds; no business write, live financial action or Production deployment.

AR read optimization owns ArWorkspace.php, one focused test delta, and additive ar_doc_run_scan index migration. Both exact local/Testing schemas30 migrations/68 tables; Testing up/down/up retains rows, runtime DDL remains denied, existing guarded installer used without grant changes. Full per-request evidence/index/source/cut-off/permission checks retained; engine fingerprint/UI/templates/CSS unchanged. 31 unique focused tests/218 assertions PASS;2 of those rerun after index PASS/17 assertions. Final synthetic15k invoices/13 sources/10 independent HTTP users:60/60 success,13 checks pass,P95 2.384s (was4.045s),aggregate12.708s (was20.931s). P95<2s target remains unmet; no Production SLA or10-global-sessions claim. Actual desktop/mobile screenshots no page overflow, browser logged out, QA identities/grants retired and temporary servers stopped. Local7703/Testing104106-event audit chains valid at capture. Actual finance retained3cases/3snapshots/221Bank allocations/0AR claims/settlements/tasks/cash plans; canonical UAT and original migrations unchanged, Bank global automation/reference exception preserved.

Still open:925 invoice balances/1203 payment residuals need historical/IR/application-date evidence; drawn DP/complex contracts unverified; only SMA Testing actual source active,12-company configuration/business UAT not fabricated. Gmail remains waiting for configuration per user decision. User's autonomous Phase B authorization persists; no repeated gate approval needed. Preserve existing histories and newer delivery; rollback only owned delta/index after current-hash checks, never reset data or rerun historical generators.
<!-- /PENDING_CONTINUATION_DELIVERED_20261120 -->

<!-- AR_UI_ACTUAL_VERIFIED_20261119 -->
19 November 2026: follow-up actual-source AR verification succeeded with the alternative login explicitly supplied by the user. Read docs/reviews/AR_UI_ADMIN_VERIFICATION.md and docs/evidence/ar-ui-parity/2026-11-19/actual-admin/verification.json. SMA/source1/Testing/cut-off18Nov/IDR: nine AR journeys, discrepancy/unmatched filters, alternate invoice detail and unknown-evidence guard passed (13 read-only checks); four viewport screenshots have no page overflow,1672 geometry matches prior reference targets. Customer labels redacted for evidence only. Runtime code, finance/source/schema, roles/grants/passwords and canonical UAT unchanged;29 migrations/68 tables, complete actual audit valid, no actual finance actions/sync/reanalysis/SAP business writes. Own browser logged out and stopped; credentials not persisted. Earlier403 below remains historical for the earlier account; actual-source visual verification is now complete using the newly supplied account. Financial source incompleteness (925 unknown invoice balances/1203 unknown payment residuals),13-company/live business acceptance and other PhaseB limits remain. No new phase or repeated approval request. Do not rerun old delivery generators over newer documentation.
<!-- /AR_UI_ACTUAL_VERIFIED_20261119 -->

<!-- AR_UI_PARITY_DELIVERED_20261119 -->
19 November 2026: latest AR UI refinement delivered locally after user-authorized autonomous stages. Read docs/reviews/AR_UI_PARITY_DELIVERY.md and docs/guides/AR_UI_PARITY.md. At 1672x941 the manually defined reference panel rectangles coincide: KPI y124/h85, progress y217/h117, main y343/h398 with filter x262/w257, table x521/w755, detail x1285/w382; bottom y750/h177. Existing mint/sidebar/logo/lighthouse/skyline/fonts preserved; dynamic financial data/assets differ, no whole-image pixel identity claim. Nine journeys in compact menu; dashboard page size8, other journeys15; controls/three statuses remain protected. 30 unique focused backend tests/209 assertions PASS, final two render cases rerun PASS;53 native Chrome checks PASS at six viewports with synthetic Testing workflow. Actual supplied login succeeds but AR/SMA Testing returns403; actual-account AR visual verification BLOCKED, no role/grant/password change or bypass. Normal own browser session logged out; credentials never persisted. No schema/finance/SAP/policy/worker changes;29 migrations/68 tables, actual3cases/3snapshots/221Bank allocations/zero AR claims/settlements/tasks/cash plans retained;20 other delivered Phase B app business files and canonical UAT bytes unchanged. Local/Testing complete audit chains valid; owned QA identities/grants retired and processes stopped. No13-real-company/15k-load/business-UAT claim. Historical IR/DP/source coverage and Gmail pending remain as Phase B. Evidence docs/evidence/ar-ui-parity/2026-11-19, source-before/after ZIP/SHA and owned-source.patch. Do not rerun prior Phase B generators or restore stale archives over newer work. User approved execution; no repeated phase permission question.
<!-- /AR_UI_PARITY_DELIVERED_20261119 -->

<!-- AR_RECON_PHASE_B_DELIVERED_20261119 -->
Latest 19 November2026: user-approved Phase B AR implemented and enabled locally; one delivered Phase B, no Production/SAP business write. Read docs/faros-v2/ar-reconciliation/PHASE_B_DELIVERY.md and 15-test-results.md before further work. Nine journeys/signed analysis/guarded attribution/tasks/native premium UI delivered. 130 latest unique backend tests/1084 assertions and 35 native browser checks pass; real two-process capacity race passes. 29 migrations/68 tables (four additive AR sidecars), original28 migration and canonical UAT hashes unchanged. Actual source1 Testing/version3:926 invoices =1 MATCHED/919 NEEDS_REVIEW/6 DISCREPANCY,925 open balances unproven;1,203 payment residuals unproven. Preserve 3 existing cases/3 snapshots/221 Bank allocations/0 actual AR claims/settlements; Bank policy and temporary reference waiver unchanged (Bank only). Local flag true; owned worker 19504, web/SAP/intake retained. Full local/Testing audit valid, synthetic QA retired. Historical/IR, drawn DP/unsupported complex source contracts and13-real-company configuration/business acceptance remain external blockers; no 15k/native10-session load PASS. Gmail explicitly pending configuration. No new phase or repeated implementation approval request. Earlier Phase A STOP below is historical and satisfied by the written Phase B approval.
<!-- /AR_RECON_PHASE_B_DELIVERED_20261119 -->

<!-- AR_RECON_PHASE_A_20261119 -->
# AR Reconciliation V2 - Phase A audit/design complete, implementation awaiting scope approval

19 November 2026. Latest AR-specific user prompt explicitly requests documentation only and STOP until scope approval. This supersedes prior blanket phase authority for this new AR enhancement only. Read [AR audit](../docs/faros-v2/ar-reconciliation/01-existing-ar-audit.md) and [concrete implementation scope](../docs/faros-v2/ar-reconciliation/14-implementation-plan.md). Fifteen documents cover existing architecture, mapping, proposal/actual separation, Green Premium reference UI, four proposed additive sidecars, risks and 27 test groups. No runtime/schema/SAP/finance/policy/grant/worker changes; no new functional or visual PASS claimed. Fresh SELECT-only source1 Testing snapshot:926invoices,1287incoming payments,1source-evidenced settled/925unknown, all payment unapplied null; historical baseline and DP/payment contracts remain incomplete. One active actual company/source, not13live. Preserve existing Bank automation/reference exception/allocation and original histories. Source458files including28migrations/tests/UAT byte-identical. Existing7596audit events fully authenticated. No repeat Bank work or Production deployment. Resume PhaseB only after written AR scope approval.
<!-- /AR_RECON_PHASE_A_20261119 -->

<!-- BANK_SUMMARY_20261119 -->
Latest19November2026: operational Bank header has four requested status/difference cards. Authenticated exclusive counts ignore list status/search/page:221matched/38review/0unmatched,total259. Original net movement comparison Oct1-31 difference0; historical GL closing remains unknown, no invented trend/threshold. Cache daily sibling retains fresh source/row/code/rights/expiry proof and type separation.45unique backend tests/293assertions +21native browser checks pass by latest results. Actual3cases/221allocations/3snapshots, global autoapproval/reference exception, workers and canonical UAT unchanged; no schema/SAP business writes/Production. Read [delivery](../docs/reviews/BANK_SUMMARY_DELIVERY.md), manual, architecture and evidence; preserve concurrent allocation editor and financial history. Warm actual CLI0.918-1.745s, cold128MiB23.371s is separately documented; no production-load claim. Scope Bank Matching/Bank-to-GL and direct evidence/access/capacity/approval dependencies, no unrelated sweep. Latest UI change only, original autoapproval/ref authority stays active. Rollback only owned source delta after current hash check; user approval already authorized.
<!-- /BANK_SUMMARY_20261119 -->

<!-- BANK_REFERENCE_EXCEPTION_20261119 -->
Latest19November2026: temporary global bank-reference exception active by explicit user instruction, until disabled. Actual reference evidence stays unchanged; full pinned reference points/effective gate carry an honest exception label. All other constraints/uniqueness and original financial workflow remain required. Current SMA259: {"AMBIGUOUS": 30, "MATCHED": 221, "NEEDS_REVIEW": 8}; finance{"cases": 3, "allocations": 221, "approved_snapshots": 3}. Signed eventf6ce0283-f9b6-4189-a9ed-3cc068bc7a9d. 89unique backend tests/679assertions plus15native browser checks pass; full local/Testing audit valid. No migrations/role grants/SAP business writes/Production deployment; UAT unchanged. Read [delivery](../docs/reviews/BANK_REFERENCE_EXCEPTION_DELIVERY.md), manual/architecture and evidence before further changes. Preserve concurrent allocation editor changes; ownership/rollback only this scope. Restore strict references with authorized disable; pending linked stages stop, approved history retained. Prior strict-reference requirement is superseded only while signed exception enabled. No repeat approval request; user authorized autonomous implementation.
<!-- /BANK_REFERENCE_EXCEPTION_20261119 -->

<!-- BANK_LAYOUT_SCORE_20261119 -->
Latest19November2026: [Bank overlap fix and score explanation](../docs/reviews/BANK_LAYOUT_SCORE_DELIVERY.md). Read CURRENT_PHASE. Long text containment and Rincian skor delivered; original matching/approval/global directive retained.
<!-- /BANK_LAYOUT_SCORE_20261119 -->

<!-- BANK_WORKBENCH_20261119 -->
Latest19November2026: [Bank workbench and automatic approval](../docs/reviews/BANK_WORKBENCH_DELIVERY.md). Read CURRENT_PHASE first. User approved global/no-cap strict matching plus approval; actual unqualified rows stay review/unmatched. Existing rights/evidence/Production/SAP boundaries retained.
<!-- /BANK_WORKBENCH_20261119 -->

<!-- BANK_SWITCH_PERFORMANCE_20261119 -->
Latest correction19November2026: [Bank transaction switching delivery](../docs/reviews/BANK_SWITCH_PERFORMANCE_DELIVERY.md). Read CURRENT_PHASE before continuing; prior VPN evidence is historical for changed source. No new phase or Production approval.
<!-- /BANK_SWITCH_PERFORMANCE_20261119 -->

<!-- FAROS_V2_VPN_CURRENT -->
Latest19November2026: [VPN continuation delivery](../docs/faros-v2/VPN_CONTINUATION_DELIVERY.md). Read docs/CURRENT_PHASE.md. All-phase user approval remains effective; live technical progress does not certify historical balances, business UAT or Production.
<!-- /FAROS_V2_VPN_CURRENT -->

# Active UAT guide/checklist — 17 November 2026

User requests full end-to-end Testing guidance/checklist per menu and persistent recall via “checklist pengujian”, with parallel testing continuity. Documentation delivered, not execution/approval/new phase. Canonical `docs/testing/FAROS_UAT_CHECKLIST.json`, rendered `.md`, full guide `docs/guides/FAROS_UAT_END_TO_END.md`. Revision1:67functional cases BELUM_DIUJI;1separate UI01–06 visual acceptance LULUS. Existing technical82/491+browser13PASS are historical scoped evidence, not full UAT. No new backend/runtime/schema/role/finance/SAP changes or tests claimed. User super_user Testing mode remains enabled from previous delivery; CSV last recorded submitted259rows100/100, current user actions may have advanced it.

Follow IDs AW/AD/SP/RK/BK/AR/AP/WC/LP/DB/AK. Immediate CSV path RK-02→03→04→05; SAP snapshot needed for downstream bank/AR/AP/WC numbers. Integration readiness must be confirmed, not inferred from mockups/config. No true ClamAV EICARexit1 evidence (Defender limitation). Parallel sessions required for different source contexts; avoid shared document/state/scanner outages. Record explicit user results with provenance/time, incrementrevision, merge latest IDs only and regenerateMarkdown. Preserve unresolved GAGAL/TERTAHAN, provide their action next; never turn blanket visual acceptance into functional passes. AGENTS holds permanent recall/update instruction. Existing focused impacted-menu regression policy remains. No phase advance.

# Active update — Testing single-account workflow

Current super_user Testing mode enabled under explicit user authority. Read docs/CURRENT_PHASE.md and docs/reviews/TESTING_SINGLE_ACTOR_DELIVERY.md. Same account can manually review then approve Testing documents; original CSV remains submitted awaiting user test. General evidence/Production guards unchanged. Earlier different-account-only guidance is historical outside opt-in Testing exception.

# Active update — percentages and automatic Submit Review, 17 November 2026

Read docs/CURRENT_PHASE.md and docs/reviews/PARSE_PROGRESS_AUTO_SUBMIT_DELIVERY.md. Existing CSV259rows now100%parsing/100%validation and automatically submitted once; approval separate. No need to reupload/reparse/submit again. Standing AGENTS focused affected-menu testing applies; no unrelated phase/module authority. Earlier draft/manual-submit instructions are historical.

# Update aktif — CSV otomatis, 17 November 2026

Baca docs/CURRENT_PHASE.md dan docs/reviews/CSV_AUTO_MAPPING_DELIVERY.md. Import1cf8ae3b sudah completed259rows/draft, semua checks lulus; pengguna tinggal buka hasil. Instruksi lama mapping manual untuk file itu sudah terselesaikan. AGENTS memuat arahan permanen pengguna: focused changed/related-menu testing per request, tanpa sweep unrelated modules. Tidak membuka fase/modul/Production lain.

# Pembaruan aktif — 17 November 2026: scan runtime

Perbaikan quarantine/ClamAV/worker telah diimplementasikan dan diuji; baca docs/CURRENT_PHASE.md dan docs/reviews/INTAKE_SCAN_RUNTIME_DELIVERY.md (path root). Upload pengguna sudah clean; mapping kolom masih perlu dilakukan melalui Spreadsheet Mapping. EICAR nyata dibatasi Defender, bukan PASS. Tidak mengulang Phase1/UI/A-E atau membuka Production/fase baru. Source, audit, evidence, runtime guide dan handover tersedia untuk sesi berikut.

## Catatan sebelumnya — historis

# Status terkini  -  CR A-E implementation approved, 17 November 2026

User **"jalankan A-E"** memenuhi gate rancangan Report Center/RBAC. A-E selesai lokal:361tes/4103assertion PASS, browser64/0,30PNG; audit kedua schema valid. Detail dan batas evidence ada di delivery. Baca docs/CURRENT_PHASE.md  -  docs/reviews/REPORT_CENTER_RBAC_DELIVERY.md  -  docs/reviews/REPORT_CENTER_RBAC_CHANGED_FILES.md  -  docs/guides/USER_MANUAL_REPORT_CENTER_ROLES.md dan docs/HANDOVER_LOG.md (path root). Buka laporan melalui sidebar Laporan, bukan instruksi URL. Existing account/grants tidak otomatis ditambah, Admin konfigurasi bukan finance. Dua migrasi additive, total17 per local/Testing; tidak mengulang fase atau deploy Production. Shared Global Source/SAP/Bank GL/intake work dipertahankan dan ownership dipisah dalam evidence. Instruksi gate design-only di bawah historis dan telah disetujui pengguna.

## Catatan sebelumnya ? historis

# Status terbaru — Phase10 lokal selesai, 17 November 2026

Pengguna menerima Phase09 dan meminta tahap berikutnya; Phase10 Reports & Management selesai lokal, siap review. Hasil akhir306tes/3554assertion PASS,0skip; browser45/0 dan21screenshot,6preview diterima identik. Baca docs/CURRENT_PHASE.md, docs/reviews/PHASE_10_DELIVERY.md, docs/reviews/PHASE_10_CHANGED_FILES.md, docs/guides/USER_MANUAL_REPORTS.md dan docs/HANDOVER_LOG.md (path root). Dashboard operasional: http://127.0.0.1:8871/dashboard?mode=operational, membutuhkan laporan/underlying module/company rights; Admin konfigurasi tidak otomatis finance. Satu tabel tambahan,15migrasi di kedua schema; data/akun/riwayat dan perubahan SAP sesi lain dipertahankan. Tidak ada posting SAP atau klaim verifikasi live. Phase11/12 dan deployment menunggu instruksi tertulis. Catatan di bawah historis; jangan mengulang Phase1/UI/analisis yang diterima.

## Dokumen sebelumnya — historis

# Status terbaru — Phase09 lokal selesai, 17 November 2026

Permintaan pengguna “jalankan phase 09” telah diimplementasikan dan siap review. Bukti akhir277tes/3307assertion PASS; browser55/0 dengan28screenshot. Baca docs/CURRENT_PHASE.md, docs/reviews/PHASE_09_DELIVERY.md, docs/reviews/PHASE_09_CHANGED_FILES.md dan docs/HANDOVER_LOG.md (path relatif root). Working Capital operational tersedia tanpa mengganti backend atau menulis SAP. Kedua schema14migrasi; riwayat/preview/akun/perusahaan lokal dipertahankan. SAP Testing/Gmail/scanner/UAT nyata masih menunggu konfigurasi eksternal. Hanya Phase09 yang diotorisasi; Phase10+ / deployment produksi menunggu instruksi tertulis. Catatan lama di bawah bersifat historis. Jangan mengulang Phase1/UI yang diterima.

## Dokumen sebelumnya

# FAROS — mulai di sini

Status 17 November 2026: Phase1 telah selesai oleh pengguna. UI01–06 diterima pengguna; UI07–08 serta implementasi lokal Phase02–08 telah diselesaikan berurutan berdasarkan persetujuan tertulis. Baca [status aktif](../docs/CURRENT_PHASE.md), [laporan akhir](../docs/reviews/PHASE_02_08_FINAL_DELIVERY.md) dan [handover](../docs/HANDOVER_LOG.md). Catatan fase lama adalah sejarah, bukan larangan yang menggantikan otorisasi terbaru.

## Menjalankan aplikasi existing

Di root proyek PowerShell:

```powershell
powershell -ExecutionPolicy Bypass -File .\START_FAROS_APP.ps1
```

Buka http://127.0.0.1:8871. MySQL lokal port3307 harus aktif. Gunakan akun existing dan password Anda; tidak ada password default atau reset. ExecutionPolicy Bypass di atas berlaku untuk proses peluncur tersebut. Akun existing sudah menjadi configuration Admin, tanpa hak approval keuangan. Jangan membuat ulang akun atau menjalankan seed/fresh migration.

Laravel/PHP + MySQL riil berada di `faros-app/`, Blade/CSS/JS lokal. `START_FAROS.ps1` hanya demo statis sintetis yang terpisah. UI preview enam halaman tetap berlabel contoh di local/testing. Halaman operasional `/workspace/statements?mode=operational`, `/workspace/bank?mode=operational`, `/workspace/ar?mode=operational`, `/workspace/ap?mode=operational` memerlukan company/source/hak nyata. Database lokal tidak diisi fixture finansial.

## Melanjutkan pekerjaan

Baca AGENTS, CODEX_READ_FIRST, CURRENT_PHASE, DECISION_LOG, HANDOVER_LOG; lalu architecture dan manual modul. Daftar file perubahan, bukti tes, screenshot dan rollback ada pada laporan akhir. Jangan mengulang analisis UI01–06/Phase1. Buka fase baru hanya sesuai instruksi pengguna; Phase09+ dan deployment produksi belum diotorisasi.

SAP Testing belum tersedia. SAP adapter hanya membaca business objects; Login/Logout adalah pengecualian session API. Gmail OAuth, endpoint/CA/credential SAP, scanner dan UAT nyata belum dikonfigurasi/diverifikasi. Persetujuan FAROS tidak menulis ke SAP dan tidak menggantikan bukti eksternal. Akun database runtime hanya CRUD; migrasi memakai migrator terpisah yang dibatasi schema loopback. Jangan menghapus snapshot/audit yang sudah berisi data.

Tema seluruh aplikasi mint muda/forest-green sesuai UI_DESIGN_TOKENS. Referensi V3 di docs/ui-reference; assets/ui/08 dan09 tetap acuan budget. Working Capital operasional Budget Mingguan, Budget vs Actual, Rencana AR/AP, Forecast, Saldo Cut-off dan Funding Holding tetap Phase09+, berbeda dari atribusi bukti pembayaran Holding pada Phase08.
