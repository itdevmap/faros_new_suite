# Akses web FAROS

Alamat utama: **http://127.0.0.1:8871/login**.

Mulai aplikasi melalui `START_FAROS_APP.ps1`. Untuk Local, launcher tetap memeriksa database dan worker seperti sebelumnya, lalu menjalankan web secara detached/hidden dan memastikan respons login FAROS. Menutup terminal startup tidak menghentikan proses web tersebut. Alur Testing existing tetap terpisah.

Periksa web tanpa mengganti proses:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/repair-faros-web.ps1 -CheckOnly
```

`READY` berarti halaman login FAROS benar-benar merespons HTTP200 dengan form autentikasi. Port terbuka saja tidak cukup. Jika port kosong dan database sudah siap, jalankan helper tanpa `-CheckOnly` untuk memulai web. Helper tidak menghentikan proses lain atau mengubah worker, data, sesi maupun akun. Port terpakai tetapi tidak merespons memerlukan pemeriksaan administrator; jangan menghentikan worker aktif atau menghapus antrean secara paksa.

Pada insiden18Desember, database normal tetapi port8871 tertahan oleh listener lama. Tiga worker diselesaikan dahulu melalui stop kooperatif, lalu dijalankan ulang dari CLI. Setelah handle port terlepas, web utama dipulihkan. Tidak ada sesi/data/queue yang dihapus. Pemilik handle yang tepat di antara proses turunan tidak ditelusuri satu per satu; jangan menganggap semua gangguan akses mempunyai penyebab yang sama.

Port8872 sempat dibuka sebagai akses sementara dan dipertahankan selama peralihan pengguna. Gunakan8871 sebagai alamat utama. Pemeriksaan insiden tidak mengubah izin keuangan atau menyatakan proses Closing telah selesai.
