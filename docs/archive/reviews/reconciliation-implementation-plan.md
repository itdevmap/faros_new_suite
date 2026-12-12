> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Rencana implementasi rekonsiliasi FAROS

Baseline 10 Desember 2026 WIB. Referensi audit mendalam berada di workspace induk. Perubahan aktif pada CoA, Gmail, intake dan UI dipertahankan.

| Fase | Lingkup dan penerimaan |
|---|---|
| 00 | Koreksi pemilihan snapshot pada AR/AP, freshness evidence dan pembaca terkait. Pastikan scope, cutoff, pilihan eksplisit, dan snapshot dengan waktu tangkap sama diuji pada QA |
| 01 | Gunakan kandidat, alokasi dan kapasitas Bank yang sama untuk sudut pandang bank dan GL. Tambahkan reversal append-only dengan review independen dan pelepasan kapasitas yang diverifikasi |
| 02 | Perluas settlement berdasarkan kontrak data yang terbukti. Jaga perbedaan native balance dan historical evidence, khususnya untuk DP, CM, IR dan FX |
| 03 | Hubungkan mutasi canonical dengan alokasi AR/AP. Pertahankan existing payment evidence, namespace, reservasi bersama, dan pemeriksaan concurrency |
| 04–06 | Siapkan kontrak posting, mock transport, identitas stabil, status persisten dan pemeriksaan hasil. Kontrak gateway, otorisasi dan metadata SAP menentukan pembukaan live write |
| 07–08 | Tambahkan skenario keuangan dan tindakan kontekstual melalui layout dan komponen FAROS yang sudah ada |
| 09–10 | Uji per fase dan susun matriks bukti serta gap aktual |

### Kepemilikan dan rollback awal

- Fase 00 mencakup scope model `SapSnapshot`, seleksi dan freshness `SnapshotEvidence`, controller/workspace rekonsiliasi yang memakai snapshot default, serta test regresi terkait. Tidak memerlukan migrasi atau perubahan atas snapshot yang sudah diterbitkan.
- Gunakan runner QA yang memverifikasi schema terisolasi dan blokir permintaan SAP live saat pengujian. Bukti test mock dipisahkan dari penerimaan SAP live.
- Rollback Fase 00 terbatas pada hunk yang dimiliki pekerjaan ini. Untuk fase yang menulis evidence baru, pertahankan histori yang sudah diterbitkan dan gunakan mekanisme koreksi append-only. Jangan memulihkan seluruh file yang memiliki pekerjaan aktif lain.
