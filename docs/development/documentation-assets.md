# Gambar dokumentasi dan Git

Mulai 23 Desember 2026, screenshot dan file gambar di bawah `docs/` tidak disimpan dalam versi aktif repository. Gambar yang sudah tracked dikeluarkan dari index melalui commit pada branch `merging`. `.gitignore` mencegah hasil gambar berikutnya ikut masuk ke Git, termasuk ekstensi dengan huruf kapital. Salinan lokal yang sudah ada dipertahankan sebagai file ignored; penghapusan massal file fisik ditolak kebijakan eksekusi otomatis dengan pesan `blocked by policy`.

Dokumen teks, laporan JSON/XML/CSV, kode pembangkit bukti, serta aset aplikasi di luar `docs/` dipertahankan. Referensi nama screenshot pada laporan historis merupakan catatan provenance; berkas gambarnya tidak lagi disertakan. Screenshot baru dapat dihasilkan secara lokal bila diperlukan untuk pemeriksaan, kemudian dihapus setelah selesai.

## Penggabungan ke main

Penghapusan merupakan perubahan Git yang harus di-commit bersama `.gitignore`. Menambahkan aturan ignore saja tidak menghapus gambar yang sudah tracked. Ketika commit penghapusan masuk ke `main` melalui merge atau pull request, gambar tersebut ikut terhapus dari versi aktif `main`.

Branch cleanup ini tidak otomatis menggabungkan atau mengirim perubahan ke remote. Gabungkan `merging` ke `main` melalui alur repository setelah perubahan yang diperlukan siap. Bila ada konflik modify/delete pada gambar, pertahankan penghapusan untuk mengikuti kebijakan ini.

## Cakupan cleanup

Inventaris awal menemukan 4.486 gambar tracked, serta 4.666 gambar secara keseluruhan pada disk di bawah `docs/`, berjumlah 2.225.252.063 byte. Cleanup index hanya menyentuh file gambar tersebut, `.gitignore`, dan panduan ini. Perubahan aplikasi lain yang belum di-commit tidak disertakan dalam commit cleanup. Tidak ada klaim penghematan disk lokal karena gambar fisik masih tersimpan.

Verifikasi mencakup tidak adanya gambar tersisa di index, aturan ignore untuk salinan lokal/gambar baru pada root/subfolder dan huruf kapital, serta kecocokan file/index lain sebelum dan sesudah cleanup. Tidak ada perubahan database, migrasi, runtime atau business logic, sehingga pengujian aplikasi tidak diperlukan.

## Riwayat Git

Commit penghapusan membersihkan versi aktif branch, bukan commit terdahulu. Riwayat lama tetap menyimpan gambar dan ukuran object database Git tidak otomatis berkurang. Penghapusan dari seluruh riwayat merupakan pekerjaan terpisah yang memerlukan penulisan ulang histori dan koordinasi seluruh pengguna repository.
