# Rekonsiliasi AR/AP - Bank

Status: IMPLEMENTED pada source lokal, belum deploy.

## Jalur cache per halaman dan versi data — 30 Desember 2026

O(1) bukan batas seluruh rekonsiliasi: membentuk/memverifikasi dataset tetap minimal O(N), pencarian substring baru memindai hasil, dan jumlah hasil menentukan biaya ekspor. Jalur halaman yang sudah disiapkan kini membaca satu payload halaman terenkripsi (15/25/50 baris), tanpa dekripsi, filter atau sort seluruh dataset. Halaman lain untuk filter yang sama dipersiapkan pada pembentukan pertama. Actor, izin, sumber, periode, mata uang, pencarian, status, ukuran halaman serta versi data tetap membedakan key; paginator/link dibangun ulang pada request aktif. Halaman yang terlalu besar untuk batas cache existing tetap memakai jalur aman semula.

Migrasi `2026_12_30_000001_add_invoice_bank_read_versions` menambahkan metadata versi invalidasi, bukan read model keuangan baru. Trigger INSERT/UPDATE/DELETE pada 19 dependensi meningkatkan versi sumber, perusahaan atau global dalam transaksi yang sama. Perubahan namespace OLD dan NEW keduanya membatalkan cache; event tampilan tidak meningkatkan versi audit. Versi tidak boleh dihapus, dipindah key, direset atau melompat. Kontrak instalasi dibekukan pada migrasi; aplikasi kembali ke digest penuh bila kontrak atau guard SAP belum lengkap. Lookup versi memakai empat key PK, independen dari jumlah invoice/mutasi; kompleksitas B-tree bergantung jumlah scope, bukan riwayat transaksi. Pemeriksaan izin dan hash berkas privat tetap dijalankan: ini bukan klaim semua I/O halaman O(1).

Data dictionary: tabel `invoice_bank_read_versions`; `scope_key VARCHAR(80) PRIMARY KEY` menyimpan `source:<id>`, `company:<id>`, `global` atau marker kontrak; `revision BIGINT UNSIGNED` menyimpan urutan monoton. Tidak ada FK atau salinan nominal/PII; namespace valid tetap ditentukan pembaca sumber/izin existing. Trigger memakai hak migrator seperti guard existing; runtime memerlukan SELECT metadata dan tidak memerlukan DDL. Migrasi memerlukan CREATE TABLE/TRIGGER dan DROP TRIGGER pada database aplikasi. Install saat maintenance karena DDL mengambil metadata lock. Down melepaskan trigger dan tabel metadata saja; pembaca otomatis kembali ke digest penuh. Cache terverifikasi lama tidak dipakai lintas mode versi.

Migrasi disiapkan di kode lokal; belum diterapkan pada database bersama saat dokumentasi ini ditulis. Tanpa migrasi, cache halaman tetap aktif, tetapi pemeriksaan perubahan database masih memindai digest existing. Tidak ada proses matching, analisis baru, perubahan pasangan/approval, atau migrasi aktif otomatis ketika membuka halaman.

Verifikasi kode: 46 unit test / 178 assertion lulus tanpa DB QA. Tes memastikan pagination siap tidak membaca dataset penuh, cache berubah saat revisi berubah, periode/izin terpisah, empat key versi tetap, kontrak instalasi sama dan fallback aman. Pengujian ini belum membuktikan eksekusi trigger MySQL pada database aktif; penerapan dan pemeriksaan runtime versi merupakan langkah operasional tersendiri.

## Pembacaan snapshot dan kejelasan nominal — 30 Desember 2026

AR/AP–Bank mengaktifkan batch berdasarkan ukuran fisik tiap payload dari preflight existing. Satu dokumen besar dipisahkan dari dokumen kecil; urutan manifest, hash dokumen/publikasi, batas baris dan anggaran buffer tetap diperiksa. Ukuran yang tidak diketahui memakai satu baris. Format snapshot legacy tetap memakai pembacaan semula. Opsi ini hanya diaktifkan oleh `InvoiceBankSourceContext`; matching dan analisis AR/AP tidak mengaktifkannya. Baris GL untuk publikasi/cutoff yang sama digunakan ulang selama pembacaan rekening tersebut. Tidak ada perubahan schema, worker, alokasi atau data SAP.

