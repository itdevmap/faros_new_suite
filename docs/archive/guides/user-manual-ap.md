> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Rekonsiliasi AP dan bukti pembayaran Holding — Phase08

Buka `/workspace/ap?mode=operational`. Local default tetap preview yang diterima; production memakai halaman operasional dengan hak company. Pilih source/snapshot/cut-off/currency/control GL/vendor. Angka untuk scope tersebut, bukan total global. Kode BP di URL berupa hash; permission tetap diperiksa server.

1. Sync PurchaseInvoices, VendorPayments, PurchaseCreditNotes, JournalEntries, ChartOfAccounts; InternalReconciliations memakai ID eksplisit bila tersedia. Konfirmasi company/environment/CompanyDB dan local currency saat setup, bukan dari label Testing saja.
2. Tagihan menunjukkan nominal/aplikasi/sisa/status bukti. Satu payment dapat memuat beberapa invoice. LinkDate/aktif/vendor/currency/jurnal asli/capacity harus cocok; credit dan automatic IR tidak dihitung lagi. Current PaidToDate/DocStatus atau Bank Matched bukan bukti lunas historis.
3. Final Open/Partial memerlukan riwayat dan kapasitas ledger lengkap, bukan kesamaan net GL saja. Debit pelunasan belum terhubung, pembatalan/discount/WHT/IR ambigu/gap history membuat final null; batas sisa untuk investigasi tersedia. Foreign currency memakai FC, bukan local amount. Maksimum4 desimal; presisi lebih ditolak tanpa pembulatan.
4. Credit memerlukan base invoice/jurnal sah. Aging memakai cut-off dan due historis yang terbukti (UpdateDate<=cutoff). AP-to-GL butuh baseline/subledger lengkap sebelum seimbang. Belum tersedia bukan0.
5. Accounting Staff Simpan Draft Review → maker Submit → supervisor berbeda Review → Manager ketiga Approve Review FAROS. Company approval grant/versi terbaru wajib. Snapshot immutable; exception tetap belum final. Perbaikan resmi dilakukan pihak berwenang di luar FAROS, lalu sync read-only/draft baru. Tidak ada posting SAP.

Pembayaran Holding berada di tab Alokasi:

1. Holding menyelesaikan Bank Matching outflow. Anak perusahaan mempunyai review AP approved dengan **manual internal reconciliation** atas jurnal debit AP vendor/kredit Due-to-Holding. GL net0 tanpa invoice IR belum membuktikan invoice lunas.
2. Admin server mengonfirmasi `FAROS_SAP_HOLDING_CLEARING_JSON` (sourceSAPanak→companyHolding→kodeGLDueToHolding). Default kosong memblokir. Contoh bentuk saja `{"source_id":{"holding_company_id":"GL_CODE"}}`; isi ID/kode nyata terkonfirmasi. `FAROS_SAP_LOCAL_CURRENCIES_JSON` perlu untuk kedua source; actual env tidak diisi otomatis.
3. Petugas perlu ap.reconcile/submit untuk kedua company dan bank.match.view+bank.statement.view Holding. Pilih AP review approved/bank outflow dalam akses/invoice/referensi aplikasi dari rincian/saran field; isi nominal positif currency sama. Referensi jurnal clearing harus sama dengan bank; mapping GL/snapshots harus valid/current, bank match setelah cut-off diblokir.
4. Draft tidak mencadangkan. Maker Submit Holding Review → reviewer berbeda Review Dua Company → approver ketiga dengan ap.approve+approval grant kedua company Approve Atribusi Holding. Akses bank/company/review yang dicabut memblokir. Periksa vendor/beneficiary lintas company; kode BP sama tidak membuktikan identitas vendor.
5. Approval membekukan hubungan bukti/jumlah atribusi saja. Tidak menambah mutasi/alokasi bank, tidak melunasi AP sekali lagi, dan tidak menghapus akun intercompany. AP lunas berasal dari clearing anak perusahaan. Partial atribusi didukung; total semua snapshot tidak melebihi bank/aplikasi. Pengajuan ganda/bersamaan berlebih ditolak atomik.
6. Sisa detail adalah sesuai snapshot keputusan; server memeriksa kapasitas terkini. History/audit tidak dihapus; approved membutuhkan forward correction terpisah. Funding Holding/request transfer/budget/forecast belum termasuk fase ini.

Belum siap/nominal berlebih/source/currency/environment berbeda/bank belum matched/clearing atau referensi belum terbukti/stale/audit invalid menampilkan penolakan. Status AP tidak berubah oleh penolakan/linking. Scope bank diperiksa query/service; selector100, tabel utama15 rows/page. FX/IR multi-counterpart/discount/WHT/cancellation-asof unsupported tetap perlu bukti/adapter.

SAP Testing, scanner nyata dan Gmail consent belum tersedia. Screenshot/QA positif memakai kontrak sintetis terisolasi berlabel, bukan bank/SAP live. Runtime karantina sampai scan berhasil; flag clean perlu audit scan HMAC sesuai. Siapkan endpoint/IP/CA/credential readonly, malware/signatures, worker/scheduler dan UAT business sebelum penggunaan nyata. Phase09 Working Capital menunggu instruksi terpisah.
