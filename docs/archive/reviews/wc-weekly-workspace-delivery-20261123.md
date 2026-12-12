> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# FAROS Working Capital & Budget Mingguan — delivery lokal

23 November 2026 WIB. Implementasi master prompt pada aplikasi Laravel/PHP/MySQL existing, business Phase09. Tahapan internal0–6 telah dikerjakan; tidak membuka Phase10 atau Production. **96 kasus backend unik / 1099 assertions dan 30 pemeriksaan browser final lulus**. Ini verifikasi teknis Testing, bukan business UAT atau klaim semua perusahaan telah tersambung SAP live.

## A. Audit dan source paths

Audit dimulai dengan AGENTS/start/read-first/current/decision/handover, architecture/budget design, token mint, assets08/09 dan seluruh referensi UI. Semua sembilan nama file wajib tersedia dan dibaca. Peta scope/reuse/acceptance/rollback ditulis sebelum coding: [implementation-map](../working-capital/implementation-map.md). Inventory/checksum/dimensi acuan dan preimages shared files ada di `docs/evidence/wc-weekly-workspace/2026-11-22/` (folder memakai tanggal UTC saat pekerjaan dimulai; delivery WIB23November).

Existing: `faros-app/routes/web.php`; `app/Http/Controllers/WorkingCapitalController.php`; `resources/views/workspace/pages/working-capital.blade.php`; vanilla ES modules/Blade/CSS/SVG existing; `CashWorkflowService`, `CashEvidence`, `CashConsolidation`, `CashReportService`, `ArReceiptPlanning`; native `Reconciliation/ArAnalysis`, `ApAnalysis`, `ArPortfolioView`; RBAC `AccessControl`, `ApprovalPolicy`, `TestingWorkflowAccess`; global source middleware/model scopes. Tidak ada framework frontend pengganti.

Sebelum: tab operasional terutama memakai kontrak legacy budget/forecast/cutoff Minggu, AR selection lama full amount, belum ada AP checklist dan non-AP expense workspace yang menyatu, serta funding langsung dua perusahaan. Sesudah: tujuh body tab operasional baru pada halaman existing; Ringkasan accepted dan Laporan legacy dipertahankan dengan tambahan agregat/output native.

## B. Reuse arsitektur dan integritas

Empat payload kinds pada `cash_workflows`/`cash_snapshots` existing: **weekly_plan, cutoff_plan, holding_leg, weekly_actual**. Namespace company/account/source/environment/CompanyDB/currency/cutoff/week, encrypted inputs, HMAC, actor/approval policy, optimistic version, request idempotency dan revision parent tetap dipakai. Approved input/snapshot immutable; perubahan budget menghasilkan draft revision dan approval ulang. Revisi funding yang belum terpakai mengganti satu effective leg; dependensi distribusi/actual memblokir perubahan yang merusak pool.

Native AR/AP diambil dari mirror dan analisis signed terbaru, dengan server pagination/filter, manual checkbox, partial/date/probability/priority/PIC/notes. Nominal utuh tetap sumber forecast; weighted AR ditampilkan terpisah. Expense UUID dengan kategori/payee/PIC/notes dan deklarasi non-AP mempunyai CRUD draft; referensi AP tidak dapat diselundupkan menjadi expense tambahan. Kapasitas invoice memperhitungkan komitmen lintas rekening/minggu serta workflow legacy yang relevan; draft kecil tidak membebaskan komitmen approved.

Saldo cut-off memakai approved statement/prefix yang dapat dibuktikan, bukan jumlah seluruh mutasi atau status approval semata. Candidate tanggal lama terpisah. Cutoff plan mempunyai draft/submit/review/approve history; approval administratifnya tidak menggantikan bukti bank. Opening budget tetap harus lolos proof statement. Reserve kosong bukan nol. Angka uang DECIMAL/BCMath4; float hanya untuk koordinat chart dan bukan rumus nominal.

Funding A perusahaan surplus→holding dan B holding→penerima mempunyai pool/tanggal/currency/both-company authorization, per-account/company capacity, reserve/AP/non-AP/actual overrun, versi sumber dan approval. AR estimasi bukan kas pasti. Mekanisme wajib dipilih; capital contribution memerlukan policy reference, tidak diberikan otomatis. Transfer internal cash-neutral dalam konsolidasi.

Actual memakai approved frozen budget, canonical matched bank cash, relasi invoice/payment asli atau paired transfer. Atribusi actual direview/approved terpisah; kas tidak dapat dialokasikan dua kali. Unfulfilled/overrun, unmatched dan timing (termasuk selisih hari dalam minggu) terlihat. Actual final/accuracy baru tersedia setelah minggu berakhir, statement7hari lengkap, semua mutasi teratribusi dan closing bank/GL terbukti sama. Tidak ada penyelesaian invoice SAP karena user membuat rencana/atribusi.