Probe native Laravel/Blade dengan database aktif READ ONLY menghasilkan 430 query pada pembacaan pertama, dibanding 804 query sebelumnya (turun 46,5%). Sampel waktu pertama 18,05 detik dibanding 29,84 detik; pengukuran jalur lama untuk parity berikutnya 33,59 detik menunjukkan variasi DB. Cache/pagination tetap 51 query, 0,28–0,49 detik pada sampel. Seluruh 1.025 baris dataset mempunyai hash keluaran identik antara batch lama dan baru; 120 baris memenuhi filter periode uji. Semua respons HTTP 200, tanpa issue dan tanpa DML. Ini pemeriksaan lokal dengan database terhubung, bukan benchmark HTTP server 248; cold read masih dipengaruhi ukuran publikasi dan beban database. Tidak menjanjikan cold read di bawah satu detik.

43 unit test / 167 assertion lulus tanpa DB QA. Cakupan meliputi batas byte/baris, urutan dan duplikasi manifest, metadata ukuran hilang, hash canonical, alokasi neto, relasi lintas bulan, cache/izin dan pembayaran gabungan. Lint PHP dan Pint terarah diperiksa. Modal sekarang membedakan **Alokasi Bank–GL** dari **Aplikasi SAP ke invoice ini**: satu IP/OP dapat membayar beberapa invoice, sehingga total mutasi/GL bukan nominal pembayaran untuk masing-masing invoice. Nominal aplikasi tetap berasal dari `PaymentInvoices` yang sudah dibaca dan diverifikasi; tidak menambah query atau membuat pembagian berdasarkan tebakan.

Rollback: nonaktifkan argumen `adaptiveBatches` pada `InvoiceBankSourceContext`, lalu pulihkan patch pembaca dan label. Hasil cache otomatis dibangun ulang saat fingerprint kode berubah. Tidak ada rollback database, histori atau matching.

## Alokasi manual dengan arus berlawanan — 29 Desember 2026

Pembaca pasangan menghitung kapasitas mutasi dari **neto** seluruh kaki alokasi manual yang sudah diverifikasi. Kaki jurnal dengan arah berlawanan menjadi pengurang; kapasitas setiap GL tetap diperiksa dari nominal bruto. Pemeriksaan kapasitas mutasi dilakukan setelah seluruh kaki dibaca agar urutan baris tidak mengubah hasil. Pasangan otomatis tanpa bukti alokasi manual tetap harus searah.

Perbaikan ini menangani pesan umum “pasangan atau dokumen bank belum dapat diverifikasi” ketika alokasi neto sah sebelumnya ditolak sebagai `BANK_CAPACITY_EXCEEDED`. Tidak mengubah pasangan, reservasi, status, approval, atau data SAP. Verifikasi: 29 unit test / 101 assertion lulus tanpa DB QA, termasuk neto dua arah, urutan kaki, kelebihan kapasitas dan arah jurnal yang tidak sesuai. Pemeriksaan data operasional memakai transaksi READ ONLY.

## Pemeriksaan saldo dan pemuatan daftar — 29 Desember 2026

Daftar sekarang menampilkan nilai invoice, outstanding SAP, Open/Closed dan hasil pemeriksaan. **Selesai** memerlukan invoice Closed, saldo SAP terverifikasi nol, serta alokasi penuh pada baris Bank–GL yang berelasi. Kelengkapan komponen kas pembayaran dipakai sebagai pemeriksaan tambahan bila tersedia; field opsional yang belum diunduh tidak membatalkan pasangan Bank–GL yang sudah terbukti penuh. Alokasi parsial tetap perlu diperiksa. Status ini adalah penjelasan hasil baca, bukan approval atau posting SAP baru.

Invoice Open dengan outstanding positif tetap ditandai **Masih outstanding**, sekalipun sudah memiliki relasi bank. Pembayaran yang telah masuk pada PaidToDate tidak dikurangi lagi dari saldo sumber. DP tidak dikurangi dua kali dari nilai neto SAP. Closed dengan saldo tidak konsisten, saldo tidak diketahui, detail invoice hilang, Open bersaldo nol dan belum adanya bukti bank mempunyai pesan tindak lanjut berbeda. Modal menyediakan akses ke invoice AR/AP atau Matching Bank existing.

