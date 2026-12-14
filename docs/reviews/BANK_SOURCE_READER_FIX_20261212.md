# Perbaikan pembaca sumber Bank — 12 Desember 2026

## Scope, ownership, acceptance dan rollback sebelum coding

User meminta perbaikan pembacaan setelah diagnosis137Unmatched SMA Production. Scope utama: reader Bank terhadap snapshot tahunan, konsumsi pada display/candidate/draft dan pencarian kandidat Production yang terpisah dari approval. Dependensi langsung: SAP snapshot/coverage, canonical statement, worker dan Bank-to-GL. Tidak membuka fase atau sweep AR/AP/WC.

Ownership awal: SnapshotEvidence.php, SmartBankMatching.php, BankWorkspaceProjection.php, BankReconciliation.php, satu pemanggilan Bank pada ReconciliationWorkflow.php; UI Matching/controller hanya bila diperlukan untuk aksi analisis Production; test baru, helper runtime, guide dan evidence task. Local currency source2 hanya dikonfigurasi setelah konfirmasi pengguna; seluruh dirty files existing dipertahankan. Preimage runtime disimpan sebelum edit. Tidak ada migrasi/kolom/relasi baru;33migrasi existing Ran.

Acceptance: seluruh row sumber tetap diverifikasi hash/namespace/digest/signed publication/coverage/freshness meskipun hanya jurnal rekening terpilih yang dipertahankan; batas memori dan scan tetap berlaku, bukan dinaikkan. Snapshot nyata SMA2026 dapat dibaca di Bank dengan bukti ukuran/waktu. Kandidat Production diperbolehkan hanya dengan current permission/source/revision, tanpa autoapproval atau bypass aktor independen. Negative: tamper pada jurnal yang tidak dipakai tetap ditolak; salah company/source/environment/cutoff, oversized retained projection, unknown currency, duplicate/capacity/approval tetap aman. Tidak ada postingSAP atau perubahan financial finalized.

Rollback: reverse hanya owned hunks/preimages setelah cek perubahan terbaru; jangan restore whole shared file atau reset populated database/cache/history. Pertahankan setiap matching result/reservation/audit yang dibuat melalui workflow. Worker yang dipulihkan memakai managed singleton existing; tidak reset antrean atau force-unlock. Bila configuration currency berubah, rollback hanya key milik task dengan mempertimbangkan data analisis yang sudah dibuat.

Relasi tetap: SAP source → completed sync → signed immutable snapshot/rows → authenticated Bank account projection → display/candidate/draft → independent review/approval → finalized allocation. Proyeksi terfilter bukan bukti completeness ledger seluruh perusahaan.

## Hasil

Implementasi lokal dan analisis aktual SMA Production selesai. Hasil: **137/137transaksi dianalisis,113kandidat exact provisional,12multiple candidates,12hard-constraint review**, tanpa alokasi final atau approval baru. Verifikasi137state/result dan2.341candidate hash/membership/audit berhasil;113reservation ACTIVE semuanya provisional dan belum diklaim case.

| Rekening internal SMA Production | Transaksi | Exact provisional | Multiple candidates | Hard-constraint review |
|---|---:|---:|---:|---:|
| akun3 |109|93|8|8|
| akun4 |7|5|0|2|
| akun5 |21|15|4|2|
| Total |137|113|12|12|

Run completed: `ed971dd3-dbfe-4a2c-820b-6a89d020ee57` (109), `d86a44d3-9a42-4776-bcdf-b51bb4e92be6` (7), `7ba1429b-16df-485d-9ccc-9c3d00ab7585` (21). Snapshot tetap `3841020c-a775-4abe-8b85-5a780a12f9fe`, source2/company1/Production/SMA/version4, cutoff10Desember2026. Tidak ada refresh SAP, penggantian snapshot, perubahan kredensial atau posting SAP.

## Perubahan pembaca dan alur

`SnapshotEvidence::readBank` memverifikasi seluruh snapshot memakai hash setiap raw row, namespace, urutan canonical digest dan signed publication/coverage/freshness seperti sebelumnya. Setelah row masuk hash, jurnal yang terbukti tidak berisi GL rekening terpilih tidak ditahan dalam array. Jurnal terkait mempertahankan semua sibling lines dan seluruh dokumen pendukung tetap disimpan. Bentuk jurnal yang tidak dapat diidentifikasi dipertahankan untuk validasi original, bukan disembunyikan. Metadata proyeksi mengikat account/GL dan retained bytes; rekening dibaca ulang sebelum mengembalikan hasil untuk menolak remap/currency/version yang berubah.

Batas16MiB retained financial projection, pemeriksaan memori proses, batch, raw largest row dan50.000baris scan Bank tetap berlaku. Headroom decoder pada iterasi kini menggunakan largest row keluarga objek saat ini; invoice besar yang sudah diproses tidak lagi menahan headroom yang sama ketika memproses jurnal/payment kecil. Full-row/initial largest guards tetap ada; tidak menaikkan memory budget atau melewatkan audit.

