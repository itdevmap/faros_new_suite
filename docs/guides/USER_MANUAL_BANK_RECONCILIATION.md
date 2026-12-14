# Dokumentasi FAROS

Gunakan [indeks dokumentasi aktif](../README.md). Versi terdahulu tersedia di [arsip](../archive/guides/user-manual-bank-reconciliation.md).

Path ini dipertahankan untuk tautan atau tooling lama.

Persiapan: Admin konfigurasi mendaftarkan sumber SAP dan rekening dengan source/company/environment/currency/GL yang tepat. Finance Supervisor/Manager melakukan sync periode lengkap read-only; statement harus bersih, diparsing dan disetujui tiga pihak. Admin sendiri tidak otomatis mendapat permission keuangan. SAP Testing belum tersedia pada sesi implementasi, jadi kontrak lokal belum membuktikan live integration.

1. Pilih environment, rekening, snapshot dan cut-off. Pilih mutasi pada Bank Transactions. Matching Candidates hanya memakai jurnal bank GL yang sama namespace/currency/periode/arah. Confidence adalah skor aturan nominal40/tanggal30/referensi30, bukan probabilitas. PaymentInvoices tampil sebagai konteks multi-invoice; tidak menambah uang lagi di samping JE.
2. Isi satu atau beberapa pasangan ID bank → journal:line dan nominal string positif maksimum4 desimal. Tambah Alokasi untuk grouping/partial. Simpan Draft; request ganda identik idempotent. Nilai di atas sisa bank atau baris GL ditolak, termasuk alokasi sebelumnya dari snapshot sync lain. Draft tidak mencadangkan dana; sisa diperiksa setiap tahap.
3. Maker Submit Review; reviewer berbeda Review Bukti atau Kembalikan; approver ketiga dengan company approval grant Approve FAROS. Semua versi, sumber, kapasitas, hash, review dan permissions diperiksa kembali. Role/reviewer dicabut, source berubah, sync pending, stale atau konflik tidak boleh diloloskan. Perubahan alokasi memerlukan draft pengganti; jangan mengedit database kasus.
4. Approval menyimpan snapshot immutable dan claims alokasi secara atomik bersama audit. Partial tetap partial; bank_matched berarti sisi mutasi terkait sudah dialokasikan penuh. Itu bukan AR/AP settled dan bukan posting SAP. Tidak ada pembatalan/destructive reset snapshot approved pada fase ini; kesalahan membutuhkan prosedur forward correction yang disetujui terpisah.
5. Transfer: dua sisi harus sudah sepenuhnya matched, berbeda rekening, berlawanan arah, sama nominal/currency, dalam cut-off dan belum pernah di-link. Masukkan kedua UUID; semua tiga pelaku harus berhak pada kedua company. Linking membuat dua immutable legs tanpa menambah bank allocation/kas lagi. Satu sisi belum ada/FX tanpa bukti tetap diblokir. Tidak ada perintah transfer bank/SAP.
6. Bank-to-GL: pilih snapshot statement approved yang berakhir pada cut-off dan tercakup snapshot SAP. Bandingkan mutasi periode dan, hanya jika seluruh riwayat dari earliest JE telah terbukti tercakup, closing GL. Baseline hilang menunjukkan belum tersedia/null, bukan0 atau balanced. COA saldo sekarang tidak dipakai sebagai saldo historis. Hasil ini belum membuat verified cut-off Working Capital.
7. Selisih & Issue memberikan arahan pemeriksaan dan kasus returned/partial tercatat. Perbaikan dokumen resmi dilakukan di luar FAROS oleh pihak berwenang, kemudian resync read-only/draft baru. Laporan menyajikan riwayat kasus/snapshot scope terkait; export, koreksi approved dan distribusi laporan belum tersedia.

Data/scanner/SAP sintetis hanya dalam isolated Testing QA berlabel, bukan bank/SAP live. Runtime memerlukan scanner aktual dan endpoint/credential/CA/IP allowlist, worker dan scheduler. Batas:100 alokasi/kasus,15 baris bank/kandidat per halaman,100 selector snapshots/accounts,50.000 baris jurnal total per snapshot yang dibaca engine,10.000 entity per sync object. GL account Currency harus eksplisit sama (all-currencies/unknown diblokir); FX/cross-currency belum memiliki bukti kurs. Full-history closing tidak tersedia bila riwayat tidak masuk window sync366 hari. Tidak ada klaim load100k atau kesiapan production.

Mata uang lokal company harus dikonfirmasi saat setup SAP Testing dan dikonfigurasi server melalui FAROS_SAP_LOCAL_CURRENCIES_JSON, contoh struktur {"source_id":"ISO"}. Nilai kosong memblokir interpretasi LC. JE FCCurrency eksplisit memakai FCDebit/FCCredit, bukan Debit/Credit lokal. Tidak ada default IDR. Konfigurasi master bukan bukti live; UAT metadata tetap wajib.


##13Desember2026 - Snapshot besar dan katalog alokasi

Jika Matching menyiapkan bukti snapshot besar, biarkan tab terlihat. Pemuatan menunggu worker secara terbatas; pilihan alokasi tetap tersedia setelah timeout/retry. Persiapan pertama dapat memerlukan beberapa menit, lalu katalog terverifikasi dimuat dari cache. Refresh Ctrl+F5 untuk perbaikan terbaru. Semua dokumen tetap tersedia melalui filter dan pagination; Matching sementara tetap berbeda dari approval final. Panduan lengkap: [BANK_SNAPSHOT_AND_CATALOG_RECOVERY](BANK_SNAPSHOT_AND_CATALOG_RECOVERY.md).
