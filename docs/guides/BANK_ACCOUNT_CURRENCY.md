# Mata uang rekening bank

Mata uang pada **Rekening Koran > Akun Bank & Identitas** menjadi acuan setiap rekening. Saat mendaftarkan rekening, pilih company/sumber/environment, mata uang dan akun GL SAP yang sesuai. Validasi pendaftaran memeriksa akun bank/kas SAP yang aktif dan mata uang GL-nya; nomor rekening tetap terenkripsi dan hanya suffix ditampilkan.

Mulai perbaikan 15 Desember 2026, matching tidak memerlukan isian mata uang lokal tambahan apabila rekening dan akun GL SAP bermata uang tetap menunjukkan currency yang sama. Contoh MAP: rekening IDR dan GL IDR dapat membaca jurnal tanpa FCCurrency dengan basis Debit/Credit yang diperiksa, walau registry mata uang lokal sumber belum diisi.

Aturan penting:

- Currency file rekening koran diperiksa terhadap identitas rekening. File tidak mengubah currency rekening. Jika file berbeda, periksa pilihan rekening/dokumennya dan selesaikan review; jangan mengganti label mata uang untuk memaksa validasi.
- Jurnal dengan FCCurrency eksplisit harus sesuai rekening dan menggunakan FCDebit/FCCredit. Sistem tidak mengganti nilai FC yang hilang dengan nilai LC, dan tidak melakukan konversi kurs otomatis.
- GL multivaluta (`##`) memerlukan bukti mata uang jurnal atau mata uang lokal yang diketahui. Mata uang rekening saja tidak menentukan basis nilai GL multivaluta.
- Konfigurasi mata uang lokal yang diketahui bertentangan dengan rekening tetap memblokir jurnal tanpa FC. Nominal FC tidak nol tanpa label mata uang juga diblokir.
- Nominal jurnal, pembayaran dan aplikasi invoice menggunakan basis LC/FC yang konsisten. Analisis dan approval tetap melalui aturan sumber, tanggal, kapasitas, hak akses dan workflow existing.

Untuk memeriksa hasil, buka **Rekonsiliasi Bank > Matching**, pilih sumber dan rekening yang benar, lalu perbarui status. Run baru memakai engine bank-v2.6. Riwayat failed lama dipertahankan sebagai bukti; ia tidak berubah menjadi completed. Analisis yang selesai dapat menghasilkan Matched, Perlu Review atau Unmatched sesuai bukti, dan bukan posting SAP.

Panel Status Proses digunakan untuk memeriksa/menjalankan worker bila berhenti. Menyalakan worker tidak mengganti currency rekening, menyelesaikan review dokumen atau menyetujui rekonsiliasi.
