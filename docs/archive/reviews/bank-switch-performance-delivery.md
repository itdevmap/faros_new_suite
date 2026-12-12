> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Perbaikan perpindahan transaksi Bank

19 November 2026 WIB. Permintaan pengguna: Daftar Mutasi Bank lambat saat berpindah transaksi. Perbaikan tersedia lokal di port 8871. Persetujuan berasal dari permintaan perbaikan ini dan otorisasi sebelumnya; tidak membuka fase/deployment baru.

## Hasil yang terukur

Pada sumber SMA Testing, rekening asli berisi 259 transaksi, snapshot sampai **18 November 2026** (ID fa3c6228), controller lengkap dan render Blade diukur melalui CLI dengan aktor existing yang berhak. Sebelum: **14,012 dan 14,797 detik**, 731 query per pilihan. Setelah snapshot pertama terbuka: **0.35 sampai 0.733 detik**, 90 query, nol pembacaan ulang payload snapshot. Median membaik sekitar **96.0%**. Kandidat pada sampel tetap 411 dan transaksi terpilih sesuai pada seluruh sampel; tidak ada error bukti. Ini pengukuran backend lengkap, bukan klaim HTTP browser pengguna. [Sebelum](../../evidence/bank-switch-performance/2026-11-19/actual-render-before.json), [sesudah](../../evidence/bank-switch-performance/2026-11-19/actual-render-after.json).

Pengukuran core terpisah pada snapshot September-7 November juga menunjukkan 11-12 detik habis pada full snapshot read, ditambah 325 query kandidat. Sesudah: 0,246-0,549 detik pada pengulangan. Artefak mentah disimpan, tidak digabung menjadi satu skenario.

Browser akhir menggunakan login normal, fixture kecil sintetis, satu sesi, setelah regresi backend selesai. Empat perpindahan di setiap tampilan/ukuran berikut dihitung dari klik sampai loading selesai:

|Tampilan|Lebar px|Tercepat detik|Terlambat detik|
|---|---:|---:|---:|
|manual|1440|0.309|0.334|
|manual|390|0.308|0.322|
|smart|1440|0.21|0.31|
|smart|390|0.212|0.358|

## Perubahan dan kontrol bukti

- Snapshot/GL/payment pendukung yang immutable diproyeksikan sekali untuk tampilan, dienkripsi di private file cache dan dibatasi maksimal 15 menit/8 MiB JSON. Setiap request memeriksa ulang hak akses, akun aktif, source/version/CompanyDB, cut-off, completed publication, signed coverage, sync baru, mapping/currency dan fingerprint seluruh identitas/versi baris. Trigger database existing menolak UPDATE/DELETE pada snapshot asli; tambahan baris mengubah fingerprint dan memaksa pembacaan/authentication lengkap.
- Kapasitas Bank dan GL dibaca fresh secara batch. Setiap allocation tetap diautentikasi terhadap kasus, signed approved snapshot dan payload asli. Hanya proof dalam satu pemanggilan yang dibagi; tidak ada cache kapasitas lintas request. Create/submit/review/approve tetap memakai full financial evidence existing.
- State di Smart Matching diverifikasi secara batch dengan proof terbaru; penolakan replay tetap berlaku.
- Saat memilih berurutan, pilihan terakhir diproses dan respons yang sudah digantikan tidak mengganti halaman. Hanya link transaksi tetap dapat diklik selama loading; kontrol lain tetap diblokir oleh shell existing. Gagal jaringan mempertahankan data sebelumnya dan menyediakan retry. Riwayat back tetap bekerja.
- ID transaksi manual sekarang dibatasi query rekening, periode/cut-off dan filter yang sama dengan daftar. View tetap mencatat `bank.workspace_viewed`/`matching.workspace_viewed`; tidak ada perubahan audit finansial atau posting SAP.

## Scope pengujian dan hasil

**63 PASS / 0 FAIL / 0 SKIP**, 463 assertions, latest per identitas kasus dari invocation fokus dan delta tersimpan. Ini bukan satu full-suite invocation baru. Termasuk 11 kasus baru serta 52 regresi Bank HTTP, Bank matching/transfer, Smart Matching dan review kandidat manual. Negative mencakup ciphertext/expiry/scope cache, sumber berubah, sync berjalan, snapshot baru, currency mapping, permission dicabut, cut-off, immutability, extra row, allocation tidak terbukti, kapasitas setelah approval, double count/overcapacity, SoD, stale version dan replay.

