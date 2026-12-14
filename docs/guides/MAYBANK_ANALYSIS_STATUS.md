# Status analisis mutasi Maybank

14 Desember 2026. Pada Rekonsiliasi Bank > Matching, pilih sumber PMI Production dan rekening Maybank. Status **Belum dianalisis** berarti mutasi belum memiliki hasil evaluasi tersimpan; status tersebut tidak membuktikan data tidak ada di SAP.

Rekening koran yang baru disetujui dapat menghasilkan mutasi baru setelah analisis sebelumnya selesai. Publikasi rekening koran mengantrekan pekerjaan matching. Pekerjaan tersebut membutuhkan worker `bank_matching` / `reconciliation_batches` yang aktif; membuka halaman atau mengantrekan pekerjaan tidak sama dengan menyelesaikan analisis.

Gunakan **Perbarui Status** setelah proses selesai untuk melihat hasilnya. **Matched**, **Perlu Review** atau **Unmatched** harus mengikuti bukti sumber, kandidat, kapasitas dan aturan existing. Approval FAROS dan status SAP tetap terpisah. Jangan mengubah status menjadi Matched hanya untuk menghilangkan tulisan Belum dianalisis.

Untuk pemeliharaan lokal, helper `scripts/maybank-analysis-recovery.php status` memeriksa target rekening 10 / sumber 3 secara read-only dan mengautentikasi hasil existing. Mode `recover` dipakai sekali untuk insiden ini: mengantrekan analisis kandidat original dan mengaktifkan supervisor original. Helper menolak target yang berubah, penghentian kooperatif yang masih aktif, pemanggilan ulang recovery dan akses tanpa hak. Tidak ada penghapusan job, force-kill/unlock atau penulisan SAP.
