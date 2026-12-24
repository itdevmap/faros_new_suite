# Rencana AR dan AP langsung sebelum budget per perusahaan

18 Desember 2026. Permintaan pengguna menggantikan tombol pembuka pada laporan25: kedua panel perencanaan harus terlihat langsung sebelum Budget Mingguan per Perusahaan. Koreksi existing workspace, bukan fase baru. Scope/ownership/acceptance/preimages dicatat sebelum coding pada `docs/evidence/weekly-inline-ar-ap/2026-12-18/scope.json` dan `preimages.zip`; dependency tambahan dicatat sebelum disentuh.

## Perilaku akhir

Rencana AR: Penerimaan dan Rencana AP: Pembayaran ditampilkan bersama dalam halaman utama, sebelum tabel budget perusahaan. Tidak perlu tombol Rencana AR/Penerimaan atau Rencana AP/Pembayaran, dan tidak ada duplikasi editor di drawer. Keduanya berbagi satu weekly plan, satu state selection, satu Simpan Draft dan workflow approval existing.

Rekening tunggal dalam scope langsung digunakan dan ditampilkan identitasnya. Jika ada beberapa rekening dan belum dipilih, kedua panel tetap terlihat dengan penjelasan memilih rekening; pengguna memilih rekening rencana satu kali (perubahan dropdown langsung menerapkan scope, tombol Gunakan Rekening tetap tersedia sebagai fallback). Tidak memilih rekening pertama diam-diam pada konsolidasi banyak rekening. Tidak ada rekening: empty state jelas. Label bank/perusahaan/enam digit akhir/currency tetap.

Kedua catalog diambil dari mirror SAP existing untuk rekening yang sama, masing-masing dengan pemeriksaan ar.view/ap.view. Kekurangan bukti atau izin tetap ditampilkan pada panel terkait, bukan angka dummy. Source status, planning, approval dan actual tidak disatukan.

Filter invoice global memilih daftar AR/AP yang disaring; kedua panel tetap terlihat. Pencarian AJAX mengganti daftar target yang benar, mempertahankan pilihan pada daftar lainnya. Select All dibatasi ke panel/modulnya. Pagination/list selected pada modul lainnya menyimpan perubahan draft terlebih dahulu sebelum navigasi existing. Draft payload mempertahankan module+document identity; client cache input juga memakai module+ID.

## File dan reuse

| File | Perubahan |
|---|---|
| `faros-app/app/Http/Controllers/WeeklyWorkspaceController.php` | Read-model `catalogs`/errors AR dan AP untuk satu rekening terpilih (atau rekening tunggal); permission per modul. Filter primary saja, secondary memakai default bersih; pagination membawa modul yang benar. |
| `faros-app/app/Services/WorkingCapital/WeeklyBudgetDisplay.php` | Normalisasi rows kedua paginator menjadi item DTO sebelum cache terenkripsi; tidak melonggarkan model allowlist. Heavy verification tetap pada worker existing di runtime production/local. |
| `weekly/planning-entry.blade.php` | Panel rekening dan dua daftar inline/empty state; tombol pembuka AR/AP dihapus, existing editor dipakai satu kali. |
| `weekly/editor.blade.php` | Satu form existing merender dua `invoices` partial, heading AR/AP dan reserve/biaya/workflow; tata letak inline satu kolom, ringkasan cash di bawah area utama. Form GET filter tetap di luar form financial. |
| `weekly/invoices.blade.php` | ID hasil unik per modul; toolbar daftar/terpilih membawa invoice_module. |
| `weekly/budget-drawer.blade.php` | Drawer tetap untuk detail/drilldown, tanpa editor/POST form duplikat; link edit mengarah ke inline. |
| `faros-app/public/js/weekly-workspace.js` | Account auto-apply dengan save-before-navigation existing, Select All per panel, module+ID input cache; child module imports diberi versi baru. |
| `faros-app/public/js/weekly-invoice-search.js` | Selector hasil mengikuti modul target; inactive module navigation tetap save-first. |
| `faros-app/public/js/weekly-budget-detail.js` | Edit/footer dan legacy drawer=edit menuju inline panel, tidak membuka drawer kosong. |
| `faros-app/public/js/control-v3.js`, `operations-v3.js` | Versioned import chain khusus perubahan weekly agar SPA tidak menjalankan select-all/search versi lama pada markup baru; layout existing sudah membubuhkan filemtime control module. Tidak mengubah perilaku bank/AR/AP reconciliation. |
| `faros-app/tests/Feature/WeeklySingleTabTest.php` | Kontrol lama diganti acceptance inline, sole vs multi account, posisi panel/form tunggal, cache kedua catalog, fixture capture terisolasi. |
| `faros-app/tests/Feature/WeeklyWorkspaceTest.php` | Test baru native authenticated AR/AP mirror -> prepared encrypted display -> satu mixed plan dengan nominal AP parsial dan forecast tepat. |
| `scripts/weekly-inline-ar-ap-browser.py`, `weekly-inline-ar-ap-audit.php` | QA Chrome full bootstrap, loopback fixture saja; engineering manifest audit terautentikasi. |

