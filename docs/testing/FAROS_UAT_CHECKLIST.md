# Checklist Pengujian FAROS

Revisi 1 | Sumber utama: `docs/testing/FAROS_UAT_CHECKLIST.json` | Environment: Testing

UAT fungsional: 67 kasus; BELUM_DIUJI=67, SEDANG_DIUJI=0, LULUS=0, GAGAL=0, TERTAHAN=0. Visual UI01–06 diterima secara terpisah.

Delivery terakhir:82tes/491assertions dan13browser checks PASS untuk scope terkait mode satu akun; bukan seluruh UAT/live SAP. CSV existing terakhir259rows/100%-100%/submitted/0snapshot approved. EICAR nyata exit1ClamAV belum terverifikasi akibat Defender. SAP/Gmail real-data UAT belum dibuktikan oleh evidence yang dibaca. Tidak dilakukan pengujian runtime ulang pada pembuatan checklist ini.

Panduan lengkap: [alur per menu](../guides/FAROS_UAT_END_TO_END.md). ID stabil; [x] hanya bila UAT LULUS. Kirim hasil seperti `RK-04 LULUS — status reviewed, akun sama; bukti screenshot`. Untuk tes paralel, sertakan ID, company/source, periode dan ID dokumen; tanpa nomor rekening lengkap/kredensial.

## Visual yang telah diterima

Prasyarat: Langsung.

| Cek | ID | Uji / tindakan | Hasil yang harus dilihat | Status UAT / bukti |
|---|---|---|---|---|
| ☑ | UI-01 | **Desain UI-01–UI-06**. Tinjau penerimaan desain pada percakapan sebelumnya. | Desain enam halaman telah dinyatakan sesuai oleh pengguna; bukan bukti seluruh perhitungan/integrasi benar. | LULUS — Penerimaan eksplisit desain UI-01 s/d UI-06 pada percakapan pengguna; terbatas visual. |

## Persiapan, login dan sumber global

Prasyarat: Langsung.

| Cek | ID | Uji / tindakan | Hasil yang harus dilihat | Status UAT / bukti |
|---|---|---|---|---|
| ☐ | AW-01 | **Akses aplikasi**. Jalankan START_FAROS_APP.ps1 bila belum berjalan; buka 127.0.0.1:8871 dan login akun existing super_user. | Dashboard terbuka, tidak ada login loop/500; tidak perlu reset password atau membuat akun baru. | BELUM_DIUJI |
| ☐ | AW-02 | **Pilih scope operasional**. Pada bar atas pilih perusahaan yang diuji dan FAROS · Testing · semua sumber, lalu Terapkan Global. | Nama perusahaan/environment benar; data berlabel operasional, bukan Fixture lokal (SIMULASI). Pilih sumber SAP Testing spesifik bila menguji integrasi. | BELUM_DIUJI |
| ☐ | AW-03 | **Sumber pada tab paralel**. Buka dua tab sesi sama; ubah sumber pada satu tab, kemudian periksa tab lama sebelum menyimpan. | Tab lama meminta muat ulang atau memakai revisi konteks terbaru; tidak menyimpan ke sumber/perusahaan yang salah. | BELUM_DIUJI |
| ☐ | AW-04 | **Konsistensi navigasi**. Buka setiap menu sidebar dan kembali ke Dashboard tanpa mengubah scope. | Menu sesuai hak, sumber tetap konsisten; halaman kosong memberi arahan. Catat error sebagai GAGAL, bukan dilewati. | BELUM_DIUJI |

## Otorisasi & Audit

Prasyarat: Langsung; publikasi policy perlu Admin independen.

