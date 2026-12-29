# Rekonsiliasi AR/AP - Bank

Status: IMPLEMENTED pada source lokal, belum deploy.

Menu tersendiri pada grup Rekonsiliasi, sesudah Rekonsiliasi AP dan sebelum Closing. URL `/workspace/ar-ap-bank` memakai registry, sidebar, header, picker periode, sumber global dan dialog FAROS existing. Modul AR dan AP sebelumnya tetap memakai implementasinya sendiri.

## Periode dan hubungan dokumen

Periode header menyaring **tanggal mutasi bank**, bukan tanggal invoice. Invoice bulan lain tetap ditampilkan bila memiliki relasi sumber ke pasangan bank pada periode tersebut. Pilihan periode modul ini tidak menimpa preferensi periode invoice pada workspace AR/AP lama.

Pembaca memakai hasil Bank - JE/GL dan alokasi terverifikasi yang sudah tercatat. Identitas invoice ditelusuri melalui pembayaran, DP yang ditarik ke invoice, credit memo berbasis invoice dan JE asal invoice. Kesamaan nominal atau customer/supplier saja tidak membuat pasangan baru. Referensi manual JE dan Internal Reconciliation yang belum membuktikan jalurnya ditampilkan untuk pemeriksaan, bukan dianggap pelunasan.

Jika detail invoice belum tersedia, baris rujukan tetap ditampilkan dari identitas yang tercatat pada JE/pembayaran: jenis AR/AP, DocNum bila tersedia, atau DocEntry bila hanya identitas internal yang diketahui. Nomor referensi bebas JE tidak diubah menjadi DocNum. Tanggal, nominal dan nama mitra yang tidak tersedia tidak ditebak. Satu pembayaran dapat mengacu ke beberapa invoice; nominal bank tidak dijumlahkan sebagai pelunasan masing-masing invoice.

Status membedakan pasangan pada periode aktif, pasangan di luar periode, belum ditemukan, rujukan perlu diperiksa, bukti belum lengkap dan pembatalan. Bukti yang gagal diverifikasi tidak diam-diam dianggap tidak memiliki pasangan. Hasil tidak mengubah status pelunasan AR/AP, approval, alokasi, kandidat atau hasil matching.

## Akses dan cara memakai

Pengguna memerlukan `bank.match.view` dan `ar.view` atau `ap.view` pada BU yang sama. Pembacaan tetap dibatasi company, source, environment, company_db, rekening dan mata uang. Hak diperiksa ulang saat data dimuat.

1. Buka Rekonsiliasi AR/AP - Bank dan pilih periode mutasi melalui header.
2. Pilih jenis invoice, keterkaitan bank, atau cari nomor invoice/DocEntry/JE. Sumber lokal dibatasi oleh sumber global yang aktif.
3. Klik nomor invoice/rujukan untuk membuka detail yang sudah dirender; tidak ada permintaan baru hanya untuk membuka modal.
4. Tautan mutasi dalam modal membuka Matching pada rekening, transaksi dan tanggal terkait.

## Implementasi dan batasan

`InvoiceBankWorkspace` menangani akses, sumber dan pagination; `InvoiceBankExistingPairs` memverifikasi pasangan tercatat; `InvoiceBankRelationGraph` menyatukan identitas dokumen. Controller merender kerangka halaman lebih dahulu lalu melakukan satu GET untuk data. Tidak ada job matching/analisis/sinkronisasi yang dijalankan oleh halaman ini, migrasi baru, penambahan dependency atau perubahan `.env`.

Publikasi terakhir dan publikasi asli hasil matching tetap diverifikasi. Cakupan mengikuti bukti yang tersimpan; invoice/relasi yang tidak pernah ditarik dan tidak memiliki identitas rujukan tidak dapat direkonstruksi. Identitas tersedia dapat ditampilkan meskipun rincian belum diunduh.

Probe lokal READ ONLY menghasilkan HTTP 200 tanpa DML. Sampel kerangka siap sekitar 94 ms setelah proses hangat; pembacaan data beserta verifikasi publikasi sekitar 8,7–13,7 detik. Ini bukan klaim SLA satu detik dan belum merupakan pengukuran browser/server produksi. Optimasi pembacaan publikasi lintas histori masih dapat dilanjutkan tanpa melemahkan pemeriksaan bukti. Screenshot finansial disimpan privat di TEMP; repo hanya menyimpan laporan pemeriksaan tanpa PII.

Verifikasi terpilih: 126 tes / 456 assertion lulus, termasuk 25 tes modul ini. Chrome terisolasi pada 1366, 1024 dan 375 px memeriksa hydration, modal tanpa request tambahan, menu AR/AP lama, overflow, retry 503 dan pergantian sumber. Pengujian browser memakai replay HTML native READ ONLY, bukan transaksi operasional server. Pint file baru, pemeriksaan sintaks PHP/JavaScript dan diff check lulus. Tidak ada npm build/dependency frontend baru pada jalur aset native ini.

Rollback: lepaskan entri registry dan ekstensi navigasi/period/layout terkait modul, controller, tiga pembaca dan aset/view modul ini. Pertahankan perubahan Dashboard terpisah dan seluruh data/alokasi yang sudah ada. Tidak ada rollback database.