Path `weekly/*.blade.php` relatif ke `faros-app/resources/views/workspace/pages/`. Budget per-company partial/aggregation dan charts tetap existing di bawah planning-entry. Tidak ada tabel, migration, policy, service financial mutation, SAP API atau rumus budget baru. Reuse WeeklyInvoiceCatalog, WeeklyPlanning, validations outstanding/allocation/date/currency/account/source, approval, frozen snapshots dan audit existing. ERD/data dictionary tidak berubah: user -> company/source/account -> AR/AP evidence -> satu weekly plan -> approval snapshot; cache hanyalah turunan DTO.

## Pengujian dan bukti

- `WeeklySingleTabTest`: **16 PASS / 258 assertions** (`feature-tests.txt`), mencakup source/RBAC negatives, read-only viewer, global apply/cache invalidation, legacy routes, 13 perusahaan/61 rekening fixture, kedua catalog, panel sebelum tabel dan form tunggal. Landing multi-account tetap tanpa eager invoice query; rekening tunggal menampilkan kedua catalog sesuai permintaan baru.
- Native tests: **2 PASS / 19 assertions** (`native-tests.txt`): prepared worker dengan catalog AR/AP nonempty terserialisasi, hanya satu editor, simpan satu native plan berisi AR+AP, forecast AP parsial tepat; negative over-allocation/duplikasi/biaya tanpa deklarasi non-AP tetap ditolak. Database Testing terisolasi, bukan data produksi.
- Total unik **18 PASS / 277 assertions**. Setelah perbaikan label dan versi asset, test capture existing diulang: **1 PASS / 28 assertions**, tidak dihitung sebagai test unik tambahan (`visual-capture-test.txt`).
- **30 native Chrome checks PASS** (`browser.json`) pada 1672x941 dan390x941: kedua panel langsung ada/sebelum company table, drawer tertutup, hanya satu inline editor, tanpa tombol pembuka dan tanpa auto financial POST, Select All AR tidak memilih AP, satu simulated draft POST berisi AR1000.1250+AP2000.2500, AR search mempertahankan kedua selection, tanpa save duplikat, no overflow/boot errors. Bootstrap premium/control/operations/weekly asli, bukan mount langsung.
- Browser memakai HTML actual Testing fixture dan asset repo, dedicated ephemeral loopback HTTP server. POST draft dibalas fixture lokal dan tidak menuju app/SAP; native persistence dibuktikan secara terpisah di test database. Tidak mengklaim live SAP/business UAT PASS dari UI fixture.
- Screenshot `inline-ar-1672.png`, `inline-ap-1672.png`, dan pasangan390 ditinjau; Green Premium dan semua field financial tetap, tabel memakai scroll. Tidak ada klaim pixel-perfect baru. Lima PHP syntax checks, actual Blade compile dan owned reverse patch check PASS (`verification.json`).
- Iterasi QA yang dikoreksi sebelum hasil final: native test mula-mula belum memakai mode operational, lalu field probability AP fixture belum lengkap; browser helper awal salah mengarahkan endpoint POST fixture dan typo string. Label heading ASCII diperbaiki setelah inspeksi visual. Tidak ada negative yang dibypass.

## Scope dampak dan integritas

Perubahan berdampak Budget Mingguan, drawer/detail/edit bookmarks, invoice filter/pagination, prepared weekly read-model dan rantai pemuatan asset yang diperlukan. Shared operations/control hanya versi import, logic menu lain tidak diubah. Tidak menjalankan sweep modul lain. Approval, bank reconciliation, actual/funding, saldo signed/KMK dan snapshot immutable tetap.

Tidak ada SAP create/update/delete, sync penuh saat buka halaman, transfer bank, persetujuan keuangan, migration, purge cache/jobs, kenaikan resource DB/worker atau deployment production. Dua catalog hanya untuk rekening fokus, tidak memuat invoice untuk seluruh rekening setiap HTTP request. Cold data baru tetap bisa memerlukan worker; tidak membuat klaim benchmark baru dari fixture UI.

## Panduan dan rollback

Buka Budget Mingguan. Jika rekening lebih dari satu, pilih rekening rencana sekali. Rencana AR dan AP langsung tersedia di atas Budget Mingguan per Perusahaan: pilih checkbox, isi nominal parsial/tanggal/PIC/catatan, lalu Simpan Draft dan Ajukan Review menurut status/izin. Keduanya masuk satu draft rekening/minggu yang sama. Filter untuk AR/AP hanya mengatur daftar yang dicari, tidak membuka/menutup panel.

Legacy tautan drawer=edit tetap bekerja dan menggulir ke panel inline. Data belum valid tetap missing/partial; memilih invoice tidak melunasi SAP atau mengesahkan actual. Jika halaman lama masih terbuka, muat ulang sekali; import versi baru mendukung navigasi SPA ke markup baru.

Ownership lengkap, manifest, engineering audit dan exact preimages di folder evidence. Rollback hanya owned hunks melalui `owned.patch` setelah reverse-check dan pemeriksaan perubahan agen lain; pertahankan finance/source/snapshot/audit data, jangan reset seluruh file. Fase dan UAT existing tidak dinaikkan. Implementasi dalam scope ini selesai.
