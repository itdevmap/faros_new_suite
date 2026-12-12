> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Pembaruan CSV otomatis — 17 November 2026

CSV sekarang dibaca otomatis setelah scan bersih. Buka Rekening Koran → Riwayat → Lihat Hasil / Preview; manual mapping menjadi pengaturan lanjutan. Import pengguna1cf8ae3b sudah259transaksi/draft dan semua validasi lulus, tidak perlu upload/mapping ulang. [Panduan pengguna CSV otomatis](csv-auto-mapping-user-guide.md). Review/approval independen tetap wajib; tampilan draft belum berarti bank matched.

# Phase04 — Rekening Koran operasional & Gmail OAuth

Buka aplikasi http://127.0.0.1:8871. Dari menu profil pilih **Rekening Koran Operasional**, atau `/workspace/statements?mode=operational`. Preview lokal yang sudah disetujui tetap tersedia pada route tanpa mode. Production memakai halaman operasional dan permission riil, tidak menampilkan fixture. Pilih lingkungan data secara eksplisit; Testing dan Production terpisah.

Admin konfigurasi: daftarkan perusahaan nyata melalui Otorisasi & Audit, lalu pada Upload Manual buka “Daftarkan rekening nyata”. Nomor rekening disimpan terenkripsi, hanya empat karakter terakhir tampil. Pemetaan SAP opsional harus satu company/environment; bank GL diperlukan untuk rekonsiliasi berikutnya. Jangan isi contoh sebagai rekening produksi. Admin tidak otomatis boleh upload/approve: berikan role dan company grant ke operator yang tepat melalui akun konfigurasi, tanpa self finance approval.

**Bank GL dari SAP (17 November 2026):** buka **Akun Bank & Identitas → Daftarkan rekening nyata**, pilih perusahaan, environment dan mata uang. Pilihan sumber SAP dibatasi perusahaan/environment tersebut; bila hanya satu sumber cocok, form memilihnya dan membaca Bank GL secara otomatis. Gunakan **Cari Bank GL** untuk mencari kode/nama, lalu pilih GL dari dropdown dan **Simpan Rekening**. **Ambil Ulang Bank GL** mencoba kembali jika koneksi gagal. Mengubah sumber, perusahaan, environment atau mata uang menghapus pilihan lama. Form menampilkan loading, daftar kosong atau kegagalan sebenarnya; GL tidak bisa diketik bebas.

Daftar memakai COA SAP yang dapat diposting (`ActiveAccount=tYES`), ditandai bank/kas (`CashAccount=tYES`), tidak dibekukan (`FrozenFor=tNO`), dan `AcctCurrency` sesuai rekening atau `##` (semua mata uang). Bila GL tidak muncul, periksa konfigurasi tersebut di SAP; FAROS tidak mengubah master SAP. Tampilan memakai FormatCode/nama, tetapi menyimpan Code internal SAP agar cocok dengan jurnal. Server memeriksa ulang GL langsung ke SAP saat menyimpan, termasuk sumber, versi, company/environment dan mata uang. Akun bank/kas bukan bukti saldo historis atau approval keuangan.

Penggunaan sumber SAP memerlukan **admin.companies** dan **sap.connection.manage**, diperiksa juga oleh service, bukan hanya tombol. Hak unggah/review/approval tetap terpisah. Source dan GL harus dipilih bersama; rekening yang belum dipetakan boleh disimpan dengan kedua pilihan kosong. Jangan memakai GL contoh. Tidak perlu mengisi ulang kredensial SAP; form menggunakan sumber terenkripsi yang sudah disimpan. Tidak ada posting SAP. Live SMA Testing telah mengembalikan10 pilihan GL untuk IDR; ini hasil katalog, bukan rekening bank FAROS yang dibuat otomatis. Nomor rekening tetap harus diisi sesuai dokumen sebenarnya.

Operator: pilih rekening, upload PDF/CSV/XLSX <=10 MB. Bar progres adalah byte upload aktual. Setelah server menerima, status **Karantina** sampai scanner selesai. Unggah ulang byte sama pada rekening sama tidak membuat dokumen ganda; asal email berbeda tetap tercatat. Format palsu, PDF aktif/enkripsi, XLSX macro/external link/path traversal/zip bomb ditolak. Berkas asli tidak dapat ditimpa. Review/approval belum terjadi hanya karena upload/scan selesai.

Scanner: pasang executable clamscan yang tepercaya beserta signature terkini di server; isi FAROS_CLAMSCAN_BINARY dengan absolute path dalam `.env` privat. Tidak ada mode “anggap bersih”. Jalankan worker `php artisan queue:work database --queue=email,intake,sap --timeout=600 --tries=1`, retry_after database harus >600s (default900). Tanpa scanner, dokumen tetap diblokir dan UI menjelaskan cara tindak lanjut. Setelah konfigurasi benar, pilih “Ulangi Scan”. Malware ditolak; file berubah/tidak cocok checksum diblokir. Download hanya untuk dokumen clean yang tetap utuh dan company view yang sah.