| Cek | ID | Uji / tindakan | Hasil yang harus dilihat | Status UAT / bukti |
|---|---|---|---|---|
| ☐ | AD-01 | **Role penguji**. Roles → pilih super_user → Pengujian dengan Satu Akun. | Aktif (Testing saja); role dan pengaturan dapat dibaca. Full action/company rights tetap diperlukan. | BELUM_DIUJI |
| ☐ | AD-02 | **Akses efektif**. Pengguna → pilih akun penguji → Periksa Akses Efektif; bandingkan Menu Permissions, Action Permissions dan Company Access. | Hak view/review/approve dan can_view/can_approve tersedia untuk perusahaan sasaran. Jangan mencabut grant sendiri saat jalur utama berjalan. | BELUM_DIUJI |
| ☐ | AD-03 | **Mode pengujian dapat diatur**. Setelah jalur utama selesai, nonaktifkan mode; gunakan dokumen uji baru untuk mencoba review sendiri, lalu aktifkan kembali. | Mode nonaktif menolak review sendiri; aktif mengizinkan pada Testing saja. Jangan memakai dokumen approved untuk menguji tahap review. | BELUM_DIUJI |
| ☐ | AD-04 | **Approval Matrix opsional**. Periksa policy existing. Jika memang perlu menguji publikasi policy baru, siapkan Admin independen yang berwenang; jangan mengganti policy aktif untuk sekadar mencoba. | Role tahap, batas nominal dan versi dapat diperiksa; publikasi draft sendiri tetap ditolak. Mode satu akun hanya pengecualian workflow keuangan. | BELUM_DIUJI |
| ☐ | AD-05 | **Audit tindakan**. Audit Trail → filter testing.workflow dan statement; buka detail lalu Verifikasi Rantai Audit. | Aktor, waktu, tahap dan perusahaan cocok; verifikasi valid. Tidak muncul password/token atau isi rekening mentah. | BELUM_DIUJI |

## Koneksi SAP & Sync

Prasyarat: Memerlukan SAP Testing dan akses jaringan/read-only.

| Cek | ID | Uji / tindakan | Hasil yang harus dilihat | Status UAT / bukti |
|---|---|---|---|---|
| ☐ | SP-01 | **Data Source**. Data Source → pilih sumber existing; cocokkan perusahaan, Testing dan CompanyDB. | Identitas benar. Gunakan konfigurasi existing; jangan mengirim kredensial di chat atau mendaftarkan sumber duplikat. | BELUM_DIUJI |
| ☐ | SP-02 | **Test Koneksi**. Test Koneksi → jalankan pengujian sumber yang dipilih. | Hasil berhasil dengan metadata yang cocok; penyimpanan konfigurasi saja bukan koneksi berhasil. Bila gagal, catat pesan aman dan TERTAHAN untuk jalur turunannya. | BELUM_DIUJI |
| ☐ | SP-03 | **Sinkronisasi awal**. Sync Periode → pilih periode rekening koran dan kebutuhan historis → jalankan sync read-only. | Job selesai, snapshot dan jumlah objek tampil di Riwayat; tidak terus pending, tidak ada dokumen bisnis SAP dibuat/diubah. | BELUM_DIUJI |
| ☐ | SP-04 | **Cakupan snapshot**. Riwayat → buka hasil; periksa perusahaan/sumber/CompanyDB/periode, objek Bank/AR/AP dan kelengkapan. | Bank GL, invoice, payment, credit memo dan jurnal yang dibutuhkan ada; batas/gap ditampilkan, bukan dianggap lengkap. | BELUM_DIUJI |
| ☐ | SP-05 | **Sinkronisasi ulang**. Sesudah membuat satu snapshot laporan, resync periode yang sama, lalu buka snapshot lama. | Riwayat baru tercatat; snapshot approved/laporan lama tidak berubah; tidak ada saldo atau alokasi dihitung ganda. | BELUM_DIUJI |

## Rekening Koran

Prasyarat: CSV existing dapat langsung; Gmail perlu konfigurasi; PDF/Excel perlu file.

