# Rincian pemeriksaan selisih dan unmatched AR/AP

Permintaan13Desember2026; hasil analisis lokal diverifikasi14Desember2026 WIB. Sumber SMA#2 dan PMI#3, Production, IDR, cut-off12Desember2026. Identitas teknis DocEntry saja; nama customer/vendor tidak disalin. Angka berasal dari snapshot tersimpan, bukan pembacaan SAP live.

**124 invoice ditahan pada 61 pembayaran unik (61 konteks pemeriksaan).** Jumlah aplikasi tersimpan melebihi kapasitas kas/jurnal yang dapat dibuktikan. Ini dapat membutuhkan bukti rounding, write-off atau Internal Reconciliation; bukan vonis bahwa pembukuan SAP salah. Tidak ada toleransi yang ditambahkan agar invoice menjadi Matched.

Satu pembayaran dapat terkait banyak invoice. Kapasitas pembayaran dalam tabel berikut **tidak boleh dijumlah per invoice**. Tidak ada total selisih lintas rekening/perusahaan yang dibuat.

| Sumber | Modul | Pembayaran DocEntry | Invoice DocEntry terkait | Aplikasi kontrol | Kapasitas jurnal | Selisih aplikasi − jurnal | Aplikasi native | Kas native (instrumen) | Selisih native − kas |
|---|---|---|---|---:|---:|---:|---:|---:|---:|
| SMA | AP | 17935 | 12273 | 5.592.328,75 | 5.600.471,27 | -8.142,52 | 5.592.328,75 | 5.592.320 | 8,75 |
| SMA | AP | 18476 | 12629 | 1.987.447,18 | 1.987.447 | 0,18 | 1.987.447,18 | 1.987.447 | 0,18 |
| SMA | AP | 19694 | 12968, 13042, 13104 | 29.000.083 | 29.000.000 | 83 | 29.000.083 | 29.000.000 | 83 |
| SMA | AR | 29205 | 42689 | 2.580.000,08 | 2.580.000 | 0,08 | 2.580.000,08 | 2.580.000 | 0,08 |
| SMA | AR | 29253 | 42232, 42233 | 1.827.950,11 | 1.827.950 | 0,11 | 1.827.950,11 | 1.827.950 | 0,11 |
| SMA | AR | 29275 | 42546 | 671.999,83 | 671.990 | 9,83 | 671.999,83 | 671.990 | 9,83 |
| SMA | AR | 29276 | 42252 | 1.960.000,04 | 1.960.000 | 0,04 | 1.960.000,04 | 1.960.000 | 0,04 |
| SMA | AR | 29353 | 42325, 42328, 42333 | 3.027.526,09 | 3.027.500 | 26,09 | 3.027.526,09 | 3.027.500 | 26,09 |
| SMA | AR | 29384 | 42451 | 640.000,25 | 640.000 | 0,25 | 640.000,25 | 640.000 | 0,25 |
| SMA | AR | 29400 | 42364 | 1.925.000,3 | 1.925.000 | 0,3 | 1.925.000,3 | 1.925.000 | 0,3 |
| SMA | AR | 29441 | 42492, 42547 | 996.770,07 | 996.770 | 0,07 | 996.770,07 | 996.770 | 0,07 |
| SMA | AR | 29442 | 42674 | 400.000,04 | 400.000 | 0,04 | 400.000,04 | 400.000 | 0,04 |
| SMA | AR | 29443 | 42909 | 7.199.999,46 | 7.199.999 | 0,46 | 7.199.999,46 | 7.199.999 | 0,46 |
| SMA | AR | 29485 | 42545 | 1.925.000,3 | 1.925.000 | 0,3 | 1.925.000,3 | 1.925.000 | 0,3 |
| SMA | AR | 29548 | 42742, 42743, 42792 | 3.893.411,24 | 3.893.411 | 0,24 | 3.893.411,24 | 3.893.411 | 0,24 |
| SMA | AR | 29586 | 42576, 42604, 42639 | 1.926.723,19 | 1.926.723 | 0,19 | 1.926.723,19 | 1.926.723 | 0,19 |
| SMA | AR | 29646 | 42745, 42793 | 2.787.950,37 | 2.787.950 | 0,37 | 2.787.950,37 | 2.787.950 | 0,37 |
| SMA | AR | 29694 | 42379, 42482 | 4.274.998,5 | 4.274.998 | 0,5 | 4.274.998,5 | 4.274.998 | 0,5 |
| SMA | AR | 29734 | 42234, 42368, 42493 | 3.285.001,71 | 3.285.000 | 1,71 | 3.285.001,71 | 3.285.000 | 1,71 |
| SMA | AR | 29816 | 43441 | 1.290.000,04 | 1.290.000 | 0,04 | 1.290.000,04 | 1.290.000 | 0,04 |
| SMA | AR | 29845 | 42610, 42646 | 1.536.795,25 | 1.536.795 | 0,25 | 1.536.795,25 | 1.536.795 | 0,25 |
| SMA | AR | 29904 | 43022, 43023, 43103 | 1.967.950,36 | 1.967.950 | 0,36 | 1.967.950,36 | 1.967.950 | 0,36 |
| SMA | AR | 29905 | 42908 | 670.179,19 | 670.179 | 0,19 | 670.179,19 | 670.179 | 0,19 |
| SMA | AR | 29967 | 43161, 43273, 43278, 43318, 43319 | 7.766.805,64 | 7.766.805 | 0,64 | 7.766.805,64 | 7.766.805 | 0,64 |
| SMA | AR | 30011 | 43236, 43238 | 1.827.950,11 | 1.827.950 | 0,11 | 1.827.950,11 | 1.827.950 | 0,11 |
| SMA | AR | 30095 | 43033 | 20.899.997,42 | 20.899.997 | 0,42 | 20.899.997,42 | 20.899.997 | 0,42 |
| SMA | AR | 30155 | 42647, 42865, 43144 | 2.920.001,52 | 2.920.000 | 1,52 | 2.920.001,52 | 2.920.000 | 1,52 |
| SMA | AR | 30202 | 43783 | 5.739.999,14 | 5.739.999 | 0,14 | 5.739.999,14 | 5.739.999 | 0,14 |
| SMA | AR | 30228 | 43329 | 1.960.000,04 | 1.960.000 | 0,04 | 1.960.000,04 | 1.960.000 | 0,04 |
| SMA | AR | 30249 | 43232, 43262, 43263, 43264, 43265, 43389 | 4.010.978,01 | 4.010.978 | 0,01 | 4.010.978,01 | 4.010.978 | 0,01 |
| SMA | AR | 30252 | 43421, 43446, 43447 | 2.787.950,48 | 2.787.950 | 0,48 | 2.787.950,48 | 2.787.950 | 0,48 |
| SMA | AR | 30254 | 42705 | 1.253.768 | 1.253.700 | 68 | 1.253.768 | 1.253.700 | 68 |
| SMA | AR | 30264 | 42832, 43123, 43276 | 5.331.760,25 | 5.331.760 | 0,25 | 5.331.760,25 | 5.331.760 | 0,25 |
| SMA | AR | 30265 | 43862 | 2.580.000,08 | 2.580.000 | 0,08 | 2.580.000,08 | 2.580.000 | 0,08 |
| SMA | AR | 30332 | 42885 | 3.080.000,47 | 3.080.000 | 0,47 | 3.080.000,47 | 3.080.000 | 0,47 |
| SMA | AR | 30372 | 43391 | 330.000,04 | 330.000 | 0,04 | 330.000,04 | 330.000 | 0,04 |
| SMA | AR | 31162 | 43849 | 1.960.000,04 | 1.960.000 | 0,04 | 1.960.000,04 | 1.960.000 | 0,04 |
| SMA | AR | 31192 | 44338 | 1.431.900 | 1.430.900 | 1.000 | 1.431.900 | 1.430.900 | 1.000 |
| SMA | AR | 31257 | 44372, 44378 | 2.600.000,62 | 2.600.000 | 0,62 | 2.600.000,62 | 2.600.000 | 0,62 |
| SMA | AR | 31261 | 44349, 44371, 44476, 44510 | 6.911.005,43 | 6.911.005 | 0,43 | 6.911.005,43 | 6.911.005 | 0,43 |
| SMA | AR | 31294 | 44854, 44855 | 2.290.000,04 | 2.290.000 | 0,04 | 2.290.000,04 | 2.290.000 | 0,04 |
| SMA | AR | 31313 | 43848, 43941, 44084 | 3.285.002,14 | 3.285.000 | 2,14 | 3.285.002,14 | 3.285.000 | 2,14 |
| SMA | AR | 31314 | 43846, 43847 | 1.771.300,02 | 1.771.300 | 0,02 | 1.771.300,02 | 1.771.300 | 0,02 |
| SMA | AR | 31359 | 44475 | 827.950,11 | 827.950 | 0,11 | 827.950,11 | 827.950 | 0,11 |
| SMA | AR | 31622 | 44668, 44706 | 4.392.853,25 | 4.392.853 | 0,25 | 4.392.853,25 | 4.392.853 | 0,25 |
| SMA | AR | 31623 | 44782, 44883, 44884 | 13.693.664,02 | 13.693.664 | 0,02 | 13.693.664,02 | 13.693.664 | 0,02 |
| SMA | AR | 31625 | 44370 | 1.079.999,81 | 1.079.999 | 0,81 | 1.079.999,81 | 1.079.999 | 0,81 |
| SMA | AR | 31627 | 44947 | 127.200,01 | 127.200 | 0,01 | 127.200,01 | 127.200 | 0,01 |
| SMA | AR | 31703 | 45011 | 4.842.730,2 | 4.842.730 | 0,2 | 4.842.730,2 | 4.842.730 | 0,2 |
| SMA | AR | 31710 | 44852 | 827.950,11 | 827.950 | 0,11 | 827.950,11 | 827.950 | 0,11 |
| PMI | AP | 200474109 | 32678 | 16.073.915,73 | 16.097.346,27 | -23.430,54 | 16.073.915,73 | 16.073.890 | 25,73 |
| PMI | AP | 200474268 | 32439 | 36.633.750,01 | 36.633.750 | 0,01 | 36.633.750,01 | 36.633.750 | 0,01 |
| PMI | AP | 200474478 | 32532, 32623, 32675 | 253.880.000,15 | 253.880.000 | 0,15 | 253.880.000,15 | 253.880.000 | 0,15 |
| PMI | AP | 200474600 | 32252, 32253, 32254, 32349, 32350 | 119.577.615,61 | 119.577.615 | 0,61 | 119.577.615,61 | 119.577.615 | 0,61 |
| PMI | AP | 200475728 | 33030, 33031, 33032, 33038, 33039, 33040, 33066, 33067, 33068, 33069, 33070, 33071, 33072, 33073 | 542.295.103,84 | 542.295.103 | 0,84 | 542.295.103,84 | 542.295.103 | 0,84 |
| PMI | AR | 200480019 | 96532 | 3.898.800 | 3.898.000 | 800 | 3.898.800 | 3.898.000 | 800 |
| PMI | AR | 200481091 | 101120 | 16.197.500 | 16.197.000 | 500 | 16.197.500 | 16.197.000 | 500 |
| PMI | AR | 200481546 | 101156 | 62.640.000 | 56.810.000 | 5.830.000 | 62.640.000 | 56.810.000 | 5.830.000 |
| PMI | AR | 200481831 | 98856 | 13.087.200 | 13.087.000 | 200 | 13.087.200 | 13.087.000 | 200 |
| PMI | AR | 200482368 | 99619 | 10.237.000 | 5.237.000 | 5.000.000 | 10.237.000 | 5.237.000 | 5.000.000 |
| PMI | AR | 200482752 | 99436 | 1.800.000 | 800.000 | 1.000.000 | 1.800.000 | 800.000 | 1.000.000 |

