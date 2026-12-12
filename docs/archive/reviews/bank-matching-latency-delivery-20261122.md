> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Matching loading correction — 22 November 2026

Perbaikan aktif pada aplikasi local, sesuai permintaan pengguna mempercepat Rekonsiliasi Bank → Matching. Tidak membuka fase/modul baru, melakukan source refresh, matching run baru, approval aktual atau SAP business write. Scope meliputi halaman Matching, katalog Multiple Allocation, bukti sumber, kapasitas dan dependency audit yang terbukti terkait. Perubahan Bank-to-GL yang dikerjakan secara paralel dipertahankan; jangan memulihkan shared controller/summary/engine secara menyeluruh.

## Root cause dan hasil

1. **Deadlock audit versus worker keuangan.** InnoDB membuktikan pembacaan halaman memegang audit_streams X dan menunggu users S untuk FK audit, sedangkan financial owner memegang users X dan menunggu audit_streams X. Tiga percobaan awal controller gagal SQLSTATE40001/1213; percobaan yang terukur menunggu10,213 detik. Pengambilan shared lock FK actor/company kini mendahului stream lock. Signature/head/retry/atomicity tidak dikurangi. Uji dua proses independen membuktikan financial owner dapat append/commit sementara view audit menunggu actor, lalu view audit selesai tanpa deadlock.
2. **Pembacaan tampilan mengunci bukti kebijakan immutable.** Workbench dan summary masing-masing mengambil5 FOR UPDATE reads. Verifikasi bukti historis kini nonlocking; current(true)/assertCurrent tetap mengambil stream/current-event lock pada jalur keuangan. Pengukuran standalone sebelum/sesudah: workbench0,8854→0,2963 detik, summary4,3594→1,1356 detik; sampel diagnostic, bukan benchmark SLA.
3. **Cold cache dibangun sinkron di request halaman.** Setelah deadlock diperbaiki, cold build masih menahan halaman36,65 detik. Query halaman pertama memilih PRIMARY dan membaca snapshot lama; dua query awal menghabiskan~5,7/5,9 detik. Satu composite read index dan hint yang hanya aktif jika index tersedia memperbaiki range; query5baris terukur0,0058/0,0032 detik. Scan metadata ukuran terenkripsi kini satu grouped SUM/MAX tanpa mengurangi seluruh batas memori/hash/namespace/coverage/freshness.
4. **Payload alokasi dibuka berulang.** Bukti snapshot terenkripsi sebelumnya dibaca ulang untuk setiap alokasi. Lookup authenticated dalam satu pemanggilan batch menghilangkan decrypt/scan berulang; pemeriksaan case/audit/hash/nominal/source/currency tetap berlaku. URL drill-through AR/AP hanya dibuat untuk15baris visible setelah pagination.
5. **Pemeriksaan lengkap tetap membutuhkan waktu.** Setelah query diperbaiki, cold verification masih~18–19 detik pada snapshot aktual. Memindahkannya ke unique display job pada worker existing membuat halaman dan daftar mutasi tersedia lebih dahulu. Ringkasan/katalog menunjukkan pending yang jujur, polling terbatas dan source-revision guard; hasil muncul otomatis setelah siap. Tidak ada nominal buatan atau penyimpanan alokasi sebelum bukti tersedia.

## Pengukuran dan batas klaim

Profil actual local SMA Testing/source1/snapshot a34a0cf2-8453-4c0a-b5e9-405a15e29026/cutoff18November, controller + Blade di CLI dengan actor existing yang diotorisasi. **Ini bukan pengukuran HTTP browser SMA atau sertifikasi Production/P95.**

| Kondisi | Hasil |
| --- | --- |
| Awal | Tiga percobaan controller gagal deadlock; satu10,213detik |
| Cold synchronous setelah perbaikan lock, sebelum nonblocking |36,65detik; history profile tetap disimpan |
| Final cold Matching |2,006–2,296detik, tiga sampel; daftar visible,0raw snapshot payload query, difference pending |
| Final pending katalog |0,820–0,977detik, HTTP202; tidak memalsukan daftar/nominal |
| Final warm Matching |1,716–2,287detik, tiga sampel; difference tersedia,0raw payload query |
| Final warm katalog |1,632–1,680detik, HTTP200/15rows |
| Worker aktual |Persiapan sumber lengkap18detik, DONE; tidak menahan web request |

Browser native Testing sintetis:25pemeriksaan lulus. Cold navigation tercatat10,797detik ketika suite fixture Bank-to-GL milik pekerjaan paralel memakai schema Testing yang sama; ini dicatat apa adanya, bukan diklaim memenuhi target<2detik. Pengujian browser membuktikan halaman tampil sebelum worker, pending/disabled saat worker berhenti, tepat satu unique job untuk permintaan berulang, pembaruan summary/dokumen tanpa reload, alokasi presisi, error/retry, empat viewport dan double submit hanya satu POST. Fixture menyimpan1draft/2atribusi/0alokasi final; tidak ada approval SMA aktual. Semua actor/company/grant QA milik browser retired dan proses milik QA dihentikan.

