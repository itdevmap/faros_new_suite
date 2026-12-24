# Budget Mingguan: akses langsung perencanaan AR/AP

18 Desember 2026. Perbaikan sesuai permintaan pengguna agar perencanaan AR dan AP tampil kembali dalam Budget Mingguan. Tidak membuka fase baru; tidak menambah dua menu utama terpisah. Scope, ownership, acceptance dan preimages dicatat sebelum coding pada `docs/evidence/weekly-ar-ap-entry/2026-12-18/scope.json` dan `preimages.zip`. Scope diperluas secara tertulis untuk bug tampilan rekening fokus yang terkait langsung, sebelum mengedit file tersebut.

## Temuan dan perilaku akhir

Editor dan source AR/AP tidak dihapus: berada di drawer detail rekening. Pada tampilan konsolidasi, catalog sengaja tidak dimuat sampai rekening dipilih/editor dibuka untuk menjaga waktu buka. Namun tidak tersedia akses AR/AP yang terlihat langsung; pengguna harus mengetahui tombol di dalam drawer.

Sekarang terdapat panel **Perencanaan AR & AP** tepat di bawah filter Budget Mingguan: pilih perusahaan/rekening, lalu **Rencana AR ? Penerimaan** atau **Rencana AP ? Pembayaran**. Keduanya membuka editor existing dengan rekening, perusahaan, currency, cut-off dan minggu yang sama. Invoice, checkbox, nominal parsial, jadwal, catatan, Simpan Draft dan workflow existing tetap dipakai.

Rekening wajib dipilih secara eksplisit; landing konsolidasi tidak diam-diam mengambil rekening pertama untuk tombol baru. Opsi hanya rekening dalam scope existing, berlabel perusahaan/bank/enam digit terakhir/currency. Empty state tanpa rekening dijelaskan. Hak baca invoice dan hak mutasi tetap diperiksa server. Navigasi saja tidak membuat financial workflow.

Ditemukan juga dua detail yang terkait: handler GET lama tidak memasukkan nama/value tombol submit, sehingga dua tombol baru bisa sama-sama membuka AR; kini FormData menyertakan submitter. Filter rekening fokus memakai perbandingan strict string ID GET vs integer model sehingga pilihan terlihat kembali ke Semua rekening; perbandingan tampilan sekarang dinormalisasi sebagai string.

## File, reuse dan batas dampak

- **ADD** `faros-app/resources/views/workspace/pages/weekly/planning-entry.blade.php`: panel rekening + dua tombol, hidden scope/period dan pesan empty state.
- **EXTEND** `faros-app/resources/views/workspace/pages/weekly/budget-overview.blade.php`: include panel sebelum tabel perusahaan.
- **FIX** `faros-app/resources/views/workspace/pages/weekly-workspace.blade.php`: satu perbandingan ID rekening pada option selected.
- **FIX** `faros-app/public/js/weekly-workspace.js`: dua handler GET memakai `new FormData(filter,e.submitter)`; kontrak simpan draft yang berubah sebelum navigasi tetap existing.
- **TEST** `faros-app/tests/Feature/WeeklySingleTabTest.php`: dua test baru untuk visible entry tanpa eager invoice query, explicit account, pilihan AR/AP, editor/period/account yang sama, selected filter, nol finance mutation; helper capture HTML hanya jika environment flag QA eksplisit. Seluruh capture di private storage Testing, bukan angka produksi.
- **QA** `scripts/weekly-ar-ap-entry-browser.py`: browser Chrome native memuat premium/control/operations/weekly asli; loopback fixture GET menggunakan actual isolated Testing Blade dari satu fixture account yang sama dan asset repo. POST finansial ditolak. Tombol diklik, URL dan editor/invoice aktual fixture diperiksa desktop/mobile.
- **AUDIT** `scripts/weekly-ar-ap-entry-audit.php`: CLI local/loopback/DB tepat, actor berizin; hash manifest dan authenticated engineering event saja.

Reuse WeeklyInvoiceCatalog, WeeklyPlanning, source mirror SAP, amount/date/outstanding/duplicate validations, editor, optimistic revision, approval, snapshots dan audit. Tidak mengubah service/controller financial, permission, sync, source evidence, saldo KMK, funding atau approval. Tidak ada migration/ERD/relasi baru. Relasi tetap user -> company/source/account scope -> open invoice catalog -> existing weekly plan -> approved snapshot. Data dictionary existing tetap berlaku.