Browser: **41 pemeriksaan**, seluruhnya lulus bila checks summary true; manual dan Smart Matching pada 1440/390 px, klik berurutan, akses link saat loading, offline/retry, selected ID, history back, overflow dan JS error. Nol kasus/alokasi finansial dibuat oleh browser. Fixture dinonaktifkan dan server/browser milik pengujian dihentikan. [Bukti browser](../../evidence/bank-switch-performance/2026-11-19/browser/results.json), [galeri](../../evidence/bank-switch-performance/2026-11-19/screenshots.html), [provenance kasus](../../evidence/bank-switch-performance/2026-11-19/summary.json). Percobaan fixture gagal dan pengukuran yang bercampur regresi disimpan dengan keterangan; bukan hasil akhir.

Audit lengkap local dan Testing valid pada pemeriksaan final. Provenance 259 transaksi dan state/task terkait diperiksa. Worker/web existing dipertahankan. Canonical UAT JSON/Markdown tidak berubah; tes teknis tidak menjadi business UAT. Tidak ada SAP/provider call atau finance action SMA oleh pekerjaan ini, selain audit pembacaan halaman. [Local](../../evidence/bank-switch-performance/2026-11-19/final-local.json), [Testing](../../evidence/bank-switch-performance/2026-11-19/final-testing.json).

## Migrasi dan relasi

Tidak ada migrasi, tabel atau kolom baru: kedua schema tetap 28 migrasi/64 tabel. Relasi existing tetap:

```mermaid
flowchart LR
    BT[BankTransaction] --> AS[ApprovedStatementSnapshot]
    AS --> ST[Statement dan bukti baris]
    BA[BankAccount] --> SS[SAP source dan immutable snapshot]
    SS -. autentikasi penuh saat build .-> VP[Private encrypted display projection]
    VP -. bukti tampilan .-> UI[Daftar dan kandidat]
    RC[Approved reconciliation snapshot] --> AL[BankAllocation]
    AL -. kapasitas fresh .-> UI
```

File dictionary tambahan: private cache `faros:bank:workspace:<scope hash>` berisi scope, verified_at UTC epoch, lines dan payments; dienkripsi/MAC melalui Crypt, dipisahkan runtime/database/account/snapshot/source-version/cut-off/config/code/row versions. Tidak berisi permission, approval atau consumed balance. Schema relasional tetap mengikuti ERD existing.

## Batas dan operasi

Pembukaan pertama masih **14,682 detik** untuk membangun dan memeriksa snapshot lengkap. Perubahan sumber/snapshot/cut-off/mapping, file cache hilang, atau umur cache mencapai 15 menit dapat memerlukan build lagi. Target cold-first-view belum selesai. Waktu actual bukan sertifikasi browser/server Production atau 10 pengguna; pengujian 15.000 transaksi sebelumnya tidak diulang untuk koreksi ini. Status bukti historis AR/AP, Gmail menunggu konfigurasi, EICAR dan Production tetap mengikuti handover VPN sebelumnya.

[Petunjuk pengguna](../guides/bank-switch-performance-guide.md). **Ctrl+F5 sekali**, lalu lanjut memilih transaksi di layar yang sama. Tidak perlu upload/sync/approval ulang.

Rollback: cocokkan hash terbaru dan pulihkan hanya file milik koreksi dari source-before.zip; hilangkan service/tests/scripts baru hanya jika tidak dipakai perubahan selanjutnya. Pertahankan seluruh data/audit/statement/snapshot/case/approval/alokasi. Jangan flush cache atau reset database bersama. Cache tampilan berakhir sendiri; tidak ada migrasi untuk di-rollback. Dokumen dan manifest VPN terdahulu adalah snapshot historis sebelum koreksi ini.

## Berkas berubah

- `faros-app/app/Http/Controllers/BankReconciliationController.php`
- `faros-app/app/Http/Controllers/BankMatchingController.php`
- `faros-app/app/Services/Reconciliation/BankReconciliation.php`
- `faros-app/app/Support/FinancialPage.php`
- `faros-app/public/js/premium.js`
- `faros-app/app/Services/Reconciliation/SnapshotEvidence.php`
- `faros-app/public/css/premium.css`
- `faros-app/app/Services/Reconciliation/BankWorkspaceProjection.php`
- `faros-app/tests/Feature/BankSwitchPerformanceTest.php`
- `scripts/bank-switch-browser.py`
- `scripts/bank-switch-profile.php`
- `scripts/bank-switch-final-check.php`
- `scripts/bank-switch-delivery.py`

[Hash/lint](../../evidence/bank-switch-performance/2026-11-19/source-final.json), [patch](../../evidence/bank-switch-performance/2026-11-19/implementation.patch), [ZIP source](../../evidence/bank-switch-performance/2026-11-19/changed-source.zip), [scope dan rollback](bank-switch-performance-plan.md).
