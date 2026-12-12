> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Panduan pengujian penuh FAROS

Panduan ini adalah siklus UAT bisnis Testing yang diminta pengguna pada17November2026. [Checklist aktif](../../testing/FAROS_UAT_CHECKLIST.md) memuat langkah, hasil harapan dan status tiap ID. [JSON canonical](../../testing/FAROS_UAT_CHECKLIST.json) menjadi sumber status lintas percakapan/sesi Codex. Tidak ada pengujian bisnis baru dijalankan hanya karena panduan ini dibuat.

## Cara membaca status
- **BELUM_DIUJI**: belum ada hasil pengguna yang dicatat untuk siklus UAT penuh ini.
- **SEDANG_DIUJI**: sedang dikerjakan, belum ada kesimpulan.
- **LULUS**: pengguna menyatakan hasil sesuai, dengan catatan/bukti yang tersedia; asal bukti dicatat. Tidak otomatis berarti agen memverifikasi independen.
- **GAGAL**: langkah sudah dicoba tetapi hasil berbeda dari harapan; catat aktual vs harapan.
- **TERTAHAN**: belum dapat dijalankan karena data/koneksi/permission/prasyarat belum siap; tulis kebutuhan pembukanya.

Bedakan tiga hal: desain yang telah diterima, tes teknis historis, dan UAT pengguna. UI01–06 sudah diterima secara visual. Delivery terakhir membuktikan82tes/491assertions serta13pemeriksaan browser untuk scope mode satu akun/consumer terkait, dengan data sintetis pada browser. Ini bukan bukti seluruh sistem sudah sesuai kebutuhan bisnis atau SAP live. Saat checklist dibuat,67kasus fungsional dimulai BELUM_DIUJI;1penerimaan visual dicatat terpisah. Tidak menjumlahkan suite historis yang saling overlap.

CSV pengguna terakhir tercatat: import1cf8ae3b,259baris,parsing100%,validasi100%13/13,submitted,0approved snapshots. Status ini adalah checkpoint delivery sebelumnya; jika pengguna sudah melakukan tindakan sejak itu, gunakan keadaan layar aktual dan catat hasil baru. EICAR nyata yang menghasilkan exit1ClamAV masih belum tervalidasi karena fixture dihapus Defender; pengujian kontrak infected bukan pengganti hasil nyata. Data/koneksi SAP dan Gmail UAT nyata perlu dibuktikan, bukan diasumsikan dari mockup atau source tersimpan.

## Persiapan dan paket data
1. Gunakan akun existing super_user pada aplikasi127.0.0.1:8871. Bila belum berjalan, PowerShell root: `powershell -ExecutionPolicy Bypass -File .\START_FAROS_APP.ps1`. Jangan seed/reset/migrate:fresh atau upload ulang CSV existing untuk sekadar membuka preview.
2. Pilih perusahaan dan **FAROS · Testing · semua sumber → Terapkan Global**. Untuk pengujian SAP tunggal pilih sumber **SAP [CompanyDB] · Testing** yang tepat. **Fixture lokal (SIMULASI)** hanya contoh UI; approval operasional tidak diuji di sana. Pilihan Production bukan bagian siklus ini.
3. Pastikan role super_user mempunyai mode satu akun aktif, izin action dan Company Access untuk perusahaan yang diuji. Pengaturan khusus: Otorisasi & Audit → Roles → super_user → Pengujian dengan Satu Akun. Maker→reviewer→approver tetap tiga tahap berurutan, dapat menggunakan akun sama di Testing.
4. Siapkan CSV existing dan sumber aslinya, CSV Testing valid baru, salinan CSV dengan saldo salah/tanggal ambigu, XLSX normal, PDF teks dan PDF scan bila ingin OCR. Gunakan berkas uji terpisah; jangan mengubah sumber original atau snapshot approved.
5. Untuk uji angka Bank/AR/AP/WC: perlu sumber SAP Testing yang dapat diakses, snapshot periode/histori yang cukup, GL rekening benar/currency, invoice/payment/credit/jurnal pembanding. Source tersimpan atau Test Koneksi sukses saja belum menyediakan snapshot transaksi.
6. Untuk transfer/funding/Holding: perlu dua rekening/company yang sesuai, hak kedua pihak, bukti mutasi dua sisi, clearing AP/manualIR dan konfigurasi GL Holding bila menguji atribusi AP. Funding proposal tidak menciptakan bukti transfer.
7. Gmail memerlukan konfigurasi OAuth/consent mailbox Testing. Pengujian gangguan worker/scanner perlu jendela teknis tersendiri; jangan menghentikan layanan saat pengguna lain menguji upload. Pengujian EICAR diserahkan ke pengujian keamanan terkontrol tanpa mematikan proteksi host.