`InvoiceBankResolution` memakai algoritma saldo native ArPortfolio/ApPortfolio. Aplikasi pembayaran pada invoice dideduplikasi menurut identitas pembayaran, sehingga satu pembayaran dengan beberapa GL atau beberapa invoice tidak menggandakan nilai pelunasan. Outstanding yang tidak terbukti tetap kosong. Tanggal saldo per invoice tetap ditampilkan, termasuk ketika publikasi GL lebih baru daripada publikasi invoice.

Satu pembacaan publikasi penuh melalui `InvoiceBankSourceContext` dipakai bersama selama request oleh AR, AP dan rekening bank. Hasil pemeriksaan lengkap disimpan memakai komponen cache file terenkripsi dan terkompresi existing (batas 4 MiB JSON / 512 KiB terkompresi). Cache terikat actor, izin, sumber, database, environment, periode, mata uang, versi kode dan data. Hak/sumber diperiksa ulang pada setiap GET. Identitas membaca digest baris mutable lengkap, generasi SAP yang dilindungi migrasi, audit relevan dan file sumber; skema lama tetap memakai fingerprint sumber. Tidak ada cache untuk tindakan matching/approval.

Pagination, pencarian, jenis invoice dan filter hasil pemeriksaan menyaring hasil yang sama tanpa memverifikasi ulang payload snapshot saat versi tetap. JavaScript mengganti isi workspace melalui satu GET, menjaga sidebar/header, URL dan posisi halaman. Kegagalan mempertahankan data sebelumnya; respons sumber lama dibuang. Tidak ada data keuangan pada localStorage/sessionStorage baru. Ukuran yang melampaui batas cache tetap mengikuti pembacaan aman; persempit scope untuk volume tersebut.

Menu tersendiri pada grup Rekonsiliasi, sesudah Rekonsiliasi AP dan sebelum Closing. URL `/workspace/ar-ap-bank` memakai registry, sidebar, header, picker periode, sumber global dan dialog FAROS existing. Modul AR dan AP sebelumnya tetap memakai implementasinya sendiri.

## Periode dan hubungan dokumen

Periode header menyaring **tanggal mutasi bank**, bukan tanggal invoice. Invoice bulan lain tetap ditampilkan bila memiliki relasi sumber ke pasangan bank pada periode tersebut. Pilihan periode modul ini tidak menimpa preferensi periode invoice pada workspace AR/AP lama.

Tampilan awal memakai **Ada pasangan bank pada periode**. Daftar, jumlah hasil dan KPI hanya menghitung dokumen dengan pasangan mutasi dalam periode header. Tanggal di bawah nomor dokumen diberi label **Tgl invoice** agar tidak tertukar dengan periode mutasi. Pilihan semua keterkaitan, pasangan di luar periode, belum ditemukan, rujukan perlu diperiksa dan bukti belum lengkap tetap tersedia melalui filter existing. Perubahan filter daftar menggunakan hasil terverifikasi/cache yang sama; tidak menjalankan matching baru.

Verifikasi perubahan default: 30 unit test / 124 assertion lulus tanpa DB QA, termasuk pergantian periode, invoice bulan sebelumnya yang dibayar pada periode aktif, cache periode terpisah, scope KPI/daftar serta akses eksplisit ke status lain. Pembacaan halaman native dilakukan READ ONLY; tidak menjalankan matching atau mengubah alokasi.

Pembaca memakai hasil Bank - JE/GL dan alokasi terverifikasi yang sudah tercatat. Identitas invoice ditelusuri melalui pembayaran, DP yang ditarik ke invoice, credit memo berbasis invoice dan JE asal invoice. Kesamaan nominal atau customer/supplier saja tidak membuat pasangan baru. Referensi manual JE dan Internal Reconciliation yang belum membuktikan jalurnya ditampilkan untuk pemeriksaan, bukan dianggap pelunasan.

Jika detail invoice belum tersedia, baris rujukan tetap ditampilkan dari identitas yang tercatat pada JE/pembayaran: jenis AR/AP, DocNum bila tersedia, atau DocEntry bila hanya identitas internal yang diketahui. Nomor referensi bebas JE tidak diubah menjadi DocNum. Tanggal, nominal dan nama mitra yang tidak tersedia tidak ditebak. Satu pembayaran dapat mengacu ke beberapa invoice; nominal bank tidak dijumlahkan sebagai pelunasan masing-masing invoice.