Menu terdampak: Budget Mingguan dan editor AR/AP di dalamnya; legacy bookmarks dan drawer tetap. Shared handler terbatas pada GET forms weekly. Tidak melakukan sweep modul lain atau SAP sync. Pending/bootstrap dan perbaikan cache sebelumnya dipertahankan; landing tetap tidak melakukan eager catalog query.

## Pengujian dan bukti

- `WeeklySingleTabTest`: **16 PASS / 249 assertions** (log `feature-tests.txt`). Termasuk dua test baru, alias/bookmark, scope 13 perusahaan/61 rekening fixture, invalid/cross-source/stale source, reader tanpa hak invoice/mutasi, encrypted prepared roundtrip, same-source Global Apply reuse, generation/account invalidation dan drawer/editor cache separation.
- Targeted `WeeklyWorkspaceTest`: **2 PASS / 13 assertions** (log `planning-validation-tests.txt`), yaitu existing native partial selection/durable save/exact forecast/idempotency dan penolakan over-allocation/duplicate/biaya tanpa deklarasi non-AP. Tidak mengklaim native AP financial write baru hanya dari test navigasi.
- Total **18 PASS / 262 assertions**. Pengujian pada database Testing terisolasi, bukan business UAT atau live SAP posting.
- **33 Chrome checks PASS**: entry terlihat, wajib rekening eksplisit, kedua tombol memilih catalog yang benar, drawer editor otomatis terbuka, account/week/cutoff/environment/currency pada URL benar, rekening fokus tetap terpilih, Simpan Draft tersedia, no overflow, nol financial POST dan nol JS boot errors. Desktop AR/AP 1672x941, mobile AP 390x941. Rekaman `browser.json` dan screenshots `entry-*.png` / `editor-*.png` dalam folder evidence. Tidak memakai shortcut mount module manual.
- Iterasi QA: tambahan pemeriksaan rekening awalnya menemukan fixture landing dan editor direkam dari test/account yang berbeda. Capture diperbaiki agar satu test memakai rekening yang sama, feature suite dan Chrome diulang dengan hasil final di atas. Ini masalah fixture, tidak diloloskan sebagai PASS.
- Actual Blade compile melalui feature tests; helper/test PHP syntax dan owned patch reverse check PASS (`verification.json`). Screenshot ditinjau: panel Green Premium langsung tersedia dan AP membuka pembayaran AP. Tidak ada klaim pixel-perfect baru atau benchmark performa dari HTTP fixture.

## Panduan pengguna

1. Buka **Working Capital & Budget Mingguan -> Budget Mingguan**.
2. Terapkan perusahaan, cut-off, minggu dan currency yang diinginkan.
3. Pada **Perencanaan AR & AP**, pilih rekening rencana.
4. Klik **Rencana AR ? Penerimaan** atau **Rencana AP ? Pembayaran**.
5. Pilih invoice pada editor, isi nominal/tanggal rencana, lalu gunakan **Simpan Draft** dan review sesuai hak/state existing.

Jika tampilan lama masih terbuka, **Ctrl+F5 sekali** memuat panel dan handler tombol yang diperbarui. Tidak perlu sync/upload ulang hanya untuk menampilkan akses perencanaan. Jika source invoice memang belum tersedia/izin kurang, pesan existing tetap ditampilkan; tidak membuat data dummy atau menganggap invoice telah diterima/dibayar karena dipilih.

## Audit, rollback dan handover

Authenticated engineering completion/manifest ada di folder evidence; pemilihan/simpan/approval financial tetap memakai audit existing. Tidak ada persetujuan rencana, transfer bank, SAP create/update/delete, deployment production atau phase advancement dari perbaikan ini.

Rollback hanya hunks `owned.patch` dan new partial setelah reverse-check terhadap `preimages.zip`; jangan reset seluruh file yang juga memuat pekerjaan KMK/Closing/user. Hapus hanya inclusion baru bila rollback UI, pertahankan seluruh source/plan/snapshot/audit data. Handover: akses AR/AP langsung dipulihkan; tidak ada blokir implementasi dalam scope ini.
