> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Panduan workspace kas mingguan

Menu: **Working Capital & Budget Mingguan**, mode Operasional. Lakukan Ctrl+F5 setelah pembaruan. Sembilan tab menggunakan halaman existing; data ilustrasi screenshot tidak menjadi data perusahaan.

## Mulai dan pilih sumber

1. Pada toolbar global pilih lingkungan yang benar. Untuk rencana lintas perusahaan pilih **FAROS · Testing · semua sumber**, lalu Terapkan Global. Pilihan global berlaku sama untuk tampilan, pembacaan data dan penyimpanan. Pilih Perusahaan SMA + SAP SMA Testing lalu Terapkan Global untuk scope SMA saja; pilihan tetap berlaku saat refresh atau pindah tab. Untuk konsolidasi, pilih Semua yang diizinkan + FAROS · Testing · semua sumber, lalu Terapkan Global. Filter lokal hanya mempersempit pilihan global; tidak dapat memperluasnya. Jangan menggunakan sesi browser yang sama untuk dua sumber pengujian paralel.
2. Pilih perusahaan (semua atau satu), rekening fokus, tanggal cut-off aktual, Senin minggu W+1, dan currency. Cut-off harus sebelum awal minggu, maksimal tujuh hari sebelumnya. Jangan mencampur currency. Semua rekening aktif dalam scope tetap masuk konsolidasi; rekening fokus menentukan draft yang diedit.
3. Saldo native invoice merupakan posisi saat snapshot diambil. Sumber yang as-of-nya setelah akhir minggu rencana tidak boleh dipakai membuat rencana historis; pilih minggu berjalan/W+1 dan bukti cut-off yang tepat.
4. Pastikan sinkronisasi SAP dan analisis AR/AP terbaru selesai. Daftar invoice memakai mirror MySQL terverifikasi, tanpa request SAP ketika user memilih invoice. Sumber yang berubah, analisis belum selesai, atau hak yang dicabut harus diperbaiki dahulu.

## Saldo Cut-off

Pilih rekening, Validasi, Simpan Draft atau Submit Cut-off. Validasi membaca closing asli/prefix tanggal yang dapat dibuktikan oleh statement approved. Kandidat tanggal lama terpisah; saldo belum terbukti tetap kosong, tidak menjadi nol. Unggah Statement dan Edit / Review Saldo Sumber membawa pengguna ke alur Rekening Koran existing (scan, parse, koreksi staging, review/approval). Tidak ada edit langsung saldo SAP atau overwrite statement approved.

Daftar Draft & Review Cut-off menyediakan dokumen per rekening. SPV masuk pada dokumen submitted, lakukan Review SPV; Manager menyetujui dokumen reviewed. Snapshot cut-off terjaga sebagai histori. Submit batch diulang dengan request yang sama tidak menghasilkan dokumen tambahan. Batch yang memuat saldo tidak terbukti dibatalkan secara atomik; pilih rekening valid dahulu.

## Rencana AR dan AP

Invoice awalnya tidak dipilih. Cari/filter due date, centang invoice, isi nominal parsial, tanggal dalam minggu rencana, probabilitas AR, prioritas AP, PIC dan catatan. Rekening target/sumber adalah rekening fokus. Untuk rekening lain ganti fokus dan gunakan draft terpisah. Klik dokumen untuk membaca rincian pada rekonsiliasi AR/AP existing.

Perubahan tersimpan otomatis setelah jeda singkat. Tunggu **Draft tersimpan** sebelum menutup browser. Pilihan tetap ada ketika filter, pagination, atau tab berubah; daftar Terpilih menunjukkan pilihan tersimpan. Jumlah seluruh komitmen invoice lintas rekening/minggu tidak boleh melebihi native outstanding. Versi draft yang lebih kecil tidak membebaskan komitmen approved. Maksimal 500 invoice per versi/rekening; halaman invoice menampilkan 15 baris.

Rencana tidak menyatakan invoice lunas. Probabilitas hanya menghasilkan simulasi weighted AR terpisah; forecast nominal memakai jumlah terpilih utuh.

## Budget Mingguan dan biaya

Tambah Biaya membuka form kategori, deskripsi, nominal tanpa pemisah ribuan (contoh `12500.125`), tanggal, prioritas, PIC/catatan dan konfirmasi non-AP. Edit/hapus hanya memengaruhi draft; versi sebelumnya tersimpan. Invoice AP harus dipilih pada Rencana AP, tidak dimasukkan lagi sebagai biaya. Rekening sumber mengikuti rekening fokus. Bukti pembayaran actual diperiksa melalui alur bank; attachment tambahan tidak diwajibkan oleh kontrak default ini.

Tetapkan minimum cash secara eksplisit, termasuk `0` hanya jika kebijakan Finance memang mengizinkan. Setelah semua pilihan selesai, centang konfirmasi kelengkapan. Perubahan berikutnya membatalkan konfirmasi itu. Simpan Draft atau Ajukan Review. Opening yang missing, reserve kosong, duplikasi, outstanding berlebih, tanggal salah atau sumber stale memblokir submit.

## Review, approval dan revisi

Urutan: DRAFT → SUBMITTED → REVIEWED → APPROVED. Kembalikan dengan Catatan menghasilkan CHANGES_REQUESTED; maker memperbaiki melalui versi draft baru. Tarik Draft menyimpan status WITHDRAWN beserta alasan, tanpa menghapus histori. Maker dan reviewer/approver mengikuti RBAC/approval matrix existing; pengecualian satu akun hanya apabila pengaturan Testing existing secara eksplisit mengizinkan. Admin konfigurasi bukan hak approval keuangan otomatis.

