# Closing: pemeriksaan ulang koneksi 18 Desember 2026

Scope sebelum eksekusi: uji login, pembacaan satu COA dan tanggal jurnal terakhir melalui SapClient existing pada seluruh sumber SAP aktif. Impact hanya Koneksi SAP & Sync dan progres collector Closing; tidak mengubah UI, mapping, permission, konfigurasi sumber atau dokumen SAP. Testing dan Production tetap terpisah. Tidak menyimpulkan kelengkapan laporan dari koneksi berhasil.

Ownership: scripts/closing-connectivity-probe.php, dokumen ini dan evidence baru docs/evidence/closing/2026-12-18/connectivity-01. Evidence automatic-01 yang telah disegel tidak ditulis ulang. Tidak menimpa pekerjaan Working Capital atau perubahan dirty lain.

Acceptance: status setiap sumber aktif dengan durasi/error aman, pembacaan melalui policy/TLS/credential protection existing, signed audit checksum tanpa credential/token/PII. Sesudah koneksi berhasil, periksa retry collector existing dan kelanjutan publikasi tanpa reset checkpoint/plan atau memaksakan job ganda.

Rollback: tidak ada migrasi/schema atau perubahan aplikasi. Hapus helper hanya setelah pemeriksaan selesai bila tidak diperlukan; pertahankan evidence dan audit append-only. Tidak ada reset, purge queue, kill worker atau cache flush. Panduan: jalankan `php scripts/closing-connectivity-probe.php ACTOR_ID SOURCE_ID`; file hasil menolak overwrite, login/logout adalah satu-satunya POST.

## Hasil pukul 09.01-09.04 WIB

| Sumber | Environment | Login + COA + jurnal terakhir | Durasi | Tanggal jurnal terakhir |
|---|---|---|---:|---|
| SMA/source1 | Testing | CONNECTED_READ_VERIFIED, HTTP200 | 3,585 detik | 17 Desember 2026 |
| SMA/source2 | Production | CONNECTED_READ_VERIFIED, HTTP200 | 1,600 detik | 17 Desember 2026 |
| PMI/source3 | Production | CONNECTED_READ_VERIFIED, HTTP200 | 1,756 detik | 18 Desember 2026 |
| MAP/source4 | Production | CONNECTED_READ_VERIFIED, HTTP200 | 2,752 detik | 17 Desember 2026 |

SAP versi 1000190 pada seluruh koneksi. Setiap hasil memiliki signed audit/checksum dan tidak menyertakan endpoint, credential, session token, nama partner atau payload transaksi. PTI tetap tidak mempunyai sumber; empat koneksi ini mencakup SMA Testing, bukan empat perusahaan Production.

Collector sudah melanjutkan sendiri melalui scheduler/worker existing; tidak perlu reset plan/checkpoint atau mengantrekan duplikat. SMA periode Mei2025 selesai, fetched_count3721; PMI periode Mei2025 sedang berjalan, fetched_count5457 pada pengamatan kedua. Sisa rencana62 SMA/89 PMI/79 MAP sebelum checkpoint berikutnya. Bukti state-before.json dan state-after.json; angka bisa berubah setelah waktu pengamatan.

## Kendala MAP yang kini terbukti terpisah dari koneksi

Backfill MAP Juli2025 gagal SAP_RUN_FAILED. Read-only replay bounded melalui SapClient.pages dan ClosingJournalValidation mempersempit sebab menjadi DECIMAL_OVERFLOW_OR_PRECISION pada jurnal14085 setelah71 jurnal sebelumnya lolos, dengan830 COA dan25 incoming payment terbaca. Pemeriksaan bentuk nilai (tanpa mencetak nominal/memo/partner) menunjukkan Credit line0 dan Debit line1 masing-masing mempunyai11 digit bilangan bulat dan6 digit pecahan signifikan. Decimal FAROS saat ini mensyaratkan DECIMAL(20,4). Ini bukan connection refused dan bukan bukti jurnal tidak seimbang.

Bukti map-failed-window-readcheck.json dan map-precision-shape.json keduanya signed/authenticated. Tidak mengubah atau membulatkan nilai SAP, tidak meloloskan validasi secara paksa, tidak menerbitkan jendela parsial. Tindakan teknis berikut: dukung presisi SAP secara exact pada jalur Closing (validasi, agregasi saldo, detail dan pembanding) dengan tes nilai6-desimal, keseimbangan jurnal dan regresi source; jangan hanya melewati guard collector atau menaikkan scale global yang memengaruhi modul lain. Penanganan itu belum diimplementasikan dalam pemeriksaan koneksi ini.

## Pengujian, dampak dan batasan

Helper lolos php-l; empat live minimal connection reads lulus dan ditandatangani. Probe histori menolak presisi yang belum didukung secara transparan. Tidak mengubah kode aplikasi/view/CSS/JS, tidak ada migrasi/schema baru, grant, posting/config SAP, financial approval atau UAT/gate. Karena scope read-only, tidak menjalankan ulang suite DB/browser yang tidak berubah; screenshot tidak diperlukan. CLI memakai Service Layer existing, login/logout merupakan session exception yang diizinkan. Percobaan diagnostik awal salah memanggil decode private dan diperbaiki memakai DecimalJson public pada probe bentuk nilai; tidak mengubah visibility atau aplikasi.

Koneksi sehat saat diperiksa tidak membuktikan semua laporan siap. Mapping P&L, Unallocated, opening history, source PTI dan official report API masih seperti handover sebelumnya. Hasil ini bukan phase gate atau persetujuan finansial. Panduan pengguna: buka Closing, pilih satu sumber/periode yang sudah lengkap, gunakan Periksa kembali; N/A saldo awal/akhir tetap sampai history dan presisi tervalidasi. Tidak perlu export manual.

