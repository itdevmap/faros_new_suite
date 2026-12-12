> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# SMA Testing: menggunakan hasil CSV di Bank, AR dan AP

Tanggal pemeriksaan:18November2026. Hanya perusahaan SMA, source SAP SMA Testing, environment Testing. Panduan ini tidak menyatakan UAT bisnis selesai atau mengesahkan keuangan.

## Hasil input yang sudah tersedia

CSV import1cf8ae3b sudah clean, parsing dan validasi100%, serta sudah approved oleh proses pengguna. Snapshot statement3d773bc9 memuat259transaksi periode1?31Oktober2026. Jangan upload ulang atau membuat approval baru untuk file yang sama.

Sumber SAP1 mempunyai dua snapshot completed. Gunakan snapshot fa3c6228 (1September?18November2026) untuk transaksi Oktober. Snapshot abed7e60 (Juni?Agustus) terakhir di-capture namun tidak mencakup Oktober. Default Bank/AR/AP kini mendahulukan akhir periode terbaru, lalu capture terbaru; filter snapshot eksplisit tetap dihormati. Konteks global dan hak akses tetap berlaku.

## Langkah pengguna

1. Ctrl+F5. Pilih perusahaan SMA dan sumber **SAP SMA Testing** pada pemilih sumber global.
2. Buka **Rekonsiliasi Bank ? Matching**. Pilih rekening CSV yang sama, snapshotSeptember?November dan cut-off2026-10-31. Tabel harus menampilkan transaksi Oktober;259total,15perhalaman. Klik transaksi untuk melihat kandidat. Ada285baris GL rekening ini untuk Oktober; jumlah kandidat ditentukan arah transaksi dan cutoff. Skor bukan approval; bukti nominal/tanggal/referensi tetap diperiksa.
3. Tentukan alokasi yang benar, lalu Simpan Draft ? Submit Review ? Review Bukti ? Approve FAROS menggunakan izin dan pengaturan Testing yang sudah berlaku. Agent tidak menjalankan tindakan ini pada data nyata. Draft read-only satu kandidat telah diuji tanpa menyimpan/mengonsumsi uang. Jangan menganggap seluruh259transaksi sudah matched.
4. **Bank-to-GL**: gunakan snapshot statement approved Oktober dan cut-off31Oktober. Pergerakan periode dapat dibandingkan. Saldo akhir GL tetap belum final karena riwayat jurnal sejak29April2020 belum tercakup oleh snapshotSeptember2026. Snapshot periode terpisah tidak digabung otomatis. COA balance saat ini bukan bukti saldo historis.
5. Buka **Rekonsiliasi AR ? Invoice**. Pilih snapshot yang sama, cut-off31Oktober, IDR dan akun kontrol yang sesuai. Uji keempat akun kontrol secara bergantian; tiap filter menampilkan lingkupnya sendiri. Lihat Incoming Payment, Credit Memo, Aging dan AR-to-GL dari bukti yang sama. Hanya1dari794dokumen sampai31Oktober terbukti settled,793masih membutuhkan bukti. Ini bukan indikator parsing gagal.
6. Buka **Rekonsiliasi AP ? Tagihan**, lalu pilih snapshot/cut-off/IDR/akun kontrol. Untuk melihat alur AP yang dapat dianalisis, buka Filter sumber, BP & bukti dan pilih IDR serta akun kontrol200.112.101.01. Lima dari enam akun kontrol dapat dianalisis:125dokumen,13settled_evidenced,112unknown. Satu akun kontrol tetap diblokir SETTLEMENT_OVERAPPLIED. Tiga invoice terkait memiliki downpayment yang sudah ditarik; dua netinvoice totalnol tetapi creditmemo positif. Review blocked ini bukan bukti SAP rusak. Model settlement perlu bukti/penanganan downpayment, credit, withholding dan reversal yang lengkap sebelum dapat mengesahkan skenario tersebut.
7. Saat hasil needs_evidence, baca banner kesiapan, alasan per-invoice dan aplikasi payment/credit. Approval FAROS tidak membuat data SAP tambahan atau mengubah unknown menjadi lunas. Rekening koran tidak menggantikan invoice/payment SAP untuk AR/AP.

## Mengapa sebagian angka masih belum final

- first_journal_date2020-04-29, sedangkan snapshot dimulai2026-09-01. Riwayat penuh atau model saldo pembukaan terverifikasi diperlukan. Jangan sync seluruh2020?2026dalam satu request tanpa perencanaan; adapter mempunyai batas10.000records/objek dan500pages. Dukungan baseline/composite evidence belum tersedia di alur ini; tidak ada baseline yang diada-adakan.
- PAYMENT_TOTAL_COVERAGE_UNPROVEN: seluruh hubungan/aplikasi payment belum cukup terbukti untuk perhitungan as-of. Periksa dokumen sumber dan kontrak field; jangan mengisi tanggal/link/discount dengan asumsi.
- Beberapa dokumen mempunyai CANCELLATION_ASOF_UNPROVEN atau DOCUMENT_CONTROL_TOTAL_CONFLICT. Verifikasi bukti sumber, bukan menandainya clean/settled manual.
- Downpayment/credit netting AP di atas membutuhkan pengembangan kontrak bukti resmi dan pengujian business negatives. Jangan menghapus proteksi overapplication, atau menghapus invoice/credit agar bisa diproses.

## Konfigurasi dan operasi

Pengguna mengonfirmasi mata uang lokal SAP SMA Testing adalah IDR. Hanya entrysource1 dalam FAROS_SAP_LOCAL_CURRENCIES_JSON yang ditambahkan; konfigurasi sumber lain dipertahankan. Tidak ada credentials atau source-version yang diubah. Audit source.local_currency_configured tercatat. Tidak perlu sync ulang hanya untuk perbaikan pembaca ini. Worker SAP512M yang sudah aktif dibiarkan berjalan; web8871tetap aktif. Tidak ada business request ke SAP dalam audit ini.

Pembacaan financial memeriksa semua payload/hash/namespace/cakupan asli secara bertahap sebelum mengembalikan proyeksi field. Data asli tetap terenkripsi dan immutable. Pemrosesan tetap dibatasi memori; jangan menaikkan cap tanpa profiling. Probe actual128MiB mengukur peaksekitar74?78MiB; durasi puluhan detik pada pengujian bersamaan, belum memenuhi target tab<2detik. Loading navigation existing tetap dipakai. Full-payload read milik konsumen lain tetap mempunyai fail-closed budget; ini bukan klaim semua laporan/WC besar sudah bisa dihitung.

Setelah pengguna login normal kembali, empat screenshot aktual tersedia pada gallery evidence: Bank, AR, AP default yang diblokir, dan AP akun200.112.101.01yang dapat dianalisis. Tidak ada bypass auth. Data/server readiness diuji secara read-only, bukan UAT review/approval nyata. Checklist bisnis canonical tidak diubah.

Bukti: [ringkasan](../../evidence/sma-reconciliation/2026-11-18/verification-summary.json), [bank](../../evidence/sma-reconciliation/2026-11-18/bank-final.json), [AR](../../evidence/sma-reconciliation/2026-11-18/ar-final.json), [AP](../../evidence/sma-reconciliation/2026-11-18/ap-final.json).

Gallery hasil aktual: [Bank, AR, AP tertahan dan AP yang dapat dianalisis](../../evidence/sma-reconciliation/2026-11-18/index.html). Loading pertama sekitar22?27detik pada audit ini; optimasi read-model berikutnya masih diperlukan.
