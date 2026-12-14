# Pemeriksaan status AR Selisih - 14 Desember 2026

Permintaan: pastikan apakah AR Selisih disebabkan dokumen cancel atau sudah ada pembayaran. Pemeriksaan hanya membaca hasil analisis dan snapshot Production SMA/PMI, IDR, cut-off 12 Desember 2026. Ini bukan pembacaan SAP live pada 14 Desember.

Scope menu: Rekonsiliasi AR / Selisih dan detail invoice/pembayaran terkait. Tidak ada perubahan runtime, skema, status rekonsiliasi, approval atau SAP. Ownership hanya laporan ini dan folder bukti `docs/evidence/ar-discrepancy-status/2026-12-14/`; artefak perbaikan sebelumnya dan pekerjaan lain dipertahankan. Acceptance: validasi analisis tersign, identitas sumber/hash baris, status cancel/closed, saldo native dan hubungan pembayaran langsung untuk setiap invoice. Rollback dokumentasi: hapus hanya laporan dan folder bukti baru ini jika diperlukan; tidak ada perubahan data bisnis untuk dibalik.

| Sumber | Invoice Selisih | Cancel | Closed, PaidToDate = DocTotal, saldo native nol | Memiliki aplikasi pembayaran langsung | Pembayaran unik terkait |
|---|---:|---:|---:|---:|---:|
| SMA / sumber 2 | 89 | 0 | 89 | 89 | 47 |
| PMI / sumber 3 | 6 | 0 | 6 | 6 | 6 |

**Jawaban: seluruh 95 invoice tersebut sudah tercatat terselesaikan pada header SAP dan memiliki dokumen pembayaran; tidak ada yang cancel.** Semua invoice mentah memiliki `DocumentStatus=bost_Close`, `Cancelled=tNO`, `CancelStatus=csNo`. Semua 53 pembayaran terkait memiliki `Cancelled=tNO`. Pembayaran dapat melayani beberapa invoice; angka pembayaran tidak dijumlah ulang per invoice.

Mengapa masih Selisih: seluruh 95 invoice memiliki alasan `SETTLEMENT_PAYMENT_CAPACITY` dan `IR_COVERAGE_NOT_EXHAUSTIVE`. Nilai aplikasi invoice dalam pembayaran melebihi kapasitas kas/jurnal yang dapat dibuktikan pada analisis. Saldo native nol tidak dengan sendirinya membuktikan seluruh alokasi historis pada cut-off. Nilai historis tetap unknown, bukan dianggap piutang belum dibayar dan bukan dipaksa menjadi nol/Matched.

| Contoh | Invoice SAP / DocEntry | Pembayaran DocEntry | Aplikasi pembayaran | Kas/jurnal terkait | Perbedaan |
|---|---|---|---:|---:|---:|
| SMA | 260100036 / 42232 | 29253 | Rp1.827.950,11 | Rp1.827.950,00 | Rp0,11 |
| PMI | 260100335 / 96532 | 200480019 | Rp3.898.800,00 | Rp3.898.000,00 | Rp800,00 |

Pembayaran SMA 29253 mencakup invoice 42232 dan 42233; aplikasi pada contoh adalah total pembayaran, bukan nilai invoice 42232 saja. Invoice 42232 bernilai Rp827.950,11 dan PaidToDate sama. Invoice PMI 96532 bernilai Rp3.898.800,00 dan PaidToDate sama.

Pemeriksaan tambahan: pada 53 pembayaran, `UnderOverpaymentdifference`, diskon header dan biaya bank bernilai nol; pada seluruh 98 baris aplikasi terkait, `WitholdingTaxApplied`, `TotalDiscount` dan `DiscountPercent` bernilai nol. Field tersebut tidak menjelaskan perbedaan. Belum terbukti apakah penyebab ekonominya rounding, write-off atau rekonsiliasi internal lain. Perlu bukti jurnal penyesuaian/Internal Reconciliation sebelum status pencocokan dinyatakan selesai; tidak ada toleransi otomatis atau vonis kesalahan pembukuan SAP.

Alur bukti: snapshot invoice -> PaymentInvoices (tautan DocEntry) -> instrumen kas dan kapasitas jurnal -> diagnosis Selisih. Hubungan/tabel tidak berubah. Run AR SMA `54f966ee-bf73-4077-a043-1fcd95ceaf46` dan PMI `8676b640-c169-4c9b-bc05-ffb9d59a38bb` berhasil diverifikasi ulang terhadap kode/source aktif, signature manifest/index dan payload invoice. Seluruh 95 invoice dan 53 pembayaran mentah diverifikasi hash serta isolasi company/source/environment/company_db. Koneksi database dipaksa read-only selama pemeriksaan, dan tidak ada SAP HTTP.

Bukti: [status dan baris sumber](../evidence/ar-discrepancy-status/2026-12-14/verified-status.json), [diskon/pajak aplikasi](../evidence/ar-discrepancy-status/2026-12-14/payment-line-check.json), [pemeriksaan acceptance](../evidence/ar-discrepancy-status/2026-12-14/acceptance.json). Tidak ada pengujian ulang modul lain atau klaim UAT bisnis. Audit analisis asli tetap dipertahankan; pemeriksaan read-only ini tidak membuat approval/audit finansial baru.

Panduan pengguna: buka Rekonsiliasi AR > Selisih > detail invoice. Baca status dokumen SAP dan saldo native secara terpisah dari status pencocokan. Pada panel konflik pembayaran, bandingkan total aplikasi dengan kas/jurnal, lalu gunakan DocEntry pembayaran untuk menelusuri bukti penyesuaian. Daftar lengkap pembayaran/invoice tersedia pada [laporan rincian AR/AP sebelumnya](AR_AP_DISCREPANCIES_20261213.md). Tidak ada perubahan UI sehingga screenshot baru tidak dibuat.
