> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Dashboard Premium V3 - periode dan sumber

1. Pilih **Perusahaan** dan **Sumber** di bagian atas, lalu **Terapkan Global**. Pilihan berlaku untuk sesi aplikasi; tab browser dalam sesi yang sama berbagi sumber. Gunakan sesi terpisah untuk scope paralel.
2. Untuk Dashboard operasional, klik **Periode**, isi **Dari tanggal** dan **Cut-off**, lalu **Terapkan Periode**. Tampilan tetap Dashboard utama; nama perusahaan/sumber mengikuti pilihan global. Tanggal akhir harus tidak lebih awal dari tanggal mulai atau melewati hari ini. Kesalahan ditampilkan sebagai pesan di atas KPI.
3. Klik kartu KPI untuk membuka modul terkait. Sumber tetap global, tetapi filter periode modul mengikuti kebijakan modul tersebut; periksa lagi tanggal di halaman tujuan.
4. Grafik menyediakan Aktual & Proyeksi, Arus Kas Masuk, Arus Kas Keluar; pilih5minggu/3minggu awal. **Lihat angka** membuka tabel nilai. Data tanpa bukti tetap **Belum tersedia**.
5. Pilih minggu pada Weekly Budget untuk angka minggu tersebut. Checkbox Closing Readiness adalah indikator baca saja, bukan tombol persetujuan atau posting SAP.
6. **Filter periode & laporan rinci** menyediakan tautan ke tab laporan, filter lanjutan dan riwayat sesuai izin. Aksi snapshot/export tetap diperiksa oleh server dan bukan otorisasi closing.
7. Refresh membaca ulang FAROS; tidak menjalankan sync SAP. Jika jaringan gagal, data sebelumnya tetap terlihat dan **Coba lagi** tersedia.

Pada simulasi, periode ilustrasi terkunci. Pilih sumber operasional untuk menghitung periode nyata. FAROS Production di aplikasi lokal adalah namespace data FAROS; keberadaannya tidak membuktikan koneksi SAP Production aktif.

Verifikasi saat ini **PARTIAL**: [hasil lengkap dan daftar pembatasan](../reviews/dashboard-operational-verification-result.md), [perbandingan screenshot](../../evidence/dashboard-operational-verification/2026-11-18/index.html). Screenshot autentik terbaru SAP SMA Testing/Oktober2026 tersedia pada viewport1672x941;55pemeriksaan aktual lulus. Nilai uang/grafik aktual masih belum terbukti lengkap. Jangan menandai business UAT lulus dari screenshot atau tes sintetis.
