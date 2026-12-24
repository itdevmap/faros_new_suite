# Closing: Terapkan Global dan loading berulang

18 Desember 2026. Perbaikan lokal terfokus atas permintaan pengguna; tidak membuka fase/gate atau memberi persetujuan finansial. Scope, ownership, acceptance dan rollback dicatat sebelum coding pada [scope.json](../evidence/closing/2026-12-18/loading-01/scope.json); preimage sembilan file dipertahankan. Pekerjaan Working Capital/KMK/global budget sebelumnya tidak ditimpa.

## Penyebab dan perubahan

Form sumber global pada route `/closing` sebelumnya mengirim `return_page=context`. GlobalSourceController belum mengenali Closing sebagai tujuan kembali. Klik Terapkan Global mengarahkan ke halaman konteks, bukan kembali ke laporan Closing. Bukti browser sebelum perbaikan mencatat returnPage=context, sedangkan worker dapat selesai secara terpisah. Form dan whitelist tujuan sekarang mengenali Closing; tab cash-flow/profit-loss/coa-trend yang sah dipertahankan. Filter sumber lama tidak diteruskan. Preview tetap menuju Dashboard dan otorisasi/perusahaan/environment/revisi sumber tidak dilonggarkan.

Polling lama menelan error request tanpa menjelaskan sesi berubah atau layanan tidak tersedia. Pada READY ia memuat ulang URL asal, yang mungkin masih memakai default tanpa parameter laporan eksplisit. Polling kini membaca satu respons status per percobaan (timeout request15 detik), mendeteksi redirect/401/403/409/419/422 sebagai perubahan konteks, berhenti setelah tiga kegagalan berurutan, dan menghentikan animasi setelah sekitar120 detik waktu halaman terlihat atau24 polling. Batas diperiksa antar-request; request berjalan dapat menambah waktu tunggu sampai15 detik. Tab tersembunyi menunda polling. Pekerjaan worker tetap boleh selesai; tidak dibatalkan atau dihapus.

Saat READY, browser membuka route laporan dengan filter persis dari laporan yang disiapkan. Ini mencegah default periode/filter dipilih ulang ketika membuka hasil. Periksa kembali tetap tersedia. Tidak ada perubahan CSS, tema, rumus finansial, mapping, ledger, worker policy, queue priority atau SAP. Perbaikan fungsional pada hidden return target dan data-report-url tidak mengubah desain Green Premium.

Tidak ada capture transport dari sesi browser pribadi pengguna; penyebab HTTP spesifik pada sesi lama tidak diklaim telah dibuktikan. Dua cacat navigasi/error handling di atas direproduksi dan diuji. Hasil worker READY saja sebelumnya memang belum membuktikan alur browser selesai.

## Pengujian dan hasil aktual

| Pemeriksaan | Hasil | Bukti loading-01 |
|---|---|---|
| ClosingReportTest, seluruh tab/detail/izin/source/integrity + dua tes Global Apply baru | 40 PASS /447 assertions | closing-feature.xml |
| GlobalSourceTest dan dua regresi Weekly Global Apply | 14 PASS /241 assertions | related-global.xml |
| ClosingDisplayTest: scope, cache, expiry/tamper, permission | 6 PASS /30 assertions | display-unit.xml |
| Global Apply setelah format final | 2 PASS /48 assertions; subset dari40, tidak dihitung lagi | global-final.xml |
| Chrome native desktop1440/mobile390 | 41/41 checks PASS | browser-final.json |

Total unik terfokus **60 tes/718 assertions lulus**, bukan pengulangan full application sweep dan bukan business UAT. Real HTTP POST context/redirect/middleware dilakukan pada Feature tests Testing DB, termasuk sumber yang sama dengan revisi baru tetap READY tanpa job baru, source switch mengantrekan scope baru, filter lama ditolak409, dan permission dicabut ditolak403. Preview, unauthorized source/company, stale revision dan modul lain tetap diuji GlobalSourceTest. Seluruh Feature suite DB berurutan.