| Cek | ID | Uji / tindakan | Hasil yang harus dilihat | Status UAT / bukti |
|---|---|---|---|---|
| ☐ | RK-01 | **Rekening upload**. Upload Manual → periksa pilihan akun bank. | Akun sesuai perusahaan, Testing, currency dan sumber muncul, dengan nomor tersamarkan; tidak perlu membuat ulang rekening existing. | BELUM_DIUJI |
| ☐ | RK-02 | **Hasil CSV existing**. Riwayat → dokumen 1cf8ae3b → Lihat Hasil / Preview. | Terakhir tercatat: Bersih, parsing100%259/259, validasi100%13/13, Diajukan review otomatis. Jika status berubah akibat uji Anda, catat status aktual. | BELUM_DIUJI |
| ☐ | RK-03 | **Akurasi CSV**. Bandingkan dengan CSV asli: jumlah259, periode, mata uang, saldo awal/akhir, total debit/kredit serta baris awal/akhir. | Tidak ada baris hilang/terbalik/duplikat; nilai persis sumber. Idealnya cocokkan semua259baris memakai pembanding lokal. 100% validasi bukan jaminan kebenaran bisnis otomatis. | BELUM_DIUJI |
| ☐ | RK-04 | **Review satu akun**. Review & Approval pada dokumen submitted → periksa banner mode uji → Review Bukti. | Status menjadi reviewed/menunggu approval; akun sama diterima; Approve baru tersedia sesudah review. | BELUM_DIUJI |
| ☐ | RK-05 | **Approval satu akun**. Setelah RK-04 sesuai → Approve for Reconciliation, lalu refresh. | Approved sekali; snapshot/transaksi FAROS tersedia untuk rekonsiliasi, bukan otomatis Bank Matched atau invoice lunas. | BELUM_DIUJI |
| ☐ | RK-06 | **Duplikasi unggahan**. Upload kembali CSV asli ke rekening sama; periksa Riwayat dan transaksi. | File identik dikenali; tidak membuat transaksi/snapshot finansial ganda. | BELUM_DIUJI |
| ☐ | RK-07 | **CSV baru end-to-end**. Upload CSV Testing lain yang valid dan belum pernah diunggah, lalu pantau Riwayat. | Karantina/pending → scanning → clean → parsing → validasi; 100/100 mengajukan review otomatis sekali. File cepat bisa melompat0→100 antarpoll. | BELUM_DIUJI |
| ☐ | RK-08 | **Excel XLSX**. Upload XLSX normal yang mewakili mutasi sama; periksa Spreadsheet Mapping/preview sebelum approval. | Scan bersih wajib; tanggal/angka/currency/saldo cocok. Otomatisasi header CSV tidak berarti semua layout XLSX otomatis dikenali. | BELUM_DIUJI |
| ☐ | RK-09 | **PDF dan OCR**. Upload PDF teks dan, bila ada, PDF hasil scan; buka PDF OCR Review dan cocokkan dengan sumber. | Preview hanya sesudah scan bersih; halaman/baris/error jelas. Jika OCR tidak tersedia atau pembacaan gagal, tetap tertahan dengan pesan, bukan clean/valid palsu. | BELUM_DIUJI |
| ☐ | RK-10 | **Validasi gagal**. Gunakan salinan Testing terpisah dengan saldo akhir salah atau tanggal ambigu; jangan ubah file original. | Persentase/pemeriksaan gagal tampil; tidak auto-submit100/100 dan tidak dapat melewati bukti yang tidak valid. | BELUM_DIUJI |
| ☐ | RK-11 | **Email Inbox/Gmail**. Dengan Gmail OAuth terkonfigurasi, consent mailbox Testing lalu ambil lampiran bank yang diizinkan. | Lampiran melalui pipeline keamanan yang sama, identitas dan asal tercatat, pengambilan ulang tidak menduplikasi. Tanpa OAuth, tandai TERTAHAN. | BELUM_DIUJI |
| ☐ | RK-12 | **Scan gagal dan retry**. Pengujian teknis terkontrol: scanner unavailable/timeout atau worker berhenti; setelah diperbaiki gunakan retry berwenang. | File tetap karantina, error aman, tidak masuk parser; retry berhasil satu kali sesudah runtime pulih. Jangan menghentikan runtime saat tes paralel lain berlangsung. | BELUM_DIUJI |

## Rekonsiliasi Bank

Prasyarat: RK approved + snapshot SAP relevan + GL bank valid.