## Jalur yang disarankan
**Jalur utama:** AW → AD-01/02 → SP → RK → BK → AR/AP → WC → LP → DB → AK. Ini urutan ketergantungan, bukan menu/fase baru.

**Mulai sekarang tanpa menunggu SAP:** AW-01–04, AD-01/02, RK-01–10 terutama CSV existing, serta pemeriksaan navigasi/empty state Laporan/Dashboard. Jangan memberi LULUS pada nominal SAP/rekonsiliasi hanya karena tampilannya bagus. AD-03 (mode off) dan RK-12 (gangguan scanner/worker) dikerjakan setelah jalur utama atau pada jadwal terpisah.

**Bila SAP belum siap:** SP-02/03 dan jalur angka SAP di Bank/AR/AP/WC ditandai TERTAHAN setelah kendala dikonfirmasi. Kebutuhan: akses jaringan/VPN, konfigurasi sumber read-only, test berhasil, sync periode lengkap, master rekening/GL sesuai dan bukti eksternal. Jangan mengisi data contoh ke database operasional untuk membuat checklist hijau.

## Tahapan setiap menu

### 1. Awal dan sumber global — AW-01–04
Login → pilih scope Testing → buka semua menu. Pastikan navigasi menampilkan konteks benar dan tidak kembali diam-diam ke simulasi. Form tab lama setelah sumber berubah harus dimuat ulang. Catat403atau500dengan menu/langkahnya;403yang disengaja pada uji tanpa hak adalah hasil benar,403tak terduga saat jalur utama perlu diperiksa aksesnya.

### 2. Otorisasi & Audit — AD-01–05
Roles → super_user → cek mode; Pengguna → akses efektif; Menu Permissions/Action Permissions → bandingkan hak; Company Access → view+approve perusahaan terkait. Jangan mengubah grant umum sendiri untuk mengatasi kendala. Mode satu akun tidak mengganti aturan admin konfigurasi umum. Approval Matrix: cukup periksa existing; publikasi policy draft sendiri tetap membutuhkan publisher independen dan bukan bagian pengecualian finansial. Setelah tindakan uji, lihat Audit Trail dan verifikasi chain. Uji mode off pada dokumen baru yang belum approved, lalu pulihkan aktif.

### 3. Koneksi SAP & Sync — SP-01–05
Data Source → pilih existing → cocokkan company/CompanyDB/Testing → Test Koneksi → Sync Periode → Riwayat. Simpan bukti metadata/jumlah/coverage yang aman. Jika gagal, catat pesan tanpa credential dan hentikan hanya jalur yang bergantung padanya. Uji resync sesudah snapshot laporan dibuat: arsip lama tidak berubah dan data tidak dihitung ganda. SAP tetap read-only; perbaikan dokumen sumber dilakukan lewat prosedur resmi di luar FAROS.

### 4. Rekening Koran — RK-01–12
Upload Manual: pastikan rekening tersedia. Riwayat: buka CSV1cf8ae3b, jangan upload lagi terlebih dahulu. Cocokkan259baris/tanggal/currency/debit/kredit/saldo ke sumber. Parsing100% dan validasi13/13adalah pemeriksaan sistem, bukan persetujuan bisnis Anda. Review & Approval: Review Bukti dahulu → Approve for Reconciliation sesudahnya dengan super_user yang sama. Refresh tidak boleh menduplikasi snapshot. Approval menyiapkan data untuk rekonsiliasi; belum Bank Matched.

