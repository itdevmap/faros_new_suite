# Pencocokan nama pihak rekening koran dengan SAP

Pembaruan 12 Desember 2026. Berlaku pada Rekonsiliasi Bank untuk semua sumber/rekening yang berwenang; pemeriksaan data aktual dilakukan pada SMA Production dalam sesi ini.

1. Muat ulang dengan Ctrl+F5, pilih sumber/perusahaan, buka Rekonsiliasi Bank → Matching dan tentukan rekening serta cut-off.
2. Sistem memulai analisis kandidat secara otomatis melalui POST yang memeriksa izin dan konteks sumber. Progres mengikuti worker, lalu halaman memuat hasil terbaru. Aksi **Analisis Kandidat SAP** dan **Perbarui Status** tetap tersedia.
3. Kandidat menampilkan jenis/nama/kode pihak SAP dan rincian skor. Nama atau kode pihak yang cocok secara unik pada rekening koran mendapat poin mitra bisnis sesuai bobot yang dikunci saat analisis. Teks sumber dan referensi asli tidak diubah.
4. Jika rekening/snapshot/cut-off berganti, sistem memperbarui analisis. Proposal lama yang belum dipakai kasus dapat digantikan secara teraudit; kapasitas tidak dihitung dua kali. Kasus yang sedang direview, returned/rejected, hold dan hasil final tetap terlindungi.

Aturan pembacaan mengabaikan perbedaan huruf besar/kecil, tanda baca dan letak PT/CV/Tbk. Nama lengkap dicocokkan sebagai kata utuh. Nama terpotong harus berupa awalan yang cukup panjang dan spesifik pada akhir keterangan bank, serta hanya menunjuk satu BP dalam bukti SAP sumber tersebut. Sistem tidak menebak dari potongan satu kata, kemiripan ejaan bebas, arah dana, atau nama generik. Kode BP juga harus cocok sebagai token utuh.

Contoh umum: keterangan transfer `PT SYNTHETIC NATURA KBB` dapat menunjuk nama dokumen `Synthetic Natura Resources, PT.` jika awalan tersebut unik dalam sumber. Jika ada dua kode dengan awalan sama, sistem mempertahankan review. Ini ilustrasi aturan, bukan transaksi SAP nyata.

| Hasil pembacaan | Perlakuan |
|---|---|
| Satu nama/kode BP unik dan satu payment dengan semua syarat terpenuhi | Matched dan kapasitas dicadangkan untuk review/approval. |
| Nama cocok tetapi dua payment sama-sama memenuhi nominal/tanggal/syarat | Ambigu; sistem tidak memilih berdasarkan urutan/skor saja. |
| Nama sama pada beberapa BP atau beberapa pihak muncul | Review. |
| Pihak bank berbeda dari pihak SAP | Kandidat tidak eligible untuk otomatis. |
| Payment SAP bertipe akun GL | Tidak dianggap vendor/customer. |
| Nama/kode bank belum terbukti | Tidak mendapat poin BP; bukti referensi dan seluruh pemeriksaan existing tetap berlaku. |
| Perbedaan nominal/arah/currency/tanggal/cut-off, kapasitas terpakai atau bukti tidak valid | Tidak diselesaikan hanya karena nama cocok. |

Nama tidak menggantikan pemeriksaan referensi asli atau menonaktifkan kebijakan referensi yang sudah ditandatangani. Bila pengecualian referensi sementara aktif, UI tetap menyatakannya. Nilai100/100 adalah skor aturan, bukan probabilitas, bukti kepemilikan rekening pihak lain, atau approval.

Matching provisional berbeda dari final allocation/approval. Pada sumber yang belum memenuhi otoritas approval otomatis, pencarian dan pencocokan tetap berjalan; review/approval mengikuti workflow dan independensi existing. Tidak ada posting SAP. Publikasi statement/snapshot dapat mengantrekan matching melalui kebijakan global yang aktif tanpa otomatis mengizinkan approval satu aktor Production.

Pastikan worker rekonsiliasi aktif bila proses masih mengantre. Tidak perlu mengunggah ulang rekening koran atau menghapus hasil/cadangan lama untuk memperoleh pembacaan nama terbaru.

Batas bukti: master BusinessPartners belum tercakup dalam snapshot SMA ini; identitas dicari dalam payment/invoice/jurnal terverifikasi pada sumber dan cut-off yang sama. Nama singkat/generik, ejaan yang tidak cukup didukung, mitra tanpa bukti dokumen, dan pembayaran grup tetap bisa memerlukan pemeriksaan. Pembaruan ini tidak mengesahkan bahwa semua transaksi dalam setiap sumber pasti matched.

```mermaid
flowchart LR
    B[Rekening koran approved dan deskripsi terautentikasi] --> N[Normalisasi nama atau kode pihak]
    S[Snapshot SAP scoped dan terverifikasi] --> I[Indeks nama kode dan jenis BP]
    I --> N
    N --> U{Identitas unik dan konsisten?}
    U --> C[Nominal arah tanggal referensi currency kapasitas]
    C --> M{Satu payment eligible?}
    M -->|ya| P[Matched provisional dan reservation teraudit]
    M -->|tidak| R[Review atau unmatched]
    P --> A[Review dan approval FAROS existing]
```

Tidak ada perubahan schema/tabel atau data dictionary. Review teknis dan bukti: [BANK_PARTNER_AUTOMATCH_20261212.md](../reviews/BANK_PARTNER_AUTOMATCH_20261212.md).
