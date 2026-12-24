# Performa request lengkap FAROS — 24 Desember 2026

Optimasi berada pada source aplikasi untuk deployment server. Pemeriksaan mencakup autentikasi, konteks sumber, query, Blade, transfer HTML, dan perpindahan halaman Chrome. Runtime pengukuran: PHP 8.5.12 x64, server uji lokal port 8001, database operasional pada server database existing. Tes yang menulis fixture memakai MySQL QA loopback terisolasi. Hasil ini bukan pengukuran kapasitas hosting produksi atau uji beban banyak pengguna.

## Masalah dan perubahan

| Jalur | Temuan | Perubahan |
|---|---|---|
| Dashboard | GET utama menghitung laporan manajemen lengkap sebelum menyajikan ringkasan; sampel berhasil membutuhkan 1.246 query | `DashboardSummary` menyusun ringkasan dari analisis AR/AP terverifikasi, progres Bank dan aktivitas workflow bertanda tangan yang sudah tersedia. Laporan lengkap tetap dihitung melalui rincian/capture existing. |
| Kartu Bank Difference | Cache kosong dapat menyeret pemindaian jurnal SAP ke waktu tampil pertama | GET utama hanya memakai proyeksi bank yang tersedia. Endpoint kartu existing memeriksa komponen yang belum siap secara terpisah. Angka yang belum terbukti tetap null; tidak diganti nol atau hasil dari rentang lain. |
| Audit tampilan | Audit stream terkunci saat transaksi pembacaan panjang belum selesai; teramati SQLSTATE 1020 | Tiga audit komponen tampilan memakai `afterCommit`. Audit tetap sinkron setelah transaksi terluar berhasil; audit tindakan bisnis tetap memakai workflow semula. |
| Dokumen, Matching, AR/AP | Pembacaan bukti menurut `entity_id` dapat memindai seluruh audit | Migrasi aditif menambah indeks `(entity_id, action, sequence)`. Pembaca memilih indeks hanya bila sudah terpasang, dengan predicate dan autentikasi bukti yang sama. |
| Fingerprint tampilan | Direktori source yang sama dibaca berulang dalam satu request | `DisplayCodeDependencies` menyimpan hasil hanya selama request/job. Request berikut tetap menghitung versi source dan izin kembali. |
| Temuan dan hasil Bank | `matching.workspace_viewed` membatalkan hasil tampilan walaupun tidak ada perubahan bisnis | Hanya tiga nama event baca yang dikecualikan: `matching.workspace_viewed`, `statement.viewed`, `statement.page_viewed`. Event `recon.reviewed`, `statement.reviewed`, matching, alokasi dan perubahan bukti tetap mengubah versi. |
| Navigasi seluruh workspace | GET lama menahan pilihan halaman berikutnya | Fetch GET yang tergantikan dibatalkan. POST tetap diselesaikan, tidak dibatalkan dan tidak dikirim ulang. Bukan penambahan SPA atau lapisan navigasi baru. |
| Pemantauan | Sulit membedakan waktu SQL dan render/request | Header Server-Timing menyertakan waktu DB. Telemetry hanya merekam durasi query terlama, nama tabel dan hash bentuk SQL; tidak menyimpan SQL, binding, credential atau payload. |

Ringkasan native bukan laporan finansial yang siap di-capture. `analysis.version` bernilai `DASHBOARD_NATIVE_SUMMARY1`, readiness laporan lengkap tetap null hingga jalur laporan memverifikasinya. Aktivitas dan alert workflow memakai verifier existing. Jika pembaca lain sedang membangun portfolio, Dashboard mempertahankan bagian yang tersedia dan memakai polling tampilan existing; tidak menghitung laporan lengkap sebagai fallback.

Percobaan memperluas pelepasan lock sesi ke workspace dibatalkan setelah uji negatif menemukan flash validasi dapat hilang. Perilaku sesi workspace semula dipertahankan. Pengamanan katalog alokasi/Dashboard yang sudah ada sebelum pekerjaan ini tidak dihapus.

## Pengukuran aktual

Sampel adalah request HTTP utuh dengan sesi diagnostik terpisah dan sumber yang sah. Login serta pemilihan konteks dilakukan melalui UI endpoint existing. Tidak menjalankan sync, matching, analisis, alokasi, approval atau transaksi SAP operasional. Pengukuran berulang memakai cache/buffer yang telah terisi; tidak menghapus cache finansial untuk membuat kondisi dingin buatan.

