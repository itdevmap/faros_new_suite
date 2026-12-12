# Koneksi SAP & Sync

**IMPLEMENTED** sebagai pembaca SAP Business One Service Layer. Koneksi live deployment **NOT VERIFIED** pada restrukturisasi. Posting live **PLANNED**.

Daftarkan sumber berizin dengan company, endpoint dan CompanyDB, lalu jalankan tes koneksi. Client memeriksa sumber dan transport sesuai policy. Snapshot mengikat source, versi, company, partisi dan periode. Koneksi SAP mempunyai identitas terpisah dari pilihan user FAROS.

Halaman Koneksi SAP dapat menampilkan dan menguji sumber terdaftar melalui pemilih sumber lokal. Sinkronisasi mengikuti sumber global yang dipilih.

Test Koneksi membaca mata uang lokal CompanyDB dari SAP dan menyimpan nilai terverifikasi pada audit sumber dan versi yang sama. Worker dan halaman keuangan memakai bukti tersebut. Mapping `FAROS_SAP_LOCAL_CURRENCIES_JSON` tetap dapat dibaca untuk sumber lama yang belum punya bukti. Jika mata uang belum tersedia, sync masih dapat menyimpan snapshot dan AR/AP menunggu verifikasi sumber. Dashboard dan Command Center memakai periode snapshot bank terbaru pada scope terpilih ketika periode dan statement approved belum tersedia.

Administrator SAP dapat memilih mode **Aktif** atau **Nonaktif** di **Pengaturan verifikasi TLS** untuk sumber terpilih. Verifikasi aktif secara default. Mode Nonaktif tetap memakai HTTPS dan melewati pemeriksaan sertifikat dan nama host. Setiap perubahan tercatat di audit trail dan memerlukan **Test Connection** ulang pada sumber aktif. Untuk memverifikasi sertifikat dari CA internal, sediakan berkas CA lewat `FAROS_SAP_CA_FILE` di server FAROS.

| Koleksi | Pemakaian |
|---|---|
| CoA, JournalEntries | Mapping GL, mutasi, opening dan closing bersyarat |
| Invoice, Credit Memo, DP | Portfolio dan evidence settlement AR/AP |
| IncomingPayments, VendorPayments | Aplikasi existing dan atribusi Bank |
| Internal Reconciliation dan BP | Lookup yang diizinkan sesuai source dan kontrak. Cakupan historis IR tetap terbatas |

Gunakan Sync Periode atau refresh scoped AR/AP. Lihat [lifecycle data](../business-process/data-synchronization.md) dan [pembayaran](../business-process/payment-workflow.md).

Verifikasi 11 Desember 2026 pada PTL (#4) membaca IDR melalui Test Koneksi dan menyelesaikan analisis AR/AP dari snapshot 1?11 Desember. Dashboard memperoleh saldo untuk 61 invoice AR dan 121 invoice AP. AR masih parsial sesuai kelengkapan evidence. Suite QA terfokus lulus 71 tes dengan 565 asersi. Tidak ada migrasi schema untuk penyimpanan metadata ini.

Sumber [SAP Controller](../../faros-app/app/Http/Controllers/SapController.php), [SapPolicy](../../faros-app/app/Services/Sap/SapPolicy.php), [SapSync](../../faros-app/app/Services/Sap/SapSync.php), [config](../../faros-app/config/sap.php).
