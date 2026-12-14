# Diagnosis Unmatched Bank — 12 Desember 2026

## Scope sebelum pemeriksaan

Permintaan: membedakan data SAP yang belum tersedia dari kegagalan baca/matching pada menu Bank Rekonsiliasi. Pemeriksaan read-only pada namespace company/source/environment/CompanyDB, periode snapshot, akun bank, transaksi canonical, hasil matching dan antrean. Menu terkait langsung: Rekening Koran (approval/canonical), SAP Sync/Riwayat dan Bank Matching. AR/AP/WC tidak diuji tanpa dependency konkret.

Ownership: dokumen ini, `scripts/bank-unmatch-diagnosis.php`, evidence `docs/evidence/bank-unmatch-diagnosis/2026-12-12/`, dan append handover milik task. Seluruh dirty files existing dipertahankan. Tidak ada perubahan runtime aplikasi, konfigurasi, approval, SAP, queue atau finance.

Acceptance: hitungan runtime per akun/sumber/periode, pemisahan belum dianalisis vs kandidat tidak ditemukan vs perlu review, bukti status sinkronisasi/snapshot dan batas kesimpulan. Tidak menyimpulkan SAP kosong dari Unmatched. Tidak mengeluarkan account number, credential, token, customer/vendor PII atau payload dokumen.

Rollback: hapus hanya helper/dokumen/evidence baru milik task bila diperlukan; tidak restore shared files atau menghapus histori database. Tidak ada migrasi atau perubahan relasi/data dictionary. Migrasi existing telah diperiksa sebelum helper dibuat.

Relasi pemeriksaan: SAP source → sync run → immutable snapshot/rows → matching run/results → current transaction state; approved statement → canonical bank transaction → current state/final allocation.

## Hasil

Pemeriksaan runtime 12 Desember 2026 sekitar 11:44–11:50 WIB menemukan **SMA Production/source2 mempunyai 137 transaksi Unmatched karena belum dievaluasi**, bukan 137 hasil pencarian yang membuktikan data tidak ada di SAP. `bank_match_result_id` seluruhnya null; tidak ada matching run Production. Testing diperiksa terpisah dan tidak digunakan sebagai bukti Production.

| Scope | Bank canonical | Status aktual | Data SAP terkait 1–10 Desember |
|---|---:|---|---|
| SMA Production akun3 | 109 | Unmatched awal, 0 hasil matching | 130 baris GL; 101 transaksi punya nominal bertanda dan tanggal yang sama |
| SMA Production akun4 | 7 | Unmatched awal, 0 hasil matching | 7 baris GL; 5 transaksi punya nominal bertanda dan tanggal yang sama |
| SMA Production akun5 | 21 | Unmatched awal, 0 hasil matching | 17 baris GL; 17 transaksi punya nominal bertanda dan tanggal yang sama |
| SMA Testing akun1, Oktober | 259 | 223 finalized; 28 ambiguous; 8 perlu review | Hasil existing, tidak digabung dengan Production |

Total **123/137** transaksi Production mempunyai sekurangnya satu overlap tanggal dan nominal bertanda terhadap GL. Ini hanya bukti ketersediaan data; bukan kandidat unique, hasil full matching, bukti kapasitas tersisa atau izin approval. **127/137** mempunyai overlap nominal pada rentang1–10Desember tanpa mensyaratkan tanggal sama. Sisa transaksi belum dapat disebut tidak tercatat di SAP: pencarian grup, beda tanggal dan aturan lain belum dijalankan.

SAP run `73566258-d75e-4787-926b-e2f747cbc0ac` selesai12Desember10:55:07WIB, source2/version4/Production/SMA, periode1Januari–12Desember2026, **34.268 record/11objek**. Snapshot `3841020c-a775-4abe-8b85-5a780a12f9fe` berisi21.228JournalEntries. Streaming seluruh34.268row membuktikan canonical digest, setiap row hash, company/source/environment/CompanyDB dan fetched count valid. Empat audit sync queued/started/completed/coverage autentik. Tidak ada request live SAP pada task ini.

## Penyebab yang terverifikasi