| Cek | ID | Uji / tindakan | Hasil yang harus dilihat | Status UAT / bukti |
|---|---|---|---|---|
| ☐ | BK-01 | **Bank Transactions**. Matching → pilih rekening, snapshot, currency dan cut-off yang sama dengan statement approved. | Mutasi bank approved dan sisa alokasi tampil; data company/source lain tidak tercampur. | BELUM_DIUJI |
| ☐ | BK-02 | **Matching Candidates/SAP Documents**. Pilih satu mutasi yang bukti jurnal SAP-nya diketahui. | Kandidat sesuai GL/arah/currency/periode; confidence menjelaskan aturan, bukan mengklaim pasti benar. | BELUM_DIUJI |
| ☐ | BK-03 | **Alokasi penuh/multi-invoice**. Isi satu/beberapa pasangan mutasi–journal:line dan nominal → Simpan Draft → Submit → Review → Approve FAROS. | Remaining difference sesuai, full match menjadi Bank Matched; konteks invoice tidak menambah uang lagi di samping jurnal. | BELUM_DIUJI |
| ☐ | BK-04 | **Partial dan kapasitas**. Pada mutasi Testing lain, alokasikan sebagian, approve, lalu uji sisa serta nominal melebihi sisa. | Partial tetap partial; sisa tepat; over-allocation ditolak, refresh/klik ulang tidak menggandakan alokasi. | BELUM_DIUJI |
| ☐ | BK-05 | **Selisih & Issue**. Buka kasus yang belum cocok/partial/returned dan baca arahan. | Perbedaan terlihat dengan alasan dan tindak lanjut, bukan disembunyikan atau dinolkan. | BELUM_DIUJI |
| ☐ | BK-06 | **Bank-to-GL**. Pilih statement berakhir tepat pada cut-off dan snapshot SAP dengan cakupan yang sesuai. | Perbandingan mutasi/saldo dapat ditelusuri; baseline/history kurang tampil belum tersedia, bukan balanced palsu. | BELUM_DIUJI |
| ☐ | BK-07 | **Transfer**. Transfer → pilih dua mutasi matched berlawanan arah, beda rekening, nominal/currency sama; jalankan tahap review/approve. | Terbentuk dua sisi transfer terkait sekali; tidak menambah kas/alokasi lagi. Satu sisi belum ada atau scope peer kurang ditolak. | BELUM_DIUJI |
| ☐ | BK-08 | **Laporan Bank lokal**. Laporan → periksa kasus dan snapshot setelah approval. | Status, nilai, rekening, scope dan riwayat cocok dengan hasil Matching. | BELUM_DIUJI |

## Rekonsiliasi AR

Prasyarat: Snapshot SAP invoice/payment/credit/jurnal yang sesuai.

| Cek | ID | Uji / tindakan | Hasil yang harus dilihat | Status UAT / bukti |
|---|---|---|---|---|
| ☐ | AR-01 | **Invoice**. Invoice → pilih source/snapshot/cut-off/currency/control GL/customer. | Nominal, aplikasi, sisa dan status tiap invoice sesuai sumber historis; unknown tidak dianggap0. | BELUM_DIUJI |
| ☐ | AR-02 | **Incoming Payment**. Incoming Payment → pilih payment yang membayar satu/beberapa invoice. | Aplikasi sesuai LinkDate dan cut-off, BP/currency/jurnal; pembayaran tidak dihitung dua kali. | BELUM_DIUJI |
| ☐ | AR-03 | **Credit Memo**. Credit Memo → periksa satu credit dengan base invoice yang diketahui. | Pengurangan tepat sekali dan terkait invoice/jurnal; credit ambigu tetap perlu bukti. | BELUM_DIUJI |
| ☐ | AR-04 | **Alokasi/review AR**. Alokasi → Simpan Draft Review → Submit → Review → Approve Review FAROS. | Snapshot review tersimpan; status lunas hanya dari bukti pelunasan, bukan klik approve atau Bank Matched. | BELUM_DIUJI |
| ☐ | AR-05 | **Aging & AR-to-GL**. Pilih cut-off historis; cocokkan aging dan control GL dengan sumber yang valid. | Bucket/jumlah benar; due date/histori tidak terbukti ditandai belum tersedia. Approval tidak mengubah Unknown menjadi Lunas. | BELUM_DIUJI |

## Rekonsiliasi AP

Prasyarat: Snapshot SAP vendor/payment/credit/jurnal; Holding butuh dua company.

| Cek | ID | Uji / tindakan | Hasil yang harus dilihat | Status UAT / bukti |
|---|---|---|---|---|
| ☐ | AP-01 | **Tagihan**. Tagihan → pilih source/snapshot/cut-off/currency/control GL/vendor. | Nominal, aplikasi, sisa dan status sesuai bukti AP; berbeda vendor tidak digabung. | BELUM_DIUJI |
| ☐ | AP-02 | **Outgoing Payment**. Outgoing Payment → periksa satu payment dan alokasi multi-tagihan. | Jumlah, tanggal aplikasi, jurnal dan currency sesuai; bank outflow saja bukan bukti tagihan lunas. | BELUM_DIUJI |
| ☐ | AP-03 | **Credit Memo**. Credit Memo → periksa pengurangan satu tagihan. | Base link dan jurnal valid; tidak dihitung ulang bersama automatic reconciliation. | BELUM_DIUJI |
| ☐ | AP-04 | **Alokasi/review AP**. Alokasi → Simpan Draft Review → Submit → Review → Approve Review FAROS. | Snapshot review tersimpan, nilai dan exception tetap jujur; tidak ada posting SAP. | BELUM_DIUJI |
| ☐ | AP-05 | **Aging & AP-to-GL**. Cocokkan aging/control GL pada cut-off yang sama dengan data SAP. | Selisih dan coverage terlihat; bukti kurang tetap Unknown. | BELUM_DIUJI |
| ☐ | AP-06 | **Atribusi pembayaran Holding**. Alokasi → pilih review AP anak approved, manual IR/Due-to-Holding dan outflow Holding matched dengan referensi sama; buat/review/approve atribusi. | Link parsial/penuh sesuai kapasitas kedua bukti dan akses kedua company; tidak menambah pembayaran/AP settled dua kali. Berbeda dari Funding Holding. | BELUM_DIUJI |