[Diagram hubungan dan data dictionary payload](../working-capital/data-contract.md). Tabel lama tidak diubah.

## C. File dan migration impact

**Tidak ada migration baru**, drop/rename/reset/reseed atau perubahan struktur keuangan;33migration existing tetap Ran. [Daftar lengkap file](../working-capital/changed-files.md), `source-files.json`, `owned-source.patch`, preimages dan SHA manifest memuat ownership/rollback. Git executable/repository tidak tersedia, sehingga tidak mengklaim git diff/commit; contextual owned diff disediakan.

Tambahan utama: `WeeklyWorkspaceController`; `WeeklyInvoiceCatalog`, `WeeklyPlanning`, `WeeklyFunding`, `WeeklyActualLink`, `WeeklyActual`, `WeeklyOverview`, `WeeklyScopeReport`; config `weekly_workspace.php`; scoped `weekly-workspace.css/js`; Blade `weekly-workspace` dan partials `weekly/*`; `WeeklyWorkspaceTest`; scripts QA, guide/dictionary/visual/handover. Perubahan shared terbatas pada dispatch/routes, new-kind approval aliases, WC GET source scope, AR/legacy budget reservation guards, accepted Ringkasan read adapter, module mount dan preview nullable fix.

GET WC dapat membaca authorized multi-company di environment tersimpan tanpa mengganti session. Semua POST/source revision/role/company/model-scope guards existing tetap berlaku. Entri dan transition proposal funding langsung lama ditutup dengan arahan dua leg; service, histori approved, closing dan laporan lama tidak dihapus. Tiga test legacy disesuaikan secara eksplisit pada URL/entry contract baru, dengan business/security assertions tetap dipertahankan. Matching, statement parser/scanner, AR/AP reconciliation, authentication, SAP sync/credentials dan role grants nyata tidak diubah.

## D. Pengujian dan evidence

Ringkasan final deduplicated (exact class/method, latest outcome) berada di `tests-summary.json`: **96/96 PASS,1099assertions**. Source run: `related-regression.xml`, repaired legacy HTTP case pada `weekly-final.xml`, `weekly-release.xml`, `weekly-comments-final.xml`, `scale-release.xml`, `native-funding-actual-release.xml`. File gagal lebih awal tetap disimpan; tidak dijumlahkan sebagai pass tambahan.

| Use case | Hasil |
|---|---|
| Native AR/AP partial, refresh/pagination, no SAP request, source family/currency guards | PASS |
| Invoice capacity, duplicate selection, forbidden AP expense, missing reserve/completeness | PASS |
| Expense durable revision/edit/remove; withdrawn draft; optimistic conflict | PASS |
| Cut-off valid/partial/missing, repeat-safe HTTP submit dan accessible review | PASS |
| Maker/SPV/Manager, old policy thresholds, role revocation, source revision/environment guards, escaped encrypted rejection comments | PASS |
| Holding A/B, pool/timing/over-allocation, dependent budget revision, effective funding revision, cash-neutral group | PASS |
| Native AR/AP actual relationship, non-AP overrun, outside/intra-week timing, double allocation | PASS |
| Native funding actual paired cash: source−300000 + holding300000=0; original bank allocations unchanged | PASS |
| Complete week statement+bank/GL+actual produces final variance/accuracy; missing evidence stays partial | PASS |
| Dynamic13companies/61accounts/6banklabels, valid+partial+missing, nullable totals and scope exclusions | PASS, **isolated synthetic masters/evidence** |
| Per-version CSV/print, scope CSV missing baselines, permissions, frozen source/provenance | PASS |
| Existing accepted consolidation, preview, AR proposal, legacy funding/history/report/integrity and policy matrix | PASS, focused suites only |
| Normal-login native UI, AR/AP/expense persistence, invalid-row block/correction, SPA remount, funding/cutoff submit and no double submission | PASS |
| Desktop1672×941, exact mobile390×844, tablet1024×768, no JS exception | PASS;30browser checks |

Initial baseline was transitional and had3preview nullable failures; final8existing UI fixture tests pass. A first full-week fixture was correctly rejected by `WEEKLY_SOURCE_AFTER_PLAN_WINDOW`; its capture clock was corrected, the guard retained. A retired funding endpoint initially authorized without company and returned403; company-scoped authorization was fixed and that exact legacy case rerun PASS. Visual tablet overflow and a weak mobile overflow predicate were repaired/retested; final strict mobile assertion checks390px before/after table scroll. No unrelated full application sweep.

PHP lint is recorded in `lint.json`. `actual-runtime.json` is a **CLI read-only** preparation audit of retained SMA data, not authenticated browser/SAP certification or an HTTP/P95 SLA. AR250 preparation approximately1.4s, AP45 approximately0.4s on that run; source count/fixture scale does not prove60fullypopulated live accounts meet a production SLA.