1. **Worker rekonsiliasi tidak aktif.** `faros:reconciliation:health` menyatakan running=false. Antrean23job unreserved/attempts0 terdiri18WarmBankWorkspaceProjection dan5ProcessBankAutomationPublication. Ini bukan23matching run yang sudah mulai. Penyebab proses sebelumnya berhenti belum diketahui. Worker SAP dan worker rekonsiliasi adalah proses terpisah.
2. **Pembaca finansial menolak snapshot tahunan.** Pemanggilan read-only terhadap `SnapshotEvidence::readFinancial` untuk snapshot2026/cutoff10Desember, PHP512MiB, benar-benar mengembalikan `RECON_SNAPSHOT_MEMORY_BUDGET`. Proyeksi lengkap dari row terautentikasi berukuran **30.834.583bytes (29,4MiB)**, melampaui batas efektif **16.777.216bytes (16MiB)**. Keberhasilan ingestion/simpan snapshot tidak berarti reader matching dapat memakainya. Batas proyeksi terpisah dari PHP memory_limit. `SnapshotEvidence.php` baris109 menerapkan batas ini. Tidak ada bypass batas atau penggunaan snapshot parsial.
3. **Otomatisasi mengikat pencarian ke otoritas autoapproval Testing.** `BankMatchingAutomation::available(2)` false. `published()` keluar sebelum request matching bila available=false; `executor()` mensyaratkan `TestingWorkflowAccess`, yang mengharuskan source environment Testing. Ini mempertahankan independensi Production, tetapi membuat jalur otomatis Production tidak menghasilkan analisis kandidat. Menyalakan worker saja tidak menyelesaikan hambatan ini. Pencarian kandidat manual melalui existing `SmartBankMatching::request` berbeda dari autoapproval.
4. **Konfigurasi local currency source2 belum ada** (`sap.local_currencies.2=null`). Keempat GL rekening ditemukan dalam COA dengan AcctCurrency IDR, tetapi COA IDR tidak menggantikan verifikasi mata uang lokal company. Engine memerlukan mapping explicit untuk JE tanpa FCCurrency. Probe aktual berhenti di budget snapshot sebelum sampai pemeriksaan ini; tidak diklaim sebagai error engine aktual yang sudah dilewati. Snapshot juga mempunyai60.448baris jurnal seluruh tahun, sedangkan engine mempunyai batas50.000baris scan; dampak cutoff/filter perlu diuji saat perbaikan reader, bukan langsung dinaikkan.

PMI/source3 Production mempunyai dua run2025 gagal SAP_MEMORY_BUDGET/tanpa snapshot. Itu scope berbeda: tidak ada rekening atau transaksi PMI dalam daftar canonical ini. Kegagalan PMI bukan penyebab137Unmatched SMA.

## Bukti, tes dan pelestarian

- Evidence tersanitasi: `docs/evidence/bank-unmatch-diagnosis/2026-12-12/{inventory,verification,engine,after}.json`. Database transaction mode READ ONLY diterapkan pada helper; tidak enqueue, retry, process, approve atau mengubah config.
- Lima tes existing terfokus **PASS/28assertions**,28,649detik: oversized snapshot fail closed, bounded content/tamper rejection, local/foreign currency, unauthorized/Production automation dan source revision/company permission. `tests.xml` dan `tests.txt` adalah hasil akhir. Fixture memakai MySQLTesting yang dijaga TestDatabaseGuard dan transaksi rollback; bukan businessUAT/liveSAP.
- PHP lint helper PASS. Perbandingan sebelum/sesudah: finance_counts, seluruhcurrentstatus, source config dan akun sama.396canonicalbank,223allocations,5cases/5finalsnapshots,10SAPsnapshots/18syncruns tetap.33migrasiRan/tanpa migrasi baru; tidak ada tabel/relasi berubah.
- Percobaan helper awal diperbaiki setelah schema lookup (`sap_gl_account` seharusnya `gl_account`; snapshot tidak memiliki kolomsource_version) dan perbaikan input autentikasi audit memakai raw DBrecord, bukan cast Eloquentobject. Ini kesalahan helper diagnosis, bukan bukti aplikasi gagal membaca SAP. Tidak ada querywrite atau runtimeengine yang diubah.
- Tidak ada UI baru atau browser session digunakan: screenshot/browser acceptance tidak dilakukan. Audit trail task berupa scope, source IDs terikat, evidence aggregate, signed SAPaudit verification, test artifacts dan handover; tidak menambahkan finance/audit business event. CanonicalUAT tidak diubah.

## Panduan dan tindak lanjut konkret

Pada Koneksi SAP & Sync → Riwayat, pilih **SMA/Production**, gunakan run completed73566258/periode2026. Jangan menggunakan snapshot2025 untuk mutasi1–10Desember2026 atau mengganti ke Testing agar angka cocok. Pada Bank → Matching, Unmatched dengan0hasil berarti **belum dianalisis**, bukan bukti tidak ada transaksi SAP.

Perbaikan lanjutan perlu membatasi/proses-streaming proyeksi pembaca sesuai kebutuhan Bank sambil tetap mengautentikasi seluruh snapshot; mempertahankan kontrol limit/namespace/cutoff/currency/capacity; memverifikasi mapping mata uang lokal source2; memisahkan analisis kandidat Production dari approval independen; lalu memulihkan worker dan menjalankan pencarian pada137transaksi. Approval Production tetap melalui aktor independen sesuai workflow. Jangan memaksa123overlap menjadi Matched dan jangan mengubah limit hanya untuk melewatkan negatif. Task ini menyelesaikan diagnosis, belum melakukan perbaikan runtime atau rekonsiliasi finansial. Tidak membuka fase/gate baru.