## Working Capital & Budget Mingguan

Prasyarat: RK/Bank/AR/AP lengkap; funding butuh dua company.

| Cek | ID | Uji / tindakan | Hasil yang harus dilihat | Status UAT / bukti |
|---|---|---|---|---|
| ☐ | WC-01 | **Ringkasan**. Ringkasan → pilih perusahaan/rekening/currency, cut-off Minggu, as-of dan horizon. | Scope dan sumber jelas, data kurang memberi arahan; nominal mengikuti hasil modul asal. | BELUM_DIUJI |
| ☐ | WC-02 | **Saldo Cut-off**. Saldo Cut-off → cocokkan rekening, statement berakhir tepat dan jurnal SAP historis. | Verified hanya jika bukti lengkap dan selaras; provisional/missing/invalid master tetap berbeda. | BELUM_DIUJI |
| ☐ | WC-03 | **Budget Mingguan baseline**. Budget Mingguan → isi minggu, rencana AR/AP, reserve dan alasan → draft/submit/review/approve. | Baseline approved tersimpan satu versi; angka bukan hasil SAP live jika merupakan input rencana. | BELUM_DIUJI |
| ☐ | WC-04 | **Rencana AR**. Rencana AR → pilih invoice review approved, tanggal forecast, nominal/probabilitas/prioritas. | Rencana tidak melebihi kapasitas invoice; nilai berbobot benar, invoice sama tidak dihitung ganda. | BELUM_DIUJI |
| ☐ | WC-05 | **Rencana AP**. Rencana AP → pilih tagihan dan rencana pembayaran. | Tanggal/nominal/currency/capacity benar; tidak otomatis melunasi tagihan atau mengubah SAP. | BELUM_DIUJI |
| ☐ | WC-06 | **Forecast**. Forecast → cocokkan saldo awal + AR eligible − AP + funding eligible untuk beberapa minggu. | Saldo bergulir, reserve/free cash/shortfall dapat dihitung ulang; operand hilang tetap unknown; actual parsial tidak ditambah lagi ke rencana. | BELUM_DIUJI |
| ☐ | WC-07 | **Reforecast**. Buat revisi budget dengan alasan lalu approve. | Forecast memakai versi approved terbaru; baseline awal tetap untuk perbandingan, riwayat tidak ditimpa. | BELUM_DIUJI |
| ☐ | WC-08 | **Actual & Budget vs Actual**. Klasifikasikan mutasi matched, review/approve klasifikasi; pilih minggu historis lengkap. | AR variance=actual−baseline; AP variance=baseline−actual; minggu berjalan/belum lengkap tidak dipaksa actual0; transfer bukan AR/AP baru. | BELUM_DIUJI |
| ☐ | WC-09 | **Proposal Funding Holding**. Funding Holding → pilih rekening pengirim/penerima, nominal/tanggal/alasan → draft/submit/review/approve. | Draft tidak memengaruhi forecast; approved proposal tunduk shortfall/reserve/kapasitas Holding; bukan kas/transfer nyata. Kedua sisi grup dieliminasi satu kali. | BELUM_DIUJI |
| ☐ | WC-10 | **Realisasi/pembatalan funding**. Setelah transfer benar-benar terjadi di luar FAROS dan Bank Transfer approved, link realisasi parsial/penuh; uji pembatalan sisa pada proposal lain. | Realisasi memakai tanggal/bukti transfer dan kapasitas; sisa berkurang benar, tidak ada cash ganda; pembatalan tidak menciptakan mutasi. | BELUM_DIUJI |
| ☐ | WC-11 | **Laporan WC**. Laporan → Simpan Snapshot Laporan → buka dan ekspor bila berizin. | Parameter, baseline/reforecast, coverage dan funding konsisten; snapshot lama tetap utuh sesudah perubahan. | BELUM_DIUJI |