## E. Screenshot dan perbandingan

[Per-tab screenshot, paired reference dan perbedaan tersisa](../working-capital/visual-verification.md). [Budget actual](../../ui-reference/verification/budget-mingguan-actual.png), [reference comparison](../../ui-reference/verification/budget-mingguan-comparison.png), [mobile AR](../../ui-reference/verification/rencana-ar-mobile-actual.png), [tablet funding](../../ui-reference/verification/funding-holding-tablet-actual.png).

Seluruh9tab mempunyai PNG aktual pada `docs/ui-reference/verification/<nama-tab>-actual.png`. Sidebar268px/global toolbar existing dipertahankan; beberapa referensi tanpa sidebar atau sidebar lebih sempit. Extra source/date/currency/policy fields, data dan tinggi tabel berbeda. Header/cards/tabs/panel/green/radius/shadow/table/form/stepper/chart diiterasi; tidak mengklaim pixel-perfect. Ringkasan hanya memiliki referensi layout lama, Laporan tidak memiliki final reference.

## F. Data completeness, keamanan dan kendala nyata

Retained SMA/source1/Testing: rekening••5454 memiliki bukti31Oktober Rp64.154.337,38; rekening••2133 belum memiliki statement. Native catalog tersedia250AR/45AP. Scope nyata memiliki konfigurasi perusahaan existing, bukan otomatis13perusahaan/60rekening dari ilustrasi. Belum ada weekly plan nyata yang dibuat oleh pekerjaan ini. Untuk minggu berikutnya perlu statement sesuai cut-off aktual; saldo Oktober tidak dianggap valid untuk22November.

**Holding nyata belum dikonfigurasi**. `FAROS_HOLDING_COMPANY_IDS` tetap kosong; tidak menebak perusahaan, rekening atau klasifikasi legal. Test config berlaku hanya pada DB Testing terisolasi. Mata uang dipisahkan; FX conversion tidak disediakan. Approved actual attribution tidak mempunyai reversal editor; funding yang sudah dipakai distribusi/actual tidak dapat diedit langsung. Laporan legacy tetap bertumpu kontrak lama dan tidak dicampur diam-diam ke baseline native. Expense declaration/review tidak menggantikan pemeriksaan semantik Finance atas bill yang diketik manual.

Snapshot/approval plan tidak sama dengan validitas external evidence atau transfer yang sudah dilakukan. Prototype/UI/technical tests tidak mengubah status UAT canonical. Fingerprint16tabel finance/security lokal diperiksa terhadap baseline read akhir fase; audit read/delivery boleh bertambah. Ini bukan klaim baseline database immutable dari sebelum seluruh coding. Lihat `local-before.json`, `local-after.json`, `actual-runtime.json` dan engineering `audit-receipt.json`.

## G. Konfirmasi no SAP write-back dan audit

Tidak ada create/update/delete dokumen SAP, HANA DML, bank transfer, migration atau financial approval nyata. UI membaca mirror existing; fixture transport memakai Testing fake yang tidak mengakses SAP nyata. Tidak ada password/token yang diminta atau dicetak. Web8871 serta worker existing dipertahankan; proses browser/server QA sendiri dihentikan dan user/company/source QA dinonaktifkan setelah pengujian. Signed fixture histories tidak dihapus.

Audit coverage: cash.created, policy binding, cash.transitioned, encrypted/authenticated comments, snapshot_completed, workspace view, exports, configured Testing exception, fixture retirement dan engineering delivery. Source manifest/checksums/contextual diff dan receipt disimpan dalam evidence. Receipt engineering bukan penerimaan bisnis atau approval keuangan.

## H. Langkah operasional yang menunggu input nyata

1. Ctrl+F5, buka Working Capital & Budget Mingguan. Untuk write lintas perusahaan, pilih dan **Terapkan Global** semua sumber Testing.
2. Lengkapi statement approved pada cut-off minggu yang benar, termasuk rekening••2133 dan perusahaan/rekening lain yang benar-benar ada; gunakan source/account/company grants yang sah. Jangan mengganti missing dengan nol atau fixture.
3. Finance/Admin menetapkan ID holding dan rekening/currency yang benar melalui konfigurasi aman, berikut kebijakan mekanisme/approval yang berlaku. Tidak ada default bank/account dari gambar.
4. Jalankan UAT bisnis memakai [panduan operasional](../guides/working-capital-weekly-workspace.md); hasil hanya dimasukkan ke checklist canonical apabila benar-benar dilaporkan/diuji. Phase10/Production tetap memerlukan instruksi berikutnya.

Tidak perlu mengulang audit/UI01–06, rebuild Laravel, migrasi ulang atau menyalakan worker tambahan untuk fitur planning HTTP ini. Rollback hanya owned hunks setelah cek SHA, dengan read compatibility bagi histori native dan tanpa reset/delete data.
