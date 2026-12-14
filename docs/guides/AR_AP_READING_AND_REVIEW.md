# Memeriksa nilai AR/AP, cancel dan outstanding

Perbaikan lokal atas permintaan13Desember2026. Pilih sumber global yang benar, **Production**, mata uang **IDR** dan cut-off **12Desember2026** untuk melihat analisis tersimpan yang diverifikasi pada delivery ini. Gunakan Ctrl+F5 pada halaman lama. Data snapshot bukan saldo SAP live hari ini.

1. Buka Rekonsiliasi AR atau AP. Dasar **SAP saat snapshot (operasional)** menampilkan outstanding dan aging native pada tanggal ekstraksi. **Terbukti pada cut-off** tetap memerlukan bukti historis terpisah.
2. Pada daftar invoice, status SAP dan status FAROS terlihat terpisah. Nilai dokumen SAP tetap terbaca saat bukti pelunasannya belum cukup. Invoice dengan uang muka diberi penjelasan nilai neto; jangan menafsirkan angka tersebut sebagai bruto rekonsiliasi yang sudah terbukti.
3. Gunakan filter **Selisih**, lalu buka **Matching Workspace**. Panel **Rincian selisih sumber SAP** menunjukkan DocEntry pembayaran, jumlah aplikasi, kapasitas jurnal kontrol dan total pembayaran SAP. Nilai yang berbeda tetap ditahan. Selisih kecil bisa memerlukan bukti rounding/write-off/IR resmi; bukan alasan untuk melampaui kapasitas atau memaksa Matched.
4. **Menunggu Data SAP** berarti bukti historis/aplikasi belum cukup; bukan otomatis belum dibayar. **Perlu Review** adalah pemeriksaan manusia. Alasan sumber dan informasi nilai tersedia di detail. Native PaidToDate tidak membuktikan sendiri pelunasan pada tanggal lampau.
5. Pilih **Dikecualikan (Cancel)** untuk melihat dokumen dibatalkan atau dokumen pembatalan. Status `CANCELLATION_DOCUMENT` dibedakan dari `CANCELED`, bersama status dokumen `OPEN/CLOSED`. Dokumen ini tetap dapat ditelusuri tetapi tidak dihitung sebagai review/unmatched atau dicari kandidatnya. Pembayaran cancel tidak menyediakan dana alokasi. Tidak ada tindakan pencocokan/review baru pada panel cancel.
6. Klik KPI outstanding/jatuh tempo atau buka Outstanding/AR Aging/AP Aging. Angka native yang diketahui tetap ditampilkan sebagai **Subtotal diketahui; total belum final** bila masih ada bukti yang kosong. Saldo/tanggal yang memang belum terbukti tidak dijadikan nol. Sumber dengan tanggal ekstraksi berbeda tidak dijumlahkan sebagai satu saldo final.

Pada snapshot12Desember, IDR:

| Sumber | Outstanding AR | Outstanding AP |
|---|---:|---:|
| SMA | Rp2.533.420.577,67 | Rp897.825.198,62 |
| PMI | Rp10.761.242.453,88 | Rp8.275.089.702,22 |

Semua saldo native dan aging invoice dalam empat cakupan tersebut terbaca. Ini cakupan invoice snapshot, bukan seluruh saldo customer/vendor-ledger, sertifikasi laporan resmi SAP, atau approval keuangan. Perbedaan aplikasi historis, uang muka bruto, withholding dan kelengkapan IR tetap diperiksa terpisah. **Matched FAROS tidak sama dengan approval atau SAP Internal Reconciliation.** FAROS tidak membuat posting SAP.

Rincian teknis dan bukti: [laporan pemeriksaan](../reviews/AR_AP_READING_REPAIR_20261213.md). Jika sumber/versi/snapshot berubah, biarkan analisis baru berjalan melalui worker; jangan memakai analisis lama sebagai data terkini atau mengulang approval.