CSV valid baru menguji seluruh otomatisasi dari upload→karantina→scan→clean→parse→validasi→auto Submit Review100/100. Gunakan salinan invalid terpisah untuk membuktikan sistem menahan yang salah. XLSX diuji pada Spreadsheet Mapping, PDF pada PDF OCR Review; mapping otomatis CSV tidak menjanjikan pengenalan semua format XLSX/PDF. Gmail Email Inbox diuji hanya setelah consent siap. Retry scan menunggu penyebab teknis diperbaiki; file tidak boleh diteruskan dengan flag CLEAN manual.

### 5. Rekonsiliasi Bank — BK-01–08
Matching: pilih rekening/snapshot/cut-off → pilih Bank Transaction → cocokkan Matching Candidates dan SAP Documents → isi alokasi penuh/parsial/multi-invoice → Simpan Draft → Submit → Review → Approve FAROS. Cocokkan Remaining Difference dan sisa kapasitas. Coba over-allocation pada data uji lain; harus ditolak. Selisih & Issue harus menjelaskan kasus belum cocok. Bank-to-GL memerlukan statement berakhir di cut-off dan coverage SAP memadai; tanpa baseline jangan berharap angka balanced. Transfer memerlukan dua sisi matched, nominal/currency sama dan hak kedua pihak. Tab Laporan harus sama dengan hasil kasus.

### 6. Rekonsiliasi AR — AR-01–05
Invoice → Incoming Payment → Credit Memo → Alokasi → Aging & AR-to-GL. Gunakan customer/currency/controlGL/cut-off konsisten. Cocokkan invoice, satu payment ke beberapa invoice, credit dan sisa. Simpan draft review→submit→review→approve. Invoice lunas harus berasal dari bukti alokasi sumber, bukan Bank Matched atau approval. Aging/historis yang belum terbukti tetap Unknown, bukan0.

### 7. Rekonsiliasi AP — AP-01–06
Tagihan → Outgoing Payment → Credit Memo → Alokasi → Aging & AP-to-GL. Proses seperti AR dengan arah pembayaran/vendor yang benar. Atribusi pembayaran Holding berada pada Alokasi: hubungkan AP anak dengan manualIR/Due-to-Holding dan bankoutflowHolding yang sudah matched. Periksa referensi/currency/kapasitas/hakduaCompany. Atribusi tidak membayar tagihan sekali lagi; berbeda dari proposal Funding Holding pada WC.

### 8. Working Capital & Budget Mingguan — WC-01–11
Ringkasan/Saldo Cut-off: pastikan verified benar-benar berbukti. Budget Mingguan: isi baseline dan reserve→approve. Rencana AR/AP: pilih invoice/tagihan reviewapproved, nominal/tanggal/probabilitas→pastikan tidak melebihi kapasitas. Forecast: hitung manual saldoawal+AR−AP+fundingeligible, saldo minggu berikutnya, reserve/freecash/shortfall. Reforecast: buat revisi, baseline awal tetap utuh. Budget vs Actual: klasifikasikan mutasimatched melalui workflow; minggu historis perlu coverage lengkap, minggu berjalan tidak otomatis actual0. Funding Holding: draft tidak masukforecast, proposalapproved belum kasnyata. Realisasi harus memakai transferduaSisi dari Bank yang benar-benar terjadi di luar FAROS; uji pembatalan sisa di proposal terpisah. LaporanWC: simpan snapshot dan cocokkan lineage/versinya.

### 9. Laporan — LP-01–05
Buka enam tabBank/AR/AP/WC/Konsolidasi/Audit&Closing; pilih scope, periode dan currency, Terapkan Filter. Bandingkan ke modul asal dan drill-downBukti&tindaklanjut. Simpan Snapshot→bukaRiwayat→EksporExcel/PDF/Cetak. Buka file sungguhan; cocokkan scope/tanggal/nilai/unknown/decimal, bukan hanya notifikasi unduh. Konsolidasi satu currency; jangan menganggap ada konversi FX/statutoryelimination otomatis. Snapshot tetap saat source direfresh, tetapi akses sekarang tetap diperiksa.