| Halaman | Baseline berhasil, detik | Sampel berulang sesudah perubahan, detik |
|---|---:|---:|
| Dashboard | 47,87 | 0,60 |
| Inbox Dokumen Bank | 0,77 | 0,37 |
| Review & Approval Dokumen | 0,43 | 0,27 |
| Riwayat Dokumen | 8,09; sampel sebelumnya 27,82 | 0,40 |
| Matching Bank | Baseline terhalang request lain; tidak dapat dibandingkan | 0,76 |
| Bank-to-GL | Tidak diukur sebelum perubahan | 0,86 |
| Temuan | Tidak diukur sebelum perubahan | 0,26 |
| Dashboard AR / Daftar Invoice AR | Tidak diukur sebelum perubahan | 0,49 / 0,49 |
| Dashboard AP / Daftar Invoice AP | Tidak diukur sebelum perubahan | 0,45 / 0,43 |
| SAP: Data Source / Sync / Riwayat | Tidak diukur sebelum perubahan | 0,33 / 0,27 / 0,31 |
| Otorisasi: Roles / Pengguna / Audit | Tidak diukur sebelum perubahan | 0,31 / 0,33 / 0,43 |
| Master: Bank / Rekening / Kartu Kredit | Tidak diukur sebelum perubahan | 0,24 / 0,59 / 0,26 |
| Working Capital, Ringkasan | Tidak diukur sebelum perubahan | 0,34 |

Lihat JSON untuk seluruh sampel dan timing asli; tabel merangkum putaran HTTP final pertama. Ada sampel awal sesudah perubahan yang tetap lebih lambat, termasuk AR 9,29 detik, Dashboard 2,75 detik dan Working Capital 4,45 detik. Karena itu target satu detik **belum menjadi jaminan setiap request**, terutama ketika source berubah, cache dingin atau server sedang sibuk. Baseline timeout Matching melewati antrean server uji satu proses, sehingga tidak dipakai sebagai angka sebelum/sesudah Matching.

Chrome aktual menguji Dashboard, Dokumen Bank, Bank, AR, AP, navigasi cepat, dan perlindungan POST memakai transport tiruan khusus browser. Transport tiruan tidak mengirim POST bisnis ke server. Tidak ditemukan exception JavaScript atau overflow horizontal pada viewport 1366 × 768 yang diperiksa. Waktu browser mencakup render dan dapat lebih besar dari HTTP. Ini tidak membuktikan setiap ukuran layar atau setiap subtab.

## Migrasi dan deployment

Migrasi baru: `2026_12_24_000001_index_audit_entity_reads`. Indeks existing bernama `v2_audit_entity_action_sequence` ternyata berurutan `(action, entity_id, sequence)`; namanya tidak menjadikannya pengganti indeks entity-first.

Migrasi dijalankan dan diverifikasi hanya pada QA. **Database operasional belum diberi indeks baru oleh pekerjaan ini.** Query tetap berfungsi sebelum migrasi karena hint memeriksa keberadaan indeks. Hasil HTTP di atas belum membuktikan percepatan indeks baru pada database operasional.

Gunakan prosedur deployment existing dengan akun migrator yang berwenang, kemudian jalankan dari `faros-app`:

```sh
php artisan migrate --force
php artisan view:cache
```

Tinjau seluruh migrasi pending sebelum menjalankan perintah tersebut. Migrasi MySQL/MariaDB memakai `ALGORITHM=INPLACE, LOCK=NONE`, menunggu metadata lock maksimal lima detik, lalu mengembalikan timeout sesi. Jika engine/versi target tidak mendukung operasi online atau ada transaksi panjang, migrasi gagal; tidak beralih diam-diam ke perubahan tabel yang memblokir. Jalankan ulang melalui proses deployment setelah penyebabnya diselesaikan. Indeks menambah ruang metadata/index; tidak membuat salinan payload atau menghapus histori.

Deploy PHP, Blade dan aset JS dari revisi yang sama. Tidak perlu dependency, Redis, perubahan `.env`, hosting baru atau rematch untuk optimasi ini. Jika versi PHP hosting menahan OPcache lama, ikuti prosedur reload release hosting existing. Keputusan restart proses produksi tetap berada pada operator deployment.

## Verifikasi dan batasan

Hasil lengkap berada di [evidence](../evidence/full-request-performance/2026-12-24/verification.md). Tes positif/negatif mencakup izin dicabut, konteks periode/sumber, bukti terbaru dan penolakan replay, indeks serta kesetaraan record, cache kosong, build serentak, validasi sesi, dan larangan penulisan finansial dari GET.

Suite luas juga menemukan kegagalan existing pada fixture sealed-membership, ekspektasi scan query lama, matching yang kini mempertahankan pasangan, label UI lama, serta beberapa kontrak portfolio. Kegagalan tersebut direproduksi memakai class sebelum optimasi dan dicatat per test. Tidak mengubah perhitungan atau menonaktifkan guard finansial untuk membuat suite hijau.

Rollback aplikasi mengembalikan hanya delta pekerjaan ini dan mempertahankan perubahan pengguna lain. Indeks baru dapat tetap dipakai reader lama; tidak perlu rollback tabel, reset database atau menghapus bukti. Cadangan preimage dimiliki sesi kerja dan dicatat pada `scope.json`. Source ini belum commit, push atau deploy ke hosting produksi.