Status membedakan pasangan pada periode aktif, pasangan di luar periode, belum ditemukan, rujukan perlu diperiksa, bukti belum lengkap dan pembatalan. Bukti yang gagal diverifikasi tidak diam-diam dianggap tidak memiliki pasangan. Hasil tidak mengubah status pelunasan AR/AP, approval, alokasi, kandidat atau hasil matching.

## Akses dan cara memakai

Pengguna memerlukan `bank.match.view` dan `ar.view` atau `ap.view` pada BU yang sama. Pembacaan tetap dibatasi company, source, environment, company_db, rekening dan mata uang. Hak diperiksa ulang saat data dimuat.

1. Buka Rekonsiliasi AR/AP - Bank dan pilih periode mutasi melalui header.
2. Pilih jenis invoice, keterkaitan bank, atau cari nomor invoice/DocEntry/JE. Sumber lokal dibatasi oleh sumber global yang aktif.
3. Klik nomor invoice/rujukan untuk membuka detail yang sudah dirender; tidak ada permintaan baru hanya untuk membuka modal.
4. Tautan mutasi dalam modal membuka Matching pada rekening, transaksi dan tanggal terkait.

Tab **IP/OP Otomatis** memakai periode mutasi dari header. FAROS memilih rekening berizin dengan rekening koran approved terbaru yang tumpang tindih dengan periode tersebut. Pilih rekening lain dan klik **Periksa temuan** untuk membaca temuan dari snapshotnya. Draft, review, dan approval memakai izin FAROS. Pembatasan CompanyDB SAP dummy `Z` berlaku pada pengiriman API. [Alur pembayaran](../business-process/payment-workflow.md#usulan-ipop-dari-temuan)

Panel **Riwayat IP/OP Terkonfirmasi SAP** menampilkan konfirmasi final yang disimpan dari hasil API. Penelusuran invoice, mutasi, nominal, dan JE memakai bukti pada usulan yang terikat ke konfirmasi. Pilihan periode untuk panel ini mengikuti waktu konfirmasi API. [Riwayat pembayaran](../business-process/payment-workflow.md#riwayat-ipop-terkonfirmasi-sap)

## Implementasi dan batasan

`InvoiceBankWorkspace` menangani akses, cache hasil dan pagination; `InvoiceBankExistingPairs` memverifikasi pasangan tercatat; `InvoiceBankRelationGraph` menyatukan identitas dokumen. Controller merender kerangka halaman lebih dahulu lalu melakukan satu GET untuk data. Tidak ada job matching/analisis/sinkronisasi yang dijalankan oleh halaman ini, migrasi baru, penambahan dependency atau perubahan `.env`.

Publikasi terakhir dan publikasi asli hasil matching tetap diverifikasi. Cakupan mengikuti bukti yang tersimpan; invoice/relasi yang tidak pernah ditarik dan tidak memiliki identitas rujukan tidak dapat direkonstruksi. Identitas tersedia dapat ditampilkan meskipun rincian belum diunduh.

Probe lokal READ ONLY menghasilkan HTTP 200 tanpa DML. Sampel kerangka 100 ms; halaman kedua dari cache 217–232 ms dan 51 query, dibanding pembacaan semula 811 query. Cold build baru 380 query, sekitar 3,8–13,5 detik pada sampel lokal; akses pertama setelah perubahan sumber tetap memerlukan autentikasi bukti. Ini bukan SLA satu detik atau pengukuran server produksi. Screenshot finansial tetap privat di TEMP.

Verifikasi terbaru bersama Dashboard: 150 tes / 540 assertion lulus. Chrome terisolasi pada 1366/1024/375 px memeriksa hydration, pagination satu GET tanpa reload shell, baris berubah, modal, kegagalan pagination dan sumber berubah. Pengujian browser memakai replay HTML native READ ONLY, bukan transaksi operasional server. Tidak memakai DB QA. [Hasil perbaikan](../reviews/invoice-bank-dashboard-refinement-2026-12-29.md).

Rollback: lepaskan entri registry dan ekstensi navigasi/period/layout terkait modul, controller, tiga pembaca dan aset/view modul ini. Pertahankan perubahan Dashboard terpisah dan seluruh data/alokasi yang sudah ada. Tidak ada rollback database.