Submitted/reviewed tidak dapat diedit. Approved memiliki snapshot immutable. Budget approved direvisi menjadi versi baru dan harus melewati review/approval lagi; baseline lama tetap dapat dipilih. Revisi budget diperiksa terhadap komitmen funding approved. Funding approved direvisi melalui draft baru dan review/approval ulang, selama belum dipakai distribusi approved atau actual; dependensi itu memblokir revisi dan tidak boleh dihapus diam-diam. Atribusi actual approved immutable; reversal actual belum disediakan. Draft funding dapat dipilih pada tabel untuk diedit atau ditarik; pilih versi terbaru agar tidak konflik.

## Forecast

Per rekening lalu per perusahaan: Ending = Opening + AR nominal − AP − biaya non-AP + funding in − funding out. Reserve dikurangkan untuk free cash. Posisi sebelum dan sesudah funding ditampilkan, termasuk waterfall. Draft diberi status; angka forecast bukan actual atau perintah pembayaran. Saldo parsial ditampilkan beserta coverage dan bukan total grup lengkap. Estimasi penerimaan tidak membuktikan dana tersedia pada tanggal transfer.

## Funding Holding

Administrator menetapkan ID perusahaan holding yang benar dalam `FAROS_HOLDING_COMPANY_IDS`, JSON array, misalnya `[123]` dengan ID konfigurasi nyata. Tidak ada default perusahaan/rekening. Setelah perubahan konfigurasi ikuti runtime config cache/restart existing; tidak perlu migrasi. Tanpa konfigurasi ini form memblokir pengajuan secara jelas.

1. Approve budget semua rekening sumber, holding dan perusahaan penerima dalam currency/week/cut-off yang sama, termasuk reserve dan seluruh biaya.
2. Leg A: pilih perusahaan surplus → rekening holding; nominal, tanggal, mekanisme resmi dan alasan. Capital contribution membutuhkan referensi kebijakan Finance/Legal; tidak dipilih otomatis. Simpan draft, review, approve.
3. Leg B: holding → rekening perusahaan defisit; pilih pool leg A yang sudah approved. Tanggal tidak boleh sebelum leg A, jumlah kumulatif tidak melebihi pool/kebutuhan, sumber tidak boleh overdraw setelah reserve dan komitmen.
4. Periksa ulang Forecast. Funding yang disetujui setelah baseline budget tidak mengubah snapshot budget lama; buat revisi budget dan approve apabila funding perlu masuk baseline resmi baru. Laporan funding terpisah menandai approval/as-of masing-masing leg.

Kapasitas konservatif tidak memakai AR estimasi sebagai kas yang sudah tersedia. Actual pengeluaran tak terencana/overrun mengurangi kapasitas. Currency berbeda dan transfer langsung anak→anak ditolak. Ini planning FAROS; transfer bank dan dokumen SAP tidak dijalankan.

## Budget vs Actual

Pilih rekening dan versi budget approved. Tabel konsolidasi memisahkan budget, subset actual terverifikasi dan variance final. Perbandingan batang adalah visual, bukan bukti kelengkapan. Actual final tetap kosong sampai minggu berakhir, coverage statement tujuh hari lengkap, seluruh mutasi teratribusi, dan closing bank/GL terbukti sama.

Tautkan mutasi bank matched ke invoice/biaya/leg funding, isi nominal dan alasan, lalu review/approve atribusi secara terpisah. AR/AP harus mempunyai hubungan invoice/payment asli; kesamaan nominal/tanggal tidak cukup. Funding harus memiliki transfer berpasangan ke rekening peer. Pemakaian kas yang sama dua kali ditolak. Daftar unfulfilled, overrun, actual belum tertaut dan realisasi di luar minggu tetap terlihat; actual di luar minggu tidak masuk actual minggu yang sedang dibandingkan.

## Ringkasan dan Laporan

Ringkasan mempertahankan konsolidasi saldo existing dan menambahkan rencana mingguan/status/risk lintas perusahaan. Jumlah perusahaan dan rekening dinamis menurut konfigurasi dan akses, tanpa PMO hardcode. Perusahaan tanpa rekening dan rekening missing tidak disamakan dengan nol.

Laporan mempertahankan output legacy. Bagian rencana mingguan menyediakan CSV/print versi approved, ekspor dua leg funding approved per rekening, serta Budget vs Actual dengan provenance/remaining/unmatched/timing. Output mengikuti izin company, currency, minggu, cutoff dan approval. Funding terpisah ditandai as-of; bukan perubahan diam-diam frozen budget. Formula spreadsheet dalam teks disanitasi. Ekspor Konsolidasi Scope menggabungkan baseline pertama atau revisi approved terbaru per rekening, total forecast per perusahaan, dan rekening missing sebagai UNKNOWN; tidak memasukkan draft. Gunakan Print untuk simpan PDF dari browser.

## Pengujian pengguna

Uji di Testing dengan akun yang diberi izin perusahaan dan tindakan: (1) cut-off valid/missing, (2) pilihan AR/AP parsial dan refresh, (3) CRUD biaya, (4) submit/review/approve terpisah, (5) revisi dan konflik dua tab, (6) kontribusi/distribusi holding, (7) pengaitan actual dan penolakan double allocation, (8) ekspor versi. Jangan membuat transfer bank/SAP untuk uji UI. Hasil technical fixture tidak otomatis mengubah checklist UAT bisnis.
