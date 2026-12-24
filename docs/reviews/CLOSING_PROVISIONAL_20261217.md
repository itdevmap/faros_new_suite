# Closing — aturan sementara yang dapat diubah (17 Desember 2026)

Konfirmasi terbaru pengguna diterapkan: AA_LB_PROFIT=Y -> Pendapatan, AA_LB_COST=Y -> HPP, Cash Flow langsung. Ini menggantikan catatan gap semantik pada delivery awal. Konfigurasi tetap berstatus provisional, revisi 2026-12-17-provisional-1; tidak ada klaim laporan resmi SAP sudah cocok.

## Hasil dan pengaturan

- Konfigurasi `faros-app/config/closing.php` sekarang mempunyai defaults yang dapat diganti per source; `pl_rules` mengatur kelompok/sign dan `accounts[Code]` memberi pengecualian per COA. Pengaturan melalui deployment aplikasi oleh pengelola, belum form administrasi.
- ClosingDefinition memvalidasi identitas override sebelum menggabungkan defaults. Sumber/version/environment/CompanyDB yang berubah menolak mapping lama. Tidak ada penggabungan COA berdasarkan nama.
- Kedua flag Y ditolak kecuali ada override COA eksplisit. N atau flag tidak tersedia tidak otomatis menjadi operating expense, pajak, maupun nol. Mapping final yang sama dipakai report dan detail. Kunci konsolidasi lintas-SBU dengan group berbeda tetap ditolak.
- Metode direct terpisah dari allocation=native_assignments. Identitas akun kas, field/ID/nominal assignment dan bukti alokasi masih harus dikonfigurasi sesudah didapatkan. Metode/adapter yang belum diimplementasikan ditolak; tidak ada alokasi counter-account yang ditebak.
- Panel lipat **Aturan laporan & status konfigurasi** menunjukkan revisi, aturan dan status sementara, termasuk di ponsel. Saat sumber belum siap, ketentuan bawaan diberi label sebagai bawaan, bukan override yang sudah terverifikasi.
- Cache terenkripsi Closing mengikat seluruh konfigurasi dan hash resolver. Metadata sumber membawa checksum definisi efektif; audit akses existing mengikat checksum itu. Panduan perubahan mencakup preimage, revisi/referensi, pengujian, deployment konfigurasi/worker yang relevan, pencatatan checksum/operator, serta rollback.

## Impact dan berkas

Menu berubah: Closing P&L dan Cash Flow. Terkait langsung: Tren COA (basis mutasi dari aturan, cache), panel transaksi/jurnal, global source dan RBAC. Regresi terbatas pada sumber/hak akses; tidak ada sapuan modul lain. Semua perubahan Working Capital paralel dipertahankan.

Runtime yang diubah: config/closing.php; services ClosingSource, ClosingReport, ClosingDetail, ClosingDisplay, ClosingUdf; view closing/index; CSS Closing. Runtime baru: ClosingDefinition. Tests: ClosingDefinitionTest baru, ClosingReportTest dan ClosingDisplayTest diperbarui. Helpers: closing-browser.py memakai direktori bukti follow-up; closing-definition-inspect.php baru hanya membaca COA tersimpan. File/hunk lengkap beserta hash ada pada manifest dan owned.patch di direktori evidence follow-up.

Tidak ada tabel/migration/route/permission/grant baru pada follow-up. Seluruh 38 migration existing Ran sebelum perubahan. Relasi Company -> SapDataSource -> SapSnapshot -> SapSnapshotRow tetap sama; diagram dan kamus konfigurasi ada di `docs/architecture/CLOSING_REPORTS.md`. Tidak ada SAP HTTP atau business write, mutasi keuangan, approval, deployment/restart worker, atau perubahan status UAT/fase.

## Bukti pengujian

Bukti kanonis follow-up: `docs/evidence/closing/2026-12-17/provisional/`. Angka akhir per kasus dan provenance tersimpan pada test-summary.json, phpunit-verified.xml/txt, regression.xml/txt, browser.json dan run-provenance.json. Hanya kasus terbaru yang berhasil dihitung; percobaan gagal tidak dijumlahkan sebagai pass.

