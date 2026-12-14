# Rekonsiliasi AP — panduan

Buka Rekonsiliasi AP dengan sumber/perusahaan global yang sesuai. Halaman menggunakan susunan Rekonsiliasi AR saat ini:6KPI, progres, ringkasan aging, filter, daftar invoice, detail/rekomendasi, analisis utang dan empat panel tindak lanjut. Supplier dan Outgoing Payment menggantikan customer dan Incoming Payment.

Dashboard AP menganalisis snapshot tersimpan secara otomatis. Pencocokan dari relasi SAP yang valid menjadi Matched tanpa pencocokan manual. Kandidat dengan nominal sama saja tidak membuktikan pelunasan. Jika data belum lengkap, Menunggu Data SAP adalah pekerjaan sistem; Perlu Review/Selisih menunjukkan kasus yang perlu diperiksa.

Gunakan pilihan basis saldo: SAP saat snapshot untuk saldo invoice operasional dan aging pada tanggal ekstraksi, atau Cut-off untuk saldo historis yang dibuktikan oleh aplikasi aktual. Nilai Belum tersedia berarti belum diketahui, bukan nol. Status SAP, matching FAROS dan approval dibaca terpisah. Aging memakai tanggal jatuh tempo, termasuk jadwal cicilan yang valid.

Menu: Dashboard AP, Daftar Invoice, Outgoing Payments, Matching Workspace, Outstanding AP, AP Aging, Exception & Review, Approval, Laporan AP. Pembayaran Holding mempertahankan alur AP yang sudah ada. Filter supplier, status, aging, tanggal invoice/payment, mata uang, nominal, status SAP/workflow dan urutan diterapkan di server. Klik KPI/bucket/supplier untuk membuka rincian sesuai filter.

Panel detail menampilkan nomor invoice/payment, supplier, nominal, saldo, due date, tiga status, relasi OP/credit/DP/JE/IR, kandidat dan komponen skor. Skor terdiri dari partner25, relasi SAP25, referensi20, nominal maksimal20 dan tanggal maksimal10; bukan persentase kemungkinan. Usulan dana belum dialokasikan memerlukan review dan tidak mengubah SAP. Draft dapat mencakup beberapa invoice/payment dengan batas kapasitas yang sama.

Exception dapat ditugaskan, diberi catatan/bukti privat yang dipindai, ditahan, dieskalasikan, atau meminta koreksi SAP. Resolusi wajib memiliki bukti dan audit. User SAP berwenang melakukan koreksi di SAP; FAROS membaca ulang setelahnya. Approval memakai hak akses serta pemisahan tugas existing.

Untuk melengkapi cakupan, buka Periode, sumber & analisis → Cakupan sumber → Lengkapi Data AP. Ini adalah aksi eksplisit dengan izin SAP sync dan AP reconcile: mencari invoice terbuka lama, aktivitas90hari dan referensi terkait. Progres muncul pada halaman serta Riwayat SAP Sync. Halaman biasa tidak menjalankan full sync. Data dan analisis historis tetap disimpan.

Jadwal empat minggu menunjukkan kewajiban menurut due date, bukan instruksi pembayaran atau Budget Mingguan yang disetujui. Rencana pembayaran tetap melalui Working Capital dan approval existing. Pembayaran yang sudah keluar tetapi belum dialokasikan tidak boleh direncanakan ulang tanpa verifikasi. Hubungan Bank dapat dibuka jika tersedia bukti final dan izin.

Batas yang harus diperhatikan: saldo invoice yang tertangkap bukan otomatis saldo net buku besar seluruh supplier; historical cutoff/IR lengkap, DP pajak/bruto/neto, kredit multi-base dan FX kompleks perlu bukti yang memadai. Bandingkan dengan laporan resmi SAP AP Aging/GL pada tanggal dan mata uang sama sebelum menganggap rekonsiliasi perusahaan final. Perusahaan lain hanya tersedia setelah konfigurasi dan izin diberikan.

Untuk operator teknis, pembanding laporan invoice resmi tersedia melalui `php scripts/ap-compare-sap-report.php <analysis-uuid> <report.json> <actor-id>`. Berkas JSON harus memakai namespace perusahaan/sumber/environment/CompanyDB, currency, as_of tanggal ekstraksi yang sama, basis SAP_OPEN_INVOICE_ROWS dan rows berisi DocEntry, ObjectType18 serta open positif. Hasil disimpan privat/terenkripsi dan diaudit. Total sama dengan identitas invoice berbeda tetap dinyatakan selisih; hasil SCOPED_MATCH tidak mengesahkan saldo buku besar seluruh supplier atau UAT bisnis. Laporan resmi belum tersedia, sehingga belum ada hasil pembandingan aktual yang diklaim.


<!-- AR_AP_READING_REPAIR_20261213 -->
14Desember2026: AR/AP memakai algoritma native yang sama untuk nilai, uang muka, cancel dan jatuh tempo. [Panduan terbaru](AR_AP_READING_AND_REVIEW.md), [laporan perbaikan](../reviews/AR_AP_READING_REPAIR_20261213.md). Saldo snapshot tidak membuktikan bruto/historis, withholding, IR atau approval. Cancel tetap terlihat dan dikecualikan dari pencocokan.
<!-- /AR_AP_READING_REPAIR_20261213 -->


<!-- AR_AP_PANEL_LAYOUT_20261214 -->
14 December 2026: user-requested AR/AP panel composition delivered locally. Panels 02/03 vertical; 04 full-width below 03; 05/06 side by side 65:35 when workspace >=950px, stacked otherwise; 07 follows the work area. Three runtime view/CSS files only; preserve concurrent controllers/models/prepared storage/jobs/automatic approval and 37 existing applied migrations. No schema, financial rule, SAP or permission changes. 4 focused existing tests/32 assertions and317 native static Chrome checks PASS at five viewport widths; four masked actual Blade renders and four screenshots visually reviewed. Canonical workspace-view audits only, no finance/source/queue mutation, no business UAT/live SAP claim. Initial read-only render attempts stopped at required view-audit append and are retained. Guide docs/guides/AR_AP_PANEL_LAYOUT.md; delivery docs/reviews/AR_AP_PANEL_LAYOUT_20261214.md; evidence/preimages/manifest/owned reverse patch docs/evidence/ar-ap-panel-layout/2026-12-14. Rollback owned layout hunks only; leave data/history and other work intact. Ctrl+F5 once. Authorized maintenance; business phase unchanged, no repeated implementation approval gate.
<!-- /AR_AP_PANEL_LAYOUT_20261214 -->
