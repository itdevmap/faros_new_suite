# Working Capital — pencarian sebagian invoice AR/AP

## Scope sebelum implementasi (10 Desember 2026)

Permintaan pengguna: isian **Cari customer/vendor atau nomor dokumen** tidak perlu lengkap dan langsung memperlihatkan daftar yang cocok. Menu berubah: Working Capital → Rencana AR / Rencana AP. Dampak langsung: daftar invoice, pagination, pilihan invoice dan autosave editor mingguan. Modul rekonsiliasi dan perhitungan keuangan tidak diubah.

Audit: `WeeklyInvoiceCatalog::page()` memakai HMAC token utuh; potongan nama/nomor tidak cocok. Form GET baru dijalankan melalui tombol Terapkan. Data dokumen terenkripsi dan hasil analisis bertanda tangan harus tetap diverifikasi. Query sudah mengikat akun, perusahaan, sumber, environment, CompanyDB, currency, snapshot dan run terbaru.

Ownership/file yang direncanakan:

- `faros-app/app/Services/WorkingCapital/WeeklyInvoiceCatalog.php`: pencarian substring pada dokumen lokal terverifikasi, sebelum pagination; pertahankan filter dan seluruh batas scope.
- `faros-app/resources/views/workspace/pages/weekly/editor.blade.php`: petunjuk pencarian dan status aksesibel.
- `faros-app/resources/views/workspace/pages/weekly/invoices.blade.php`: region hasil dan pencarian pada daftar Terpilih.
- `faros-app/public/js/weekly-workspace.js` dan helper `weekly-invoice-search.js`: debounce, hasil terbaru saja, fokus tetap, pilihan dan nilai editor tetap utuh.
- Test baru `faros-app/tests/Feature/WeeklyInvoiceSearchTest.php`, runner `scripts/weekly-invoice-search-browser.py`, dokumen ini, `docs/HANDOVER_LOG.md`, `docs/DECISION_LOG.md` dan folder evidence: bukti pengujian serta panduan.

Acceptance: substring nama/kode partner/nomor/referensi tanpa membedakan kapital; satu karakter termasuk `0` dapat dicari; hasil lintas halaman server; query kosong memulihkan daftar; filter lain tetap berlaku; mengetik memperbarui hasil tanpa Enter; pencarian tanpa edit tidak membuat pilihan otomatis, draft baru, approval, atau request SAP; pilihan dan nominal tetap utuh; hasil lama tidak menimpa pencarian baru; error tidak dianggap hasil kosong; sumber/permission tetap ditegakkan.

Rollback: kembalikan hanya perubahan file dalam scope dari diff Git, hapus helper pencarian baru bila import sudah dikembalikan. Git awal bersih. Tidak ada migration/tabel/kolom, perubahan kontrak payload atau fingerprint analisis, deployment Production, atau perubahan SAP. Relasi tetap: account → sumber/snapshot → run AR/AP → document result → pilihan draft FAROS.

## Implementasi

`WeeklyInvoiceCatalog` mencari substring literal menggunakan `mb_stripos`, setelah trim, pada nama/kode partner, nomor dan referensi dokumen. `%` atau kutip bukan wildcard SQL. Pencarian dilakukan setelah pembatasan scope/open balance/due/status, sebelum pagination 15 baris. Dokumen lokal dibaca per batch 250 dan diperiksa melalui engine `document()` yang existing. Tidak menyimpan indeks nama plaintext atau mengubah token HMAC/fingerprint analisis existing. Scan substring ini linear terhadap jumlah invoice eligible; bukan pencarian full-text terindeks.

Helper frontend memakai jeda 350 ms, satu request aktif dan antrean pencarian terbaru. Respons lama diabaikan. Request GET memakai route dan authorization existing; hanya region hasil diganti, sehingga fokus, editor dan nominal tetap terpasang. Hasil dinonaktifkan sementara saat memuat agar baris lama tidak terpilih. Kegagalan mempertahankan daftar sebelumnya dengan pesan gagal, bukan daftar kosong palsu. Perubahan akun/module/run menuntut reload. Query disimpan pada URL dengan `replaceState`; pindah halaman hasil juga memakai refresh lokal. Tombol Terapkan dan form GET tetap tersedia.

Pilihan/nominal/date/PIC/catatan disalin dari state editor dan input sementara saat region diperbarui. Edit yang memang dibuat pengguna tetap mengikuti kontrak existing simpan-sebelum-filter. Pencarian sendiri tidak memilih invoice atau menyimpan draft kosong. Baris invalid tidak dapat disembunyikan melalui filter sehingga tidak melompati pemeriksaan sebelum save/review.

Daftar **Terpilih** mendukung substring nama/nomor yang tersimpan pada pilihan draft. Filter due/outstanding/status pada daftar invoice utama tetap memakai query existing. Tidak mengubah perhitungan forecast, native SAP outstanding, approval, snapshot, role, route atau schema. Tidak ada ERD/data dictionary baru.

```mermaid
flowchart LR
    User[User dan permission] --> Account[Rekening perusahaan / sumber / environment / currency]
    Account --> Snapshot[Snapshot lokal terpublikasi]
    Snapshot --> Run[Run AR atau AP terverifikasi]
    Run --> Documents[Dokumen terenkripsi dan portfolio bertanda tangan]
    Documents --> Search[Filter substring literal / server pagination]
    Search --> List[Daftar invoice]
    List -->|pilihan eksplisit existing| Draft[Draft Working Capital]
```