Closing: 38 kasus / 245 assertions PASS. Termasuk aturan UDF, N/missing, konflik, konfigurasi kemudian/override, source drift/isolasi, konflik konsolidasi, tanda reversal, assignment tidak lengkap, margin, detail/report parity dan invalidasi cache. Regresi dua kelas sumber/RBAC saat ini: 24 kasus / 289 assertions PASS. Total unik follow-up: 62 kasus / 534 assertions; tidak digabung dengan hitungan delivery awal. Pint eksplisit hanya file Closing PASS.

Native Chrome: 87 checks PASS, 16 screenshot berlabel fixture teknis sintetis. Tiga tab desktop 1440/mobile 390 tertutup/terbuka, lebar 1800, mode Per SBU, dan dua screenshot panel aturan terbuka. Panel aturan 1440/390 serta P&L desktop dibuka langsung untuk inspeksi visual. Detail fetch browser menggunakan output backend fixture, bukan sesi SAP/live UAT. Tidak ada console failure terkait yang dicatat harness.

Percobaan awal mengalami lock wait timeout pada insert permission di Testing ketika suite modul lain berjalan bersamaan. Percobaan fixture berikutnya salah mempertahankan consolidation_key untuk group berbeda; engine secara benar menolaknya. Fixture diperbaiki untuk menguji penolakan, kemudian memberi kunci berbeda; engine tidak dilonggarkan. Seluruh hasil/penjelasan dipertahankan pada provenance. Pint awal memakai --dirty yang menilai dirty file paralel secara read-only; diperbaiki ke path Closing eksplisit tanpa mengubah file paralel.

## Bukti data tersimpan dan batas penerimaan

Inspector lokal berjalan dalam transaksi READ ONLY dengan rollback, memverifikasi namespace/hash setiap row COA dan mengeluarkan hitungan, bukan payload/PII. Tidak memverifikasi ulang seluruh publikasi atau menghitung report keuangan. Hasil sumber1/2: 56 COA Pendapatan dan 61 HPP; sumber3: 34 dan 103; sumber4: 9 dan 71. Tidak ada konflik flag. Testing/Production dihitung terpisah. Semua sumber masih belum memiliki konfigurasi alokasi kas.

Masih terdapat COA native P&L di luar kedua flag (207 akun pada sumber1/2/3, 122 pada sumber4; ini hitungan akun master, bukan hitungan akun berposting). Posting aktualnya tidak dihitung ulang dalam inspector. Bila ada posting P&L yang belum dipetakan, statement dan margin tetap incomplete/N/A. Mata uang sumber4 juga tidak diisi berdasarkan tebakan. Detail template/group cash dan pembanding laporan resmi SAP masih diperlukan untuk penerimaan keuangan. Konfirmasi metode langsung tidak membuktikan alokasi setiap transaksi.

## Panduan, audit dan rollback

Baca `docs/guides/CLOSING.md`, bagian Mengubah pengaturan kemudian. Pengelola dapat mengubah rules/kelompok per sumber atau akun tanpa mengganti engine. Penggunaan metode yang belum didukung memerlukan adapter terverifikasi, bukan sekadar mengganti label.

Audit engineering completion mengikat manifest follow-up dan checksum konfigurasi sebelum/sesudah; bukti autentikasi ada di completion.json. Ini event sistem atas pekerjaan engineering yang diotorisasi pengguna, bukan login operator/human finance approval. Audit akses/penolakan existing tetap berjalan; checksum source definition juga terikat dalam viewed/detail audit.

Rollback hanya file/hunk Closing pada preimages dan owned.patch follow-up; pertahankan delivery awal dan seluruh perubahan paralel. Jangan reset/seed DB, rollback migration berisi data, menghapus snapshot/audit, flush cache bersama, atau purge/stop worker. Tidak ada migrasi data yang perlu dibalik. Penerapan konfigurasi pada deployment harus mengikuti mekanisme konfigurasi existing agar proses web/worker membaca revisi sama.

Siap ditinjau untuk perilaku aturan sementara. Penerimaan resmi SAP/business UAT tetap terbuka sampai data pembanding dan mapping yang tersisa tersedia; tidak membuka fase berikut.
