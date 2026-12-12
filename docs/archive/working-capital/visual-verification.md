> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Verifikasi visual Working Capital operasional

23 November 2026. Chrome headless native, login normal, Laravel existing di server Testing terisolasi, fixture sintetis. Desktop **1672×941**, mobile **390×844**, tablet **1024×768**, deviceScaleFactor1. Screenshot bukan data SAP live atau persetujuan UAT bisnis. Identitas QA dinonaktifkan kembali; signed histories dipertahankan. Web8871 dan worker existing tidak diganti.

Semua sembilan exact manifest names dibaca. Inventaris ukuran/SHA dan contact sheet awal: `../evidence/wc-weekly-workspace/2026-11-22/reference-manifest.json`. Angka, bank, nama perusahaan dan status pada gambar referensi tidak dijadikan default aktual.

| Tab | Acuan | Screenshot aktual | Perbandingan dan batas |
|---|---|---|---|
| Ringkasan | faros_ringkasan_konsolidasi_reference.png, **UI lama/layout saja** | [Aktual](../../ui-reference/verification/ringkasan-actual.png) | [Pasangan](../../ui-reference/verification/ringkasan-comparison.png). Konsolidasi existing dipertahankan dan ditambah rencana/status. Tidak ada acuan final Ringkasan; tidak ada klaim pixel-perfect. |
| Saldo Cut-off | faros_saldo_cutoff_operasional.png | [Aktual](../../ui-reference/verification/saldo-cutoff-actual.png) | [Pasangan](../../ui-reference/verification/saldo-cutoff-comparison.png). Toolbar, checklist, panel completeness dan proses. Edit saldo melalui staging/review sumber existing; tidak ada edit langsung bank/SAP. |
| Budget Mingguan | faros_budget_mingguan_operasional.png | [Aktual](../../ui-reference/verification/budget-mingguan-actual.png) | [Pasangan](../../ui-reference/verification/budget-mingguan-comparison.png). Cash sidebar, stepper state aktual, inner tabs, modal biaya, CRUD dan total. Approval tampil menurut state/izin, bukan tiga tombol berlawanan sekaligus. |
| Rencana AR | faros_rencana_ar_operasional.png | [Aktual](../../ui-reference/verification/rencana-ar-actual.png) | [Pasangan](../../ui-reference/verification/rencana-ar-comparison.png). Checkbox manual, partial/date/probability/PIC, selected list/paging dan metadata sumber. Kolom lebih banyak dan tetap dapat digeser. |
| Rencana AP | faros_rencana_ap_operasional.png | [Aktual](../../ui-reference/verification/rencana-ap-actual.png) | [Pasangan](../../ui-reference/verification/rencana-ap-comparison.png). Pattern AR yang sama, prioritas pembayaran dan saldo native; tidak ada outgoing payment SAP. |
| Forecast | faros_forecast_operasional.png | [Aktual](../../ui-reference/verification/forecast-actual.png) | [Pasangan](../../ui-reference/verification/forecast-comparison.png). Formula nominal, waterfall, rekening/perusahaan, sebelum/sesudah funding dan reserve. Missing tidak digambar sebagai nol. |
| Funding Holding | faros_funding_holding_operasional.png | [Aktual](../../ui-reference/verification/funding-holding-actual.png) | [Pasangan](../../ui-reference/verification/funding-holding-comparison.png). Sumber/defisit, form satu leg, pool dan tabel history berpaginasi. Dua leg serta pilihan mekanisme/policy reference menambah field dibanding gambar. Tidak memakai label setoran modal otomatis. |
| Budget vs Actual | faros_budget_vs_actual_reference.png | [Aktual](../../ui-reference/verification/budget-vs-actual-actual.png) | [Pasangan](../../ui-reference/verification/budget-vs-actual-comparison.png). Per-company bars, approved version, partial/complete, accuracy final, unfulfilled/overrun/unmatched/timing dan atribusi actual. Minggu fixture masih berjalan, sehingga actual final kosong secara benar; full-week final diuji backend. |
| Laporan | **Tidak ada gambar final khusus** | [Aktual](../../ui-reference/verification/laporan-actual.png) | UI legacy dipertahankan; ditambah versi approved, CSV/print dan CSV scope. Tidak mengklaim match gambar Laporan yang tidak disediakan. |

Shell `faros_existing_shell.png` mengarahkan identitas FAROS, mint, skyline, empat KPI dan urutan sembilan tab. Sidebar aplikasi existing tetap268px dengan seluruh modul existing; sebagian gambar operasional berupa konten tanpa sidebar atau sidebar ilustratif lebih sempit. Global source toolbar dan filter cutoff/account/currency/provenance tetap terlihat. Karena itu area konten dan posisi vertikal berbeda dari ilustrasi. Tidak ada klaim pixel-perfect atau persentase kesamaan gambar yang tidak dapat dipertanggungjawabkan. Komposisi/panel/status/tombol diturunkan dari referensi; data dinamis dan kontrol keamanan diberi ruang yang diperlukan.

## Iterasi yang dilakukan

1. Audit referensi exact, shell dan token existing; membangun panels/forms/tables/inner tabs, bukan mengganti warna saja.
2. Browser pertama menemukan toggle shell yang diperlukan mount JS; tombol navigasi ditambahkan pada header workspace. Seluruh tab kemudian dirender dan remount SPA diverifikasi.
3. Memadatkan jarak header/filter/panel, mengubah stepper menjadi lingkaran state aktual, menampilkan draft revision secara langsung setelah autosave, serta membedakan approved snapshot dari draft baru.
4. Memperbaiki form funding agar satu kolom pada panel desktop dan panel menyusun ulang pada tablet. Pengukuran1024px lulus setelah perbaikan; nilai tetap dapat dibaca/digeser.
5. Pemeriksaan gambar mobile menemukan layout mengecil meskipun predicate awal `scrollWidth<=innerWidth` lolos. Predicate diperketat menjadi **innerWidth=clientWidth=390, scrollWidth<=390**, sebelum dan sesudah scroll tabel. Grid memakai minmax(0,1fr) dan child min-width0; gambar diulang dan diperiksa. Bukti sebelum perbaikan dipertahankan di evidence, bukan dipakai sebagai hasil final.
6. Invalid invoice memblokir simpan/submit, pembetulan memulihkan aksi; success feedback tidak tertinggal sebagai error lama. Native form funding disimpan dan disubmit satu kali, maker tidak mendapat approval sendiri. Hidden operation cut-off tetap terkirim saat tombol pending dinonaktifkan.

**30 pemeriksaan browser final lulus**, tanpa JS exception. Rekaman request menyimpan method/path saja; tidak ada password/token/body finansial di hasil audit. Lihat [results.json](../../evidence/wc-weekly-workspace/2026-11-22/browser/results.json). Screenshot diambil dari UI nyata; beberapa screenshot desktop menggambarkan state sebelum interaksi, AR/Budget juga diambil ulang setelah pilihan/biaya tersimpan. Bukan montase data ke dalam UI.

[Mobile AR pada tabel](../../ui-reference/verification/rencana-ar-mobile-actual.png) · [Tablet Funding](../../ui-reference/verification/funding-holding-tablet-actual.png). Table scroll dipertahankan agar angka tidak dipotong. Perbedaan font rasterization, app shell, data, kepadatan dan tinggi panel yang masih ada dijelaskan pada tabel; tidak ada reference final tambahan yang dikarang.
