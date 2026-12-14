# Customer, vendor dan akun GL pada Rekonsiliasi Bank

Pembaruan 12 Desember 2026. Berlaku pada kandidat Bank dan pemilih dokumen terkait. Pembacaan memakai snapshot SAP tersimpan yang sudah diverifikasi dan sesuai sumber, rekening serta cut-off.

1. Pilih sumber SMA Production, buka Rekonsiliasi Bank → Matching, lalu pilih rekening dan cut-off. Muat ulang halaman dengan Ctrl+F5 agar JavaScript terbaru terbaca.
2. Pilih mutasi. Kandidat menampilkan nama, kode dan jenis pihak pada dokumen SAP. Hasil analisis lama memperoleh label dari snapshot yang sama; tidak perlu menghapus hasil atau menjalankan analisis ulang hanya untuk melihat nama.
3. Pada transaksi yang menyediakan draft manual, buka **+ Tambah Alokasi**. Cari dengan nama atau kode mitra, nomor dokumen, atau jenis customer/vendor. Pencarian nama dikirim dalam body POST; filter sumber dan permission tetap berlaku.
4. Periksa hubungan payment/invoice/jurnal serta nominal, arah, currency, tanggal dan kapasitas sebelum membuat draft. Invoice pendukung dan payment induknya dapat mewakili kas yang sama.

| Label | Arti |
|---|---|
| Customer | Jenis pihak dari payment SAP atau peran pada dokumen penjualan. Outgoing payment dapat berupa refund customer. |
| Vendor | Jenis pihak dari payment SAP atau peran pada dokumen pembelian. Incoming payment dapat terkait vendor. |
| Akun GL | Payment bertipe `rAccount`; kode akun tersebut tidak dinyatakan sebagai business partner. |
| Pihak SAP | Kode tersedia tetapi jenis belum terbukti. Sistem tidak menebak dari arah uang. |
| Beberapa mitra bisnis | Jurnal memuat lebih dari satu mitra yang didukung dokumen; perlu pemeriksaan. |
| Nama berbeda antar dokumen | Nama historis pada kode yang sama bervariasi. Nama payment asli dipertahankan; variasi diberi peringatan. |

Nama pada dokumen SAP belum membuktikan identitas pengirim/penerima pada mutasi bank. Komponen skor business partner tetap nol jika bukti bank belum tersedia. Nama yang ditemukan pada beberapa kode BP atau beberapa payment bernominal sama tetap memerlukan review. Nama/kode unik pada rekening koran kini dapat memberikan poin BP dan membedakan kandidat; seluruh syarat lain serta approval FAROS tetap diperiksa. Lihat [pencocokan otomatis nama bank](BANK_PARTNER_AUTOMATCH.md).

Jika label sedang disiapkan, tunggu worker rekonsiliasi lalu tekan **Perbarui Status**. Pembacaan awal snapshot tahunan SMA terukur sekitar 30–32 detik; pembacaan cache label sekitar 1,5–1,8 detik pada pemeriksaan lokal. Ini pengukuran, bukan SLA. Cache terenkripsi berumur maksimal 15 menit dan terikat versi sumber/snapshot/kode.

Master `BusinessPartners` belum tercakup dalam snapshot SMA ini. Nama/jenis berasal dari bukti payment/invoice/jurnal yang tersedia, sehingga bukan konfirmasi master terbaru, status aktif, atau seluruh hubungan mitra di SAP. Tidak ada sinkronisasi baru maupun penulisan dokumen SAP pada pembaruan ini. Pembacaan tahunan penuh di menu AR/AP dan saldo awal historis di luar periode tetap merupakan pekerjaan terpisah.

Relasi data tanpa perubahan tabel:

```mermaid
flowchart LR
    S[Snapshot SAP terverifikasi dan scoped] --> P[Payment: CardCode CardName DocType]
    S --> I[Invoice: CardCode CardName dan peran dokumen]
    S --> J[Jurnal: ShortName pihak lawan]
    P --> B[Bukti mitra bisnis]
    I --> B
    J --> B
    B --> C[Kandidat baru dan label hasil tersimpan]
    B --> D[Pencarian dokumen Bank]
    C --> R[Review dan approval FAROS existing]
    D --> R
```

Bukti teknis dan batasan lengkap: [review pembacaan mitra bisnis](../reviews/BANK_BUSINESS_PARTNER_READ_20261212.md). Screenshot memakai data sintetis Testing; tidak membuktikan business UAT Production.