## Laporan

Prasyarat: Tiap jenis memerlukan data modul asal; fitur UI dapat diperiksa tanpa angka.

| Cek | ID | Uji / tindakan | Hasil yang harus dilihat | Status UAT / bukti |
|---|---|---|---|---|
| ☐ | LP-01 | **Enam tab laporan**. Sidebar Laporan → Bank, AR, AP, Working Capital, Konsolidasi, Audit & Closing. | Tab sesuai permission dan scope; tidak ada data buatan untuk mengisi halaman kosong. | BELUM_DIUJI |
| ☐ | LP-02 | **Filter dan drill-down**. Terapkan perusahaan/periode/currency/cut-off; buka Bukti & tindak lanjut → modul terkait. | Total/detail cocok dengan modul asal; filter/status tidak membuat data tidak lengkap tampak lengkap. | BELUM_DIUJI |
| ☐ | LP-03 | **Simpan/buka snapshot**. Simpan Snapshot; buka dari Riwayat Laporan, kemudian bandingkan parameter dan hasil. | Identitas capture, waktu, scope dan nilai konsisten; request berulang tidak membuat capture ganda. | BELUM_DIUJI |
| ☐ | LP-04 | **Excel/PDF/Cetak**. Ekspor dari snapshot sama, buka file aktual dan preview cetak. | Nominal/tanggal/unknown/scope sama; presisi terjaga; error atau batas jumlah baris dijelaskan, tidak diam-diam mengekspor sebagian. | BELUM_DIUJI |
| ☐ | LP-05 | **Konsolidasi & Closing**. Pilih beberapa company satu currency dengan hak peer lengkap; baca exception/readiness. | Tidak ada double counting internal; readiness hanya scope terpilih, bukan persetujuan closing/statutory atau konversi FX otomatis. | BELUM_DIUJI |

## Dashboard Keuangan

Prasyarat: Visual langsung; angka memerlukan data modul asal.

| Cek | ID | Uji / tindakan | Hasil yang harus dilihat | Status UAT / bukti |
|---|---|---|---|---|
| ☐ | DB-01 | **KPI dan chart operasional**. Dashboard → pastikan sumber operasional → pilih scope/periode; lihat Bank Difference, AR/AP Outstanding, Projected Cash dan Budget Mingguan. | KPI/chart sesuai laporan sumber, periode/currency jelas; unknown/empty bukan angka simulasi atau0 palsu. | BELUM_DIUJI |
| ☐ | DB-02 | **Progress dan tindak lanjut**. Baca progress Rekonsiliasi Bank/AR/AP, Closing Readiness, Alert & Tindak Lanjut dan Aktivitas Terbaru; buka detail yang tersedia. | Progress/status merefleksikan workflow yang sudah diuji; alert menuju bukti/menu relevan, tidak menyatakan SAP live tanpa koneksi. | BELUM_DIUJI |
| ☐ | DB-03 | **Responsif dan state**. Coba desktop/mobile, filter kosong, navigasi cepat dan pengiriman tindakan normal. | Loading/disabled/sukses/error/empty jelas; tidak ada klik ganda, tabel terpotong atau halaman500. | BELUM_DIUJI |

## Penutupan pengujian

Prasyarat: Setelah jalur terkait selesai.

| Cek | ID | Uji / tindakan | Hasil yang harus dilihat | Status UAT / bukti |
|---|---|---|---|---|
| ☐ | AK-01 | **Jejak end-to-end**. Telusuri satu CSV → parse → validasi → submit → review → approve → Bank → laporan/dashboard; tambah AR/AP/WC bila datanya siap. | ID/scope/nominal konsisten pada seluruh rantai; perbedaan antar modul dapat dijelaskan tanpa data ganda. | BELUM_DIUJI |
| ☐ | AK-02 | **Pengamanan akses**. Pada sesi uji terpisah dan pengguna berwenang, coba akun tanpa akses/company salah/mode satu akun nonaktif. | Backend menolak tindakan/data yang tidak berhak; full Testing mode tidak melewati scope, bukti atau Production. | BELUM_DIUJI |
| ☐ | AK-03 | **Penerimaan bisnis**. Tinjau seluruh ID, bukti, GAGAL dan TERTAHAN; nyatakan mana yang Anda terima. | Tidak ada kasus kritis gagal/tertahan pada scope yang hendak diterima. UAT selesai tidak otomatis mengizinkan Production/fase berikutnya. | BELUM_DIUJI |