Audit tetap melalui `cash.weekly_workspace_viewed` untuk GET serta event save/revisi yang existing jika pengguna mengedit. Tidak mencatat teks pencarian/nama partner dalam metadata audit baru. Tidak ada request SAP Service Layer untuk mencari invoice.

## Panduan pengguna

1. Buka **Working Capital → Rencana AR / Rencana AP**; pilih rekening dan minggu yang sesuai.
2. Ketik sebagian nama atau nomor di **Cari customer/vendor atau nomor dokumen**, misalnya `rop` atau `1002`. Tidak perlu nama/nomor lengkap, Enter atau tombol Terapkan. Besar/kecil huruf tidak dibedakan.
3. Setelah jeda singkat, daftar dan jumlah hasil mengikuti kata kunci. Pagination mempertahankan pencarian; kata kunci baru kembali ke halaman pertama.
4. Kosongkan kolom atau gunakan tombol silang pada kolom untuk kembali ke seluruh invoice sesuai filter lainnya.
5. Invoice yang sudah dipilih tetap tersimpan. Buka **AR/AP Terpilih** untuk memeriksanya. Pencarian tidak melunasi atau mencocokkan dokumen SAP.
6. Jika tampil pesan koneksi/sesi, daftar lama dipertahankan. Tekan **Terapkan** untuk mencoba lagi. Perbaiki baris bertanda invalid terlebih dahulu jika diminta. Jika sumber analisis berubah, muat ulang halaman.

## Verifikasi

10 Desember 2026, hasil final:

- **7 test fitur / 64 assertion PASS**: nama Unicode, kapital, potongan nomor/kode/referensi, lintas halaman, `0` dan kosong, wildcard literal, due/open/status, penolakan payload yang rusak, permission, environment/currency, GET AR/AP tanpa draft/SAP request. [Output](../evidence/wc-invoice-search/2026-12-10/feature-tests.txt).
- **9 test regresi terarah / 72 assertion PASS**: nominal parsial/forecast eksak, katalog native, over-allocation/duplikasi, shared weekly pages, approval/revisi immutable, cut-off/tanggal, reserve/aktor, kapasitas rekening lain, source revision/environment/read-only session. [Output](../evidence/wc-invoice-search/2026-12-10/regression-tests.txt).
- **19 pemeriksaan Chrome PASS**, tanpa exception JS: pengetikan native tanpa Enter, fokus tetap, pagination, potongan nomor di luar halaman, kosong/clear, tidak ada POST akibat pencarian tanpa edit, respons tertunda/503, retry, nominal/PIC/checkbox utuh, daftar Terpilih, baris invalid tidak hilang, AR dan AP, mobile tanpa overflow, tidak ada browser request SAP. [Raw hasil](../evidence/wc-invoice-search/2026-12-10/browser/results.json).
- Screenshot hasil browser diperiksa: [AP desktop](../evidence/wc-invoice-search/2026-12-10/browser/ap-partial-document-desktop.png), [AR desktop](../evidence/wc-invoice-search/2026-12-10/browser/ar-partial-document-desktop.png), [AR mobile](../evidence/wc-invoice-search/2026-12-10/browser/ar-partial-mobile.png). Mint theme/layout tetap; tabel lebar tetap memakai scroll existing. Referensi 08/09 dan fixture weekly budget dibaca, tanpa mengambil angka mockup sebagai data aktual.
- `php -l` kedua file PHP PASS. Tidak memerlukan Node; import/modul JavaScript nyata berhasil dijalankan melalui Chrome. `git diff --check` bersih selain pemberitahuan normalisasi line ending Git. [33 migration existing Ran](../evidence/wc-invoice-search/2026-12-10/migration-status.txt), tanpa migration baru.
- [Ringkasan dan checksum](../evidence/wc-invoice-search/2026-12-10/verification.json). Browser memakai schema Testing yang dijaga `TestDatabaseGuard`, fixture dan password acak terisolasi, tanpa menyimpan password. Draft yang diedit hanya QA; actor/company/source QA dinonaktifkan kembali dan server/browser milik pengujian dihentikan. Proses aplikasi pengguna dipertahankan. Audit view/save/revision existing tetap digunakan.

Koreksi selama pengujian: ekspektasi status fixture harus memisahkan FAROS Matched dari native open balance; tabel hasil tidak mempunyai `created_at`; simulasi kerusakan payload dilakukan di memory karena trigger immutability menolak update SQL. Percobaan browser pertama berhenti pada kesalahan quoting selector dalam harness setelah tiga pemeriksaan lulus; selector diperbaiki dan seluruh 19 pemeriksaan diulang lulus. Capture percobaan pertama disimpan dengan nama `attempt-01-harness-selector-error.png`. Ini bukan klaim kegagalan data aktual. Deskripsi scope runner disesuaikan agar jelas bahwa perubahan draft hanya pada fixture QA; assertion/result pengujian tidak diubah.

Batas verifikasi: bukan business UAT atau verifikasi SAP live; tidak mengubah checklist UAT canonical. Pencarian tetap mengikuti invoice open dari analisis sumber terbaru yang terverifikasi, rekening/currency dan filter aktif. Tidak melakukan benchmark baru untuk 15.000 invoice/10 pengguna; scan substring terenkripsi berbiaya linear dan memakai batch agar tidak memuat semua payload sekaligus. GET existing merender halaman server dan hanya region hasil yang dipasang di browser; tidak menambah endpoint/sync/persistent search index. Phase dan gate Production tetap.