## Pembayaran unmatched

Unmatched berikut adalah pembayaran aktif dengan sisa dana native yang terbukti dan belum memiliki aplikasi invoice dalam cakupan ini. Sistem tidak memilih invoice berdasarkan kemiripan nominal saja. Kas yang belum dialokasikan tidak dikurangi ulang dari outstanding invoice SAP.

| Sumber | Modul | Pembayaran unik | Sisa aplikasi terbukti (IDR) |
|---|---|---:|---:|
| SMA | AP | 8 | 1.035.723.294 |
| SMA | AR | 396 | 142.722.570 |
| PMI | AP | 5 | 211.035.365 |
| PMI | AR | 617 | 4.958.106.453,86 |

Rincian semua pembayaran tersimpan pada [detailed-unmatched.json](../evidence/ar-ap-reading/2026-12-13/detailed-unmatched.json). Setiap identitas pembayaran dihitung sekali pada sumber dan modulnya. Ini tidak menyatakan total kas bank atau jumlah dana yang sudah boleh dialokasikan tanpa review.

## Invoice menunggu bukti historis

| Sumber | Modul | Matched sumber | Menunggu Data SAP | Selisih | Cancel dikecualikan |
|---|---|---:|---:|---:|---:|
| SMA | AR | 2252 | 537 | 89 | 32 |
| SMA | AP | 672 | 468 | 5 | 120 |
| PMI | AR | 2576 | 2791 | 6 | 142 |
| PMI | AP | 723 | 849 | 24 | 230 |

Saldo historis dapat tetap belum terbukti karena cakupan IR, withholding atau bruto uang muka belum cukup. Nilai invoice native dan saldo SAP saat snapshot dibaca terpisah, sehingga kekurangan bukti historis tidak mengosongkan nominal invoice atau menyatakan invoice belum dibayar. Semua empat cakupan memiliki0 saldo native tidak diketahui dan0 saldo dengan aging belum diketahui pada delivery ini.

Untuk menelusuri: pilih sumber pada header, buka AR/AP → Selisih → Matching Workspace, cari invoice/DocEntry melalui detail sumber. Panel menampilkan kapasitas dan aplikasi yang sama dengan tabel di atas. Matched sumber, approval FAROS dan SAP Internal Reconciliation tetap terpisah.

[Laporan perbaikan dan pengujian](AR_AP_READING_REPAIR_20261213.md) · [Panduan](../guides/AR_AP_READING_AND_REVIEW.md)