Caller Bank memakai reader baru pada workspace projection/display, matching worker, draft preparation, comparison, transfer proof dan satu pembacaan Bank dalam ReconciliationWorkflow. `readFinancial` umum AR/AP tidak diganti menjadi proyeksi Bank. Cache existing otomatis berubah karena key mengikat hash reader/engine dan konfigurasi local currency.

`SmartBankMatching::request` mengizinkan analisis Production yang aktif dengan switch booleantrue, same company/source/environment/CompanyDB/cutoff, current create permission, source/account locks, idempotence dan pending guards. Lock execution menguji ulang switch sebelum bekerja. Ini tidak memanggil `BankMatchingAutomation::request`, tidak membuat signed autoapproval directive baru, dan tidak melonggarkan `TestingWorkflowAccess`/ReconciliationWorkflow independence.

Workbench menampilkan **Analisis Kandidat SAP**, **Perbarui Status**, progress/error tersanitasi dan penjelasan analisis terpisah dari approval bila automation tidak tersedia. Native POST memakai routeexisting, CSRF/source revision dan pending state; tombol disabled saat queued/running. Label transaksi UNMATCHED tanpa hasil menjadi **Belum dianalisis**, tanpa mengubah arti matching_status yang tersimpan.

Pengguna secara eksplisit mengonfirmasi local currency SMA Production adalah IDR. `.env` hanya menambah mappingkey2=IDR dan mempertahankan key1; tidak mengasumsikan currency dari COA atau menyalin antar environment. `source.local_currency_configured` audit terikat source2/Production/SMA, autentik, ID `edbcfdd8-0e09-43d0-b6b3-6026cb4b3eb9`. Tidak ada secret dalam evidence atau argumen.

Worker rekonsiliasi existing dipulihkan melalui managed singleton `faros:reconciliation:work --env=local`, PHP512MiB, proses hidden. Sebelum startup,25pending job diinspeksi:20display warm (Testing dan SMA Production) serta5publication source2, tanpa autoapproval Testing publication tersembunyi. Tiga candidate run memakai antrean bank_matching existing dan request key deterministik khusus task. Tidak reset/retry/delete queue atau mematikan worker lain. Worker tetap aktif setelah delivery; tidak ada supervisor OS baru.

```mermaid
flowchart LR
  S[Seluruh signed SAP snapshot] --> H[Autentikasi setiap row dan full digest]
  H --> B[Jurnal lengkap GL rekening terpilih dan dokumen pendukung]
  B --> D[Display dan kandidat dengan guard original]
  D --> R[113 proposal dan reservation sementara]
  R --> W[Review dan approval independen oleh pengguna]
  W --> F[Alokasi final melalui workflow original]
```

Tidak ada tabel, kolom, FK, migration atau data dictionary yang berubah. Relasi fisik existing tetap seperti scope; snapshot bisnis/audit immutable dipertahankan.

## Bukti runtime dan pelestarian

Seluruh empat rekening SMA Production berhasil readBank dan engine lines pada PHP128MiB. Actual same snapshot/1Januari–12Desember:

| Akun | Retained projection bytes | Jurnal dipertahankan | GL lines sampai10Desember | Cold seconds |
|---|---:|---:|---:|---:|
|3|14.367.722|3.188|3.186|28,828|
|4|11.871.757|46|46|27,874|
|5|12.021.354|249|251|30,375|
|6|12.413.114|696|696|30,970|

Ini menggantikan kegagalan proyeksi30.834.583bytes terhadap16.777.216bytes; source raw34.268record tetap diverifikasi. Akun6 belum mempunyai canonical statement approved; keberhasilan GL read tidak menciptakan mutasi bank untuk akun itu. Snapshot tahunan tetap tidak membuktikan opening balance historis sebelum periode.

Sebelum/sesudah: finance counts dan fingerprint bank_allocations/reconciliation_snapshots/user_company_access/user_roles/role_permissions/sap_data_sources/bank_accounts identik.396canonical bank,223final allocations,5cases/5final snapshots,10SAP snapshots/18sync runs tetap. Hanya proposal/result/candidate/state/reservation dan ordinary matching audit yang dihasilkan melalui engine original. Testing matched223/ambiguous28/review8 tidak digunakan sebagai hasil Production.

Evidence utama di `docs/evidence/bank-source-reader-fix/2026-12-12/`: reader-final.json (empat akun PHP128M), runtime-before.json, request.json, worker-start.json, runtime-verified-final.json, currency-change.json dan currency-audit.json. Pemeriksaan metadata/config tidak mengeluarkan payload dokumen atau nomor rekening lengkap.

## Pengujian dan screenshot

