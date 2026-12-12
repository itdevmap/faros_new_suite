> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Mendapatkan saldo GL untuk Bank-to-GL

1. Pilih perusahaan dan sumber SAP Testing, lalu buka Rekonsiliasi Bank → Bank-to-GL.
2. Untuk snapshot lama tanpa bukti saldo awal, pilih **Ambil Saldo GL dari SAP**. Memerlukan bank.match.view, sap.sync.execute dan grant perusahaan. Rekening koran approved tidak perlu disetujui ulang.
3. Tunggu progres. Worker membaca SAP, menyimpan progres per bulan, lalu memverifikasi saldo dan jurnal periode. Tombol dinonaktifkan selama proses. Selesai memuat ulang lewat GET tanpa mengulang POST.
4. Sync baru yang mencakup JournalEntries + COA otomatis menjadwalkan bukti ini bila saldo awal belum lengkap dan pelaksana berwenang. Rentang sync normal tetap maksimal 366 hari; riwayat tambahan ditangani worker.

SMA Testing per 31 Oktober 2026 sudah diperiksa:

| Rekening | Bank approved | GL terbukti | Selisih |
|---|---:|---:|---:|
| •5454 | Rp64.154.337,38 | Rp64.154.337,38 | Rp0 |
| •2133 | Belum tersedia | Rp7.183.970,27 | Belum tersedia |

Total GL Rp71.338.307,65. Angka bank utama menampilkan saldo tersedia dengan cakupan 1/2; selisih parsial hanya untuk •5454, bukan seluruh perusahaan. Selisih nol tidak menyelesaikan matching: pada bukti yang diperiksa masih ada 36 mutasi bank dan 62 baris GL dengan sisa alokasi.

Jika gagal, periksa pesan lalu pilih **Coba Lagi** setelah masalah diatasi. Jurnal periode berubah memerlukan sync periode terbaru. Sumber/versi/izin berubah memerlukan sumber dan izin terbaru. Bila worker mati, antrean yang sama dilanjutkan setelah worker hidup; jangan membuat angka atau mengubah status selesai secara manual.

Dari direktori faros-app pada Windows:

```powershell
php artisan faros:sap:health --env=local
php -d memory_limit=512M artisan faros:sap:work --env=local
```

Worker memakai lock proses sehingga tidak membuat duplikat ketika sudah aktif. Reload terencana: faros:sap:stop menunggu job saat ini; setelah proses berhenti, jalankan worker kembali. Database queue sap, retry_after 900; job 580 detik, potongan default 90 detik. Simpan backup private evidence beserta database/audit dan kunci enkripsi.

Arsitektur dan dictionary: [BANK_GL_OPENING_EVIDENCE.md](../architecture/bank-gl-opening-evidence.md). Tidak ada SAP posting, approval baru, migrasi atau pembukaan fase.