## File yang berubah

Runtime existing: AuditTrailService; BankReferenceException; BankReconciliation read helpers; SnapshotEvidence scan; BankWorkspaceProjection; BankWorkspaceSummary; BankReconciliationController; routes/web.php; config/v2.php; bank-summary Blade; operations-v3.js; bank-multiple-allocation.js.

Tambahan: WarmBankWorkspaceProjection job, bank-summary-refresh.js, satu migration index, BankMatchingReadLatencyTest, BankAsyncDisplayTest, AuditAppendLockOrderTest, serta helper profiling/diagnostic/index/reload/browser/package milik task. Daftar tepat25file source/test/helper, SHA sebelum/sesudah, ZIP dan diff ada pada [manifest](../../evidence/bank-matching-latency/2026-11-22/source-after.json) dan [source diff](../../evidence/bank-matching-latency/2026-11-22/source-review.diff). Restore hanya hunk milik task, khususnya file bersama Bank-to-GL.

Dokumentasi: [plan/ownership/rollback](bank-matching-latency-plan-20261122.md), [manual operasional](../guides/bank-matching-loading.md), [relationship/index dictionary](../architecture/bank-matching-display-loading.md), delivery ini, galeri serta CURRENT_PHASE/DECISION_LOG/HANDOVER. Canonical business UAT tidak berubah.

## Pengujian, schema dan audit

**73test unik /435assertions lulus pada hasil terbaru per test**, gabungan run terarah dengan provenance XML; bukan satu invocation final.64test awal lulus;9test tambahan awal mempunyai2kegagalan fixture karena default Testing queue sync. Positive async fixture diperjelas memakai database + QueueFake, negative sync refusal tetap;4async test final semuanya lulus. Nama revoked-permission diperjelas dan alias normalization tercatat agar tidak dihitung dua kali. Full-source content/unused-field tampering/memory budget, corrupted/expired/replayed cache, revocation/cross-source/cutoff, kapasitas/alokasi ganda/partial/approval, policy revocation/hold, immutable audit late-page forgery dan current-read semantics tetap diuji.19lint PHP/compiled Blade lulus.36file protected, termasuk32migration lama, matching engine/workflow dan UAT JSON, tidak berubah.

Satu migration non-unique index: local dan Testing **33migrations/72tables**, tanpa kolom/tabel/relasi bisnis baru. Local45377source rows tetap; Testing68317source rows tetap pada up/down/up index milik task. Runtime grants/config file tidak berubah; guarded installer identity hanya process-local pada exact loopback schemas. Diagnosis admin hanya membaca metadata lock tanpa SQL values/PII. Tidak ada penghapusan source/financial/audit history atau global cache/session flush. Cold benchmark membuang hanya exact display-cache keys account/snapshot/cutoff yang diukur, kemudian worker membangunnya kembali.

Preservasi actual local:5case/5snapshot/223Bankallocations,9ARruns/3APruns,0claims/settlements/tasks/cash plans/reports tetap. Fingerprint role/grant/source/account tetap. Seluruh5Bank case valid, current AR dan AP signed run fresh-valid, audit chain local valid. Jobs awal1 menjadi0 karena antrean existing selesai; jobs dibedakan dari financial invariants. Browser Testing full audit valid pada proof draft; pemeriksaan akhir audit/evidence disimpan bersama summary. Tidak mengklaim fixture sebagai business UAT/live SAP pass.

Worker rekonsiliasi local direload **kooperatif12144→10436** melalui context-scoped runtime heartbeat/lock, health database/queues valid. Percobaan guard pertama menolak PID yang tidak tersedia pada public health response dan tidak menghentikan layanan; helper diperbaiki membaca metadata runtime yang terikat environment/schema. Web8871/SAP/intake dan worker pekerjaan lain dipertahankan. Jangan memakai historical v2-worker-owner.json sebagai sumber PID terkini; runtime heartbeat/health yang berlaku.

## Langkah pengguna dan rollback

Ctrl+F5 → Rekonsiliasi Bank → Matching. Daftar bisa digunakan ketika kartu/katalog menyiapkan bukti; tunggu hasil otomatis. Jika worker bermasalah, gunakan Coba lagi dan ikuti manual. Tidak perlu mengulang import, sync, matching atau approval untuk memperbaiki pemuatan.

Rollback hanya owned deltas setelah hash check; nonblocking feature dapat dinonaktifkan untuk compatibility synchronous, tetapi penantian cold build akan kembali. Jangan rollback populated DB, menghapus source/job/audit/approval, mengganti policy, menghapus migration lama atau menghentikan worker aktif secara paksa. Source completeness12perusahaan/laporan/Gmail dan batas historical evidence sebelumnya tidak berubah. Penerimaan user pada browser aktual tetap diperlukan; tidak ada klaim target P95<2detik/10user/Production.