Chrome memuat Blade aktual tersanitasi dengan boot premium/control/Closing native. Transport POST konteks/status dimock dan timer polling5detik dipercepat; bukan login impersonation atau klaim browser HTTP live. Diuji partial navigation Global Apply menampilkan laporan tanpa spinner, tidak ada financial POST, sumber/route terjaga, status403/409/503/HTML/network failures berhenti, batas polling berhenti, serta READY menavigasi menggunakan filter yang tepat. Nol unhandled JS error. Screenshot [desktop](../evidence/closing/2026-12-18/loading-01/global-closing-ready-1440.png) dan [ponsel](../evidence/closing/2026-12-18/loading-01/global-closing-ready-390.png) telah ditinjau.

Actual runtime berizin melalui controller dan managed worker existing, **nol SAP HTTP**:

- MAP Production November2026: halaman cold PREPARING1,512detik; status READY pada29,265detik termasuk antrean; reload READY30,429detik; penerapan ulang sumber yang sama dengan revisi baru READY1,319detik. Net cash -1063656406.9100; opening/closing tetapnull. Bukti after.json. Ini pengukuran CLI/controller+queue, bukan SLA browser; variasi load lokal nyata. Pengukuran sebelum20detik dan setelah29detik memakai kondisi/filter berbeda dan tidak diklaim sebagai speedup perhitungan.
- FAROS Production semua empat SBU, November2026: READY2,544detik dan penerapan ulang1,872detik, dengan kebutuhan data **PTI/SOURCE_MISSING**. Tidak mengantrekan penantian hanya untuk kekurangan sumber yang sudah diketahui. Nilai konsolidasi tetap N/A agar subtotal tiga perusahaan tidak diklaim lengkap. Bukti all-sbu.json.

Percobaan pertama tes baru gagal karena import ClosingAccess pada test belum ditambahkan; diperbaiki, seluruh40 lulus. Percobaan browser pertama gagal assertion mobile sebelum stylesheet partial selesai dimuat; runner kemudian menunggu stylesheet terpasang, tanpa perubahan CSS, dan41checks lulus. Percobaan dan hasil akhir disimpan terpisah. PHP syntax lulus pada controller/test/helper; test terformat Pint. Node CLI tidak tersedia; parser/eksekusi JavaScript diverifikasi oleh Chrome native.

## Scope file, relasi dan panduan

Runtime yang berubah: GlobalSourceController.php, workspace/global-source-picker.blade.php, closing/index.blade.php (atribut URL saja), public/js/closing.js. Tes berubah hanya ClosingReportTest.php. Tambahan tiga helper diagnostik/browser, laporan ini, panduan dan append-only handover. ClosingDisplay/ClosingController, perhitungan/model, CSS dan module bisnis lain tidak diubah.

Tidak ada migrasi/tabel/kolom atau relasi baru;37 migrasi existing saat pengecekan. Relasi data tetap menggunakan ERD existing, SAP publications asli dan cache tampilan turunan:

```mermaid
flowchart LR
 A[Terapkan Global] --> B[Context berizin dan revisi baru]
 B --> C[Redirect Closing dan tab sah]
 C --> D[Scope serta cache diperiksa]
 D --> E[Worker existing bila cold]
 E --> F[Cache terenkripsi READY]
 F --> G[Polling membuka filter yang sama]
```

Panduan: lakukan Ctrl+F5 sekali untuk memuat JavaScript terbaru. Pilih sumber/perusahaan global yang berwenang lalu Terapkan Global; halaman tetap di Closing. Untuk angka aktual yang tersedia, pilih MAP Production dan Oktober/November2026. Penerapan ulang sumber sama dapat memakai cache; sumber/periode baru perlu persiapan satu kali. Bila layanan/sesi gagal, pesan berhenti menggantikan animasi dan Periksa kembali tetap dapat digunakan.

N/A karena PTI belum mempunyai sumber, mapping P&L/Unallocated, presisi historis atau opening history belum lengkap tetap merupakan kendala data; perbaikan loading tidak menyatakan laporan sudah terrekonsiliasi resmi dengan SAP. Tidak ada klaim SAP OFFICIAL REPORT MATCHED.

Audit existing closing.viewed/display_prepared tetap aktif. Engineering completion bertanda tangan mengikat manifest file/bukti baru, tanpa grant/financial approval/UAT. Rollback hanya owned hunks sesuai preimages/patch setelah reverse-check; pertahankan seluruh audit/publications/jobs dan perubahan pihak lain. Tidak ada kill worker, purge queue, flush cache global, perubahan sumber SAP atau deployment production.