Gmail OAuth: sediakan OAuth web client di Google Cloud, aktifkan Gmail API, daftarkan redirect URI yang persis sesuai server (lokal: http://127.0.0.1:8871/gmail/callback), simpan FAROS_GMAIL_CLIENT_ID/SECRET/REDIRECT_URI pada `.env` privat. Jangan kirim password/token/client secret di chat atau commit. Siapkan consent/test users/verification sesuai konfigurasi Google. FAROS meminta hanya gmail.readonly. Gunakan alamat utama mailbox terdaftar; akun Google lain ditolak.

Di Email Inbox, Admin daftarkan mailbox untuk rekening dan daftar alamat pengirim bank yang diizinkan, lalu “Hubungkan / Consent Ulang”. Consent memerlukan pemilik mailbox sebenarnya; tidak disimulasikan. Token disimpan terenkripsi dan tidak ditampilkan. Jadwal tetap nonaktif setelah consent. Operator dengan company upload dapat “Ambil Lampiran” periode <=31hari, atau mengaktifkan jadwal per jam. Scheduler `php artisan schedule:work` mengambil window tujuh hari terakhir; histori lebih lama harus diminta manual. Maks100 pesan/100 attachment per message dengan MIME bounds; gunakan periode lebih pendek bila limit tercapai. Tidak ada kirim/hapus/tandai-baca email. “Putuskan Lokal” menghapus token FAROS dan mematikan jadwal; pencabutan grant Google dapat dilakukan pemilik akun di akun Google.

Riwayat menampilkan queued/running/completed/failed beserta progress sebenarnya, provenance/checksum dan error yang aman. Retry fetch memakai request key baru, hasil yang sama tetap dedupe. Jadwal/worker yang ditinggalkan >15menit ditandai gagal/karantina; tidak ada bukti dihapus. Pengirim/hasil autentikasi email diperiksa, tetapi rekening/periode/saldo masih perlu validasi sumber dan approval independen Phase05. Source unknown tidak menjadi nol atau verified.

Konfigurasi contoh aman ada `.env.example` (semua secrets kosong). Tetapkan FAROS_ACCOUNT_HASH_KEY privat yang stabil sebelum rekening nyata pertama; default memakai APP_KEY sehingga rotasi membutuhkan perencanaan. APP_PREVIOUS_KEYS diperlukan untuk membaca cipher/audit lama. Runtime MySQL CRUD, migrator terpisah. Jangan menjalankan migrate:fresh atau menghapus provenance/audit.

Pengujian lokal: source synthetic di schema Testing terpisah, scanner/API fakes hanya pada PHPUnit; browser benar-benar mengunggah fixture Testing dan menunjukkan scanner belum dikonfigurasi. Tidak ada klaim Gmail/SAP live atau scan antivirus riil berhasil. Skrip QA meretir akun/perusahaan/rekening miliknya, mempertahankan asal dokumen/audit; server8871/MySQL pengguna tetap berjalan.

Rollback: source-before.zip dan session.json di docs/evidence/phase-04/2026-11-17 memuat backup source tanpa `.env`/vendor/storage. `.env.example` perubahan berupa blok konfigurasi tambahan. Migrations000005/6 additive; jangan down jika master/provenance sudah berisi. Private files, origins dan signed audit harus dipertahankan; gunakan forward migration untuk perubahan data. Git/commit belum tersedia.

Primary contracts: https://developers.google.com/identity/protocols/oauth2/web-server ; https://developers.google.com/workspace/gmail/api/reference/rest/v1/users.messages/list ; https://developers.google.com/workspace/gmail/api/reference/rest/v1/users.messages.attachments/get .


## Pemeriksaan keamanan upload (17 November 2026)

Buka **Rekening Koran → Riwayat** pada mode operasional dan pilih environment/rekening sesuai akses. Upload berhasil berarti file tersimpan privat, belum berarti bersih. Tabel menampilkan keamanan, status antrean, upload/mulai/selesai scan dalam WIB, pesan aman, dan hasil parser terpisah. Loader tanpa persentase muncul saat scanner berjalan; status diperbarui setiap lima detik tanpa reload penuh.

- **Menunggu scan**: antrean tersimpan; bila tertulis Worker berhenti, administrator menjalankan startup/worker. Upload ulang tidak diperlukan.
- **Sedang diperiksa**: jangan mengulang upload atau menekan proses lain.
- **Bersih**: download privat diizinkan dengan bukti scan/checksum yang sah; parser otomatis diminta. Mapping/validasi bank dapat tetap memerlukan penyesuaian melalui Spreadsheet Mapping/PDF OCR Review.
- **Berbahaya / ditolak**: file tidak diteruskan dan tidak boleh di-retry untuk membebaskannya. Hubungi administrator untuk tindak lanjut sumber file.
- **Pemeriksaan gagal**: file tetap di karantina; periksa timeout, akses storage atau integritas melalui administrator.
- **Scanner belum siap**: administrator memperbaiki executable/definisi virus terlebih dahulu.

**Ulangi Scan** muncul hanya untuk pengguna dengan bank.statement.upload pada perusahaan terkait, setelah scanner sehat dan scan gagal atau lease scan terputus sudah habis. Muat ulang setelah konfigurasi diperbaiki. Tombol terkunci saat pengiriman untuk mencegah double submit; server tetap memeriksa state dan izin terkini. File asli dipertahankan, bukan dihapus. Admin konfigurasi dapat melihat kode penyebab aman pada riwayat; path filesystem dan output antivirus tidak dibuka ke pengguna.

Status Bersih bukan approval keuangan dan tidak mengubah SAP. Tidak ada OCR/download untuk dokumen karantina. Panduan administrator: [Windows/runtime scanner dan worker](windows-intake-runtime.md).
