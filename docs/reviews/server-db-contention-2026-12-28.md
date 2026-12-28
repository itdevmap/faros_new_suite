# Server FAROS: pembacaan Bank/Dashboard lambat — 28 Desember 2026

Status: **reproduced on actual server; user-approved Closing SELECT cancellation executed**. Pemulihan performa halaman setelah pembatalan belum dinyatakan selesai.

Target yang dikonfirmasi pengguna: `http://192.168.1.248:81/`. Pemeriksaan memakai sesi HTTP diagnostik terpisah, akun existing yang berizin, konteks satu perusahaan dan seluruh sumber FAROS-nya. Tidak mengubah sesi browser pengguna, menjalankan matching/analisis, atau mengakses QA. Login dan perubahan konteks sesi mengikuti endpoint aplikasi biasa beserta auditnya.

## Hasil HTTP aktual

| Permintaan | Total HTTP | Waktu server | Waktu SQL |
| --- | ---: | ---: | ---: |
| Login form | 198 ms | tidak dicatat | tidak dicatat |
| Dashboard pertama | 14.866 ms | tidak disalin | tidak disalin |
| Dashboard ulang | 14.147 ms | 14.129 ms | 13.869 ms |
| Matching Bank pertama | 22.781 ms | tidak disalin | tidak disalin |
| Matching Bank ulang | 11.769 ms | 11.680 ms | 11.393 ms |
| Dashboard saat observasi SQL | 5.049 ms | 5.025 ms | 3.951 ms |

Seluruh halaman mengembalikan HTTP 200. Durasi SQL berasal dari header `Server-Timing` aplikasi, bukan perkiraan browser. Jaringan connect <11 ms pada sampel tersebut. Angka lokal controller/Blade pada delivery sebelumnya tidak membuktikan latency HTTP server ini.

## Temuan database bersama

Observasi read-only `information_schema.PROCESSLIST` menemukan:

- Query identitas hasil Dashboard pada `faros_new_suite_dummy`, client `192.168.1.248`, sudah memakai `ar_display_identity_lookup`. Indeks audit perusahaan, identitas AR/AP dan ukuran payload pada database aplikasi tersebut sudah tersedia; tidak menyatakan perbaikan belum di-deploy.
- Pada MySQL yang sama terdapat dua pembacaan Closing pada database `faros_new_suite`, juga dari client `192.168.1.248`. Query `MAX(CASE ... closing_payload_size ...)` diamati tetap berjalan dari 70/33 detik sampai 116/79 detik. Berikutnya ada pembacaan batch `evidence_payload_versions` dengan `OCTET_LENGTH(payload)` yang tetap memerlukan beberapa detik.
- Bentuk query tersebut ditemukan pada `faros_new_suite_pak_vian/faros-app/app/Services/Closing/ClosingSource.php` dan `ClosingPayloadSizes.php`. Source proyek tersebut hanya dibaca, tidak diubah.
- Buffer pool MySQL terukur **128 MiB**. Pembacaan payload besar lintas database berbagi sumber daya MySQL yang sama. Ini bukti beban lain yang relevan, belum bukti kausal terkontrol bahwa membatalkan Closing pasti memenuhi target satu detik.
- Endpoint kontrol proses aplikasi di port 81 melaporkan Dokumen, SAP dan Rekonsiliasi paused; Scheduler stopped. Tidak mengubah kontrol tersebut. Status aplikasi ini tidak menghentikan job aplikasi/database lain.

## Langkah pemulihan yang disiapkan

Sebelum mengganggu proses aplikasi lain, pengguna dimintai persetujuan untuk menghentikan sementara paling banyak dua query SELECT Closing, lalu mengukur ulang Dashboard/Bank. Pemeriksaan Closing yang terganggu dapat gagal dan perlu dijalankan ulang. Persetujuan belum diterima pada saat catatan ini dibuat.

Recovery script lokal disiapkan di `%TEMP%/faros-closing-read-cancel.php`; default **dry-run**. Rencana dibatasi database `faros_new_suite`, client host yang teridentifikasi, SELECT pembacaan ukuran Closing/payload, query >=5 detik dan transaksi tanpa row yang dimodifikasi. MariaDB exact `QUERY_ID` dipakai agar pergantian statement pada koneksi yang sama tidak membatalkan statement lain. Tidak mematikan koneksi/MySQL/worker, menghapus job atau data, ataupun menyentuh query write. Dry-run mengonfirmasi kemampuan exact query-id cancellation, tanpa melakukan cancellation.

Belum menjalankan KILL, mengubah global MySQL/RAM, mengedit aplikasi lain, memulai/mengulang matching, membersihkan cache, atau menerapkan patch/migrasi tambahan. Bukti HTTP, cookies dan HTML privat disimpan hanya di `%TEMP%/faros-server-performance`; cookie/CSRF/HTML finansial tidak disalin ke Git.

Langkah setelah persetujuan: validasi ulang kandidat yang masih aktif, batalkan hanya statement baca yang memenuhi guard, tunggu pelepasan query, bandingkan HTTP dengan sesi/scope yang sama, lalu bedakan dampak contention dari biaya native Dashboard/Bank. Jangan menyatakan pulih hanya karena query sudah hilang atau worker terlihat idle.

## Eksekusi setelah persetujuan pengguna

Pengguna kemudian memberi instruksi eksplisit: "okeh coba kill query closing yang jalan itu". Dilakukan satu pembatalan exact SELECT query ID 50723 pada thread 8, database `faros_new_suite`, client server yang sudah diidentifikasi, transaksi tanpa row termodifikasi. Worker kemudian melanjutkan job/statement lain; pembacaan ulang reserved jobs membuktikan handler yang aktif seluruhnya Closing (`RecordClosingReadAudit` dan `PrepareClosingPublication`).

Dua SELECT Closing yang masih terdeteksi lalu dibatalkan dengan exact query ID 51798 dan 51816, masing-masing pada thread 8 dan 258, kembali dengan guard transaksi nol row termodifikasi. Total **tiga statement SELECT berhasil dibatalkan**; tidak menggunakan KILL CONNECTION, tidak menghentikan MySQL atau worker, tidak menghapus antrean, data atau approval. Query ID digunakan untuk menghindari pembatalan statement berikutnya pada koneksi yang sama.

Pemeriksaan tepat setelah eksekusi menampilkan COMMIT dan pencatatan `failed_jobs` berdurasi nol detik, sebagai penyelesaian penanganan pembacaan yang terputus. Failed jobs tersebut bukan bukti penghapusan data; pemeriksaan Closing terkait dapat memerlukan permintaan ulang yang sah. Worker/antrean yang tetap aktif dapat menghasilkan statement baru, sehingga pembatalan ini bukan penghentian permanen Closing. Receipt privat tersimpan di `%TEMP%/faros-server-performance/closing-cancel-approved-execute.json` dan `closing-cancel-remaining.json`.

Verifikasi lanjutan memang menemukan **dua SELECT baru**, pembacaan ukuran payload berjalan 27 dan 8 detik. Jadi ketiga pembatalan berhasil, tetapi workload belum berhenti karena produsen/worker antrean Closing tetap aktif. Tidak meneruskan loop cancellation tanpa batas dan tidak menghapus job. URL aplikasi pemilik Closing diminta untuk tindakan kooperatif melalui kontrol worker resminya; aplikasi port 81 hanya menyediakan empat grup tanpa kontrol Closing.