### 10. Dashboard Keuangan — DB-01–03
Sesudah data modul tersedia, buka Dashboard operasional dan samakan scope/periode. Bandingkan BankDifference, AROutstanding, APOutstanding, ProjectedCash dan BudgetMingguan ke laporan. Periksa cashflowchart, progressBank/AR/AP, ClosingReadiness, Alert&TindakLanjut, AktivitasTerbaru, desktop/mobile serta loading/error/empty. Bila data belum cukup, tampilan Unknown adalah hasil yang benar; grafik contoh bukan bukti hasil bisnis.

### 11. Akhir — AK-01–03
Telusuri satu dokumen dari sumber sampai laporan/dashboard, cek audittiapTahap serta bukti negatif akses. Daftar seluruh GAGAL/TERTAHAN berikut langkahpembuka; ulangi hanya kasus terdampak setelah perbaikan. Penerimaan bisnis oleh pengguna dicatat eksplisit. UAT bukan izin deploymentProduction atau membuka fase berikutnya.

## Uji paralel tanpa kehilangan konteks
- KelompokA: RekeningKoran. KelompokB: SAP/AR/AP setelah snapshotada. KelompokC: UI/navigasi/Laporan; pengujian angka menunggu modul asal. KelompokD: WC setelah cut-off/bank/AR/AP siap. Pengujian paralel mengikuti dependensi, bukan berarti semua dapat langsung selesai.
- Gunakan dokumen/ID/rekening uji berbeda untuk skenario mutasi; jangan dua penguji mengubah kasus yang sama. Jangan approve kasus yang sedang dipakai untuk tes negative/stale di tablain.
- **Sumber global dibagi per sesi browser.** Untuk company/source berbeda gunakan profilbrowser/sesiterpisah, misalnya browser lain atau profil baru dengan login super_user yang sama. Beberapa tabincognito pada profil yang sama biasanya tetap berbagi sesisatuSamaLain; jangan menganggap tiap tab sesi mandiri.
- Tab lama bisa ditolak karena versi/konteks; catat sebagai kontrol yang diharapkan bila sengaja diuji, refresh sebelum jalur normal. Gangguan worker/scanner dan perubahan role memengaruhi penguji lain sehingga dijadwalkan, bukan dijalankan bersamaan.
- Setiap pesan hasil cukup menyebut ID, company/source alias, periode, IDdokumen/prefix, harapan, aktual, dan bukti yang aman. Jangan kirim password/token/fullbanknumber atau data customer.

## Memanggil dan memperbarui checklist
Ketik **“checklist pengujian”** untuk menampilkan ringkasan terbaru, tabel status per menu, ID gagal/tertahan beserta tindakan berikutnya, serta tautan ke daftar lengkap. Agen harus membaca JSON canonical pada saat itu. Untuk meminta detail gunakan **“checklist pengujian Rekening Koran”** atau **“lanjut RK-04”**.

Contoh hasil yang dapat langsung dicatat:
- `RK-02 LULUS — preview259baris, parsing100%,validasi100%.`
- `RK-04 LULUS — Review Bukti berhasil dengan super_user, status reviewed.`
- `BK-01 TERTAHAN — belum ada snapshot SAP periode yang sama.`
- `LP-04 GAGAL — Excel tidak terunduh; pesan layar ..., company ..., snapshot prefix ... .`

“Sudah oke” yang jelas merujuk satu ID dapat menjadi penerimaan IDitu; jangan menafsirkan sebagai seluruh menu/fullUATlulus. Hasil dilaporkanpengguna diberi asalbukti penggunadan tidak diklaim sebagai verifikasiindependen. Pada update: baca ulang revision terbaru→ubahIDterkait→catatwaktu/asalbukti/alasan→incrementrevision→render ulangMarkdown. Jangan menimpa catatan pengujian paralel. Perbaikan kode setelah temuan mengikuti standinginstruction: cek menu berubah dan yang punya dependensi konkret, tidak menjalankan ulang semuanya tanpa alasan.