Suite final terfokus **47tests/278assertions PASS**,5menit55,793detik, PHP512MiB/peak126MiB. Bukti tests-final.xml/txt; bukan business UAT. Tes baru mencakup skala60.000baris jurnal unrelated, full digest/tamper pada row yang dibuang, retained budget, cross-source dan missing currency; Production idempotence/candidates tanpa finalisasi, disabled/malformed switch, disable-after-enqueue dan maker tidak boleh mereview sendiri. Existing suites yang dipilih mencakup snapshot integrity, ambiguity, revocation, stale/remap, bank/GL capacity, duplicate counting, currency/cutoff, automatic stage authority, scoped endpoints dan Bank-to-GL/display cache. Hasil final tidak dijumlahkan dengan run awal yang overlap. Lint PHP reader/engine/workflow dan helpers PASS.

Browser akhir **12/12PASS**: login native, source selection, label belum dianalisis, candidate action, autoapproval off, read GET tanpa finance mutation, native submit completed2/2, tanpa alokasi/case baru, desktop/mobile termasuk area tombol analisis tanpa overflow dan tanpa JavaScript exception. Fixture berada di databaseTesting yang dijaga TestDatabaseGuard, fake SAP/scanner hanya dalam fixture CLI, web QA isolated menggunakan queue sync untuk aksi kandidat. Ini bukan pembuktian worker asynchronous Production dari browser; worker Production diperiksa terpisah pada137transaksi aktual. Semua QA actors/source/company retired, own browser/server stopped. Browser final membaca counter exceptionCDP yang sebenarnya, bukan hanya callback tambahan; run11check sebelumnya menjadi checkpoint, tidak dijumlahkan.

Screenshot desktop-before.png, desktop-after.png, mobile-after.png dan mobile-analysis.png di evidence/browser. Desktop dan mobile termasuk area aksi analisis telah dilihat; semuanya berlabel skenario sintetisTesting. Tidak ada screenshot customer/vendor nyata. Browser memakai akun QA/password ephemeral, tidak membaca password akun pengguna.

Percobaan awal dipertahankan, bukan dihitung sebagai PASS: (1) fixture60krow membutuhkan PHP512MiB pada generator SAPfake, sehingga attempt128MiB gagal SAP_MEMORY_BUDGET; final worker-like512fixture PASS; (2) fixtureProduction awal belum diaktifkan, lalu signed statement bertanda Testing-only benar-benar ditolak; fixture contract Production diperbaiki hanya di isolated Testing tanpa mengubah validationguard; (3) dua runner awal overlap menyebabkan checksum fixture storage berubah, dan scoped count yang semula global diperbaiki. Runner related milik task dihentikan, final dijalankan serial; (4) browserattempt1 tidak mempunyai variabel REQUESTS pada helperCDP; attempt2 menemukan native requestSubmit tanpa submitter ditolak pending-handler karena tombol belum memiliki type=submit. Tambahan tipe tombol memperbaiki jalur keyboard/programmatic, browser final PASS. Tidak melemahkan negative assertions atau engine gates.

## Changed files, panduan, batasan dan rollback

Runtime7: `SnapshotEvidence.php`, `BankReconciliation.php`, `BankWorkspaceProjection.php`, `SmartBankMatching.php`, `BankMatchingWorkbench.php`, satu call `ReconciliationWorkflow.php`, `bank-workbench.blade.php`. Test baru2: BankScopedSourceReadTest.php dan BankProductionCandidateReadTest.php. Helper task: bank-source-reader-check.php, bank-source-reader-workflow.php, bank-source-reader-browser.py. `.env` ignored hanya mapping source2; panduan baru [BANK_SOURCE_READER_AND_CANDIDATES.md](../guides/BANK_SOURCE_READER_AND_CANDIDATES.md). Shared BankMatchingController preimage direkam tetapi file tidak diubah. Preimage/owned patch/manifest ada di evidence.

Pengguna refresh Ctrl+F5, pilih SMA Production → Bank → Matching, pilih rekening/cutoff.113kandidat siap direview;24sisanya tetap perlu bukti/pemilihan manusia. Cold verification masih sekitar30detik, bukan SLA; async display memakai worker/cache existing. Full-company AR/AP annual reader dan historical GL opening tidak dinyatakan selesai oleh proyeksi Bank ini. Tidak ada Production deployment/closing/businessUAT certification atau perubahan canonical UAT.

Worker milik task dimuat ulang secara cooperative setelah antrean kosong agar memuat guard final (PID4600→9232); log/provenance pada worker-reloaded.json. Worker final sehat, worker SAP/intake asli dipertahankan. Final delivery mempunyai manifest hash dan signed engineering audit terpisah; audit tersebut bukan financial approval.

Rollback hanya owned deltas dari preimage/context patch, pertahankan source signed snapshot,137hasil/candidate/audit dan113reservation. Jangan menghapus reservation untuk membuat kapasitas seolah bebas; gunakan workflow dismiss/release yang berwenang bila dibutuhkan. Jangan memulihkan whole shared files atau menghapus populated history. Reversal currency hanya key2 setelah menilai dependensi proposal yang sudah terikat sumber. Managed worker dapat dihentikan hanya saat idle melalui runtime existing bila rollback memerlukannya; worker SAP/intake lainnya dipertahankan. Tidak membuka fase baru atau meminta approval berulang untuk perbaikan yang sudah diotorisasi.
