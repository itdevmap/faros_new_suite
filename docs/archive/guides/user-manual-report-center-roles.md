> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# FAROS — Laporan dan Dynamic Roles

Panduan CR A–E, 17 November 2026. Pakai aplikasi dan akun existing. Tidak ada password baru/default dan tidak ada grant keuangan otomatis. Semua laporan dibuka melalui menu, tab, tombol dan drill-down aplikasi.

## Menyiapkan akses laporan

1. Login sebagai Admin konfigurasi yang berwenang → **Administrasi → Roles → Buat Role**. Gunakan code permanen, nama dan deskripsi yang jelas. Role baru tidak mendapat user/perusahaan otomatis.
2. Pilih izin yang diperlukan. Contoh role khusus pembaca Bank: `reports.bank.view`, `bank.statement.view`, `bank.match.view`. Izin modul tersebut dapat berasal dari role existing pengguna; akses efektif adalah gabungan role aktif dengan Company Access.
3. Untuk capture tambahkan `reports.capture`. Untuk Excel/PDF/cetak tambahkan `reports.bank.export` beserta view yang sama. Untuk laporan lain ganti jenis dengan ar, ap, working_capital, consolidated atau audit_closing. Export WC juga membutuhkan `working_capital.export`. Izin report view tidak memberi financial review/approve.
4. **Administrasi → Pengguna** → pilih akun yang berwenang → Berikan role. **Company Access** → pengguna dan perusahaan → View Ya. Approval scope tetap Tidak bila hanya membaca laporan. Scope approval memerlukan permission approval dan aktor independen, bukan hak Admin konfigurasi.
5. **Pengguna → Periksa Akses Efektif** membantu menemukan permission/dependency/company scope yang masih kurang. Role Management existing tetap utuh; untuk menu baru, tambahkan custom report role melalui Admin dan pastikan Company Access. System roles dikunci.

Jangan memberi grant kepada diri sendiri untuk menaikkan hak. Semua penambahan permission atau view/approval scope sendiri harus dilakukan Admin independen yang berwenang. Gunakan akun kolega resmi, bukan akun QA/dummy. Bila hanya ada satu Admin, ia tetap bisa mengatur custom report role untuk pengguna lain yang sah; tidak perlu membuat Admin kedua hanya untuk membaca laporan sebagai pengguna tersebut.

## Membaca laporan dari menu

1. Pilih **Laporan** di sidebar. Menu hanya terlihat jika minimal satu jenis laporan dan company scope efektif tersedia. Tab yang tidak diizinkan tidak muncul; backend tetap menolak akses langsung tanpa izin.
2. Enam tab: **Laporan Bank, Laporan AR, Laporan AP, Laporan Working Capital, Laporan Konsolidasi, Audit & Closing**.
3. Pilih perusahaan yang diotorisasi, Testing/Production, currency dan cut-off. Pilihan dapat lebih dari satu perusahaan. Sumber dan bank mengikuti perusahaan/environment/currency. Bila mengganti environment, terapkan filter untuk memperbarui sumber; Reset mengembalikan default scope, tidak mengubah data.
4. Bank/AR/AP/konsolidasi: periode akhir mengikuti cut-off, maksimum366hari. Sumber dan bank tertentu hanya boleh dari perusahaan terpilih. AR/AP memerlukan akun kontrol; Customer/Supplier memakai kode BP exact. Tidak ada pemetaan akun otomatis antarperusahaan; jika kode kontrol berbeda, buat laporan terpisah.
5. Working Capital memakai cut-off Minggu, as-of dan horizon1–13minggu. Budget Mingguan/baseline, Actual/Variance, Rencana AR/AP, Forecast dan Funding Holding berbeda. Future actual atau bukti belum lengkap tetap belum tersedia. Proposal funding tidak menjadi saldo cash riil.
6. Klik **Terapkan Filter** dan tunggu respons. Tombol dinonaktifkan selama proses untuk mencegah pengiriman ganda. Tidak ada progress persen buatan. Tab memakai navigasi parsial; konteks umum dipertahankan, sedangkan filter yang tidak relevan tidak dipaksakan ke jenis lain.
7. Baca KPI dan detail dengan pagination. Filter status membatasi detail; total dan pengecualian tetap untuk seluruh scope, tidak dibuat seolah semua telah lengkap. Klik **Bukti & tindak lanjut** lalu **Buka modul terkait** bila mempunyai hak modul tersebut.

“Belum tersedia” bukan nol. Verified cutoff tidak otomatis membuktikan seluruh mutasi periode matched. Bank Matched bukan AR/AP Settled. Readiness hanya scope terpilih, bukan approval tutup buku perusahaan atau statutory consolidation. Laporan konsolidasi satu currency, tanpa FX/eliminasi statutory otomatis. Workflow/SLA merupakan status saat capture, bukan time travel status historis pada tanggal cutoff. SLA jam merupakan ambang analisis, bukan janji kontrak.

## Snapshot, Excel, PDF dan cetak

1. Setelah preview sesuai, pilih **Simpan Snapshot**. Ini menyimpan bukti/parameter/versi/hash dan waktu, bukan approval finansial atau posting SAP. Sukses ditampilkan setelah transaksi dan audit tersimpan.
2. Pilih **Ekspor Excel**, **Ekspor PDF**, atau **Cetak** pada snapshot jika berizin. Excel merupakan workbook asli dengan sheet data dan Scope dan Bukti. Nilai finansial >15digit disimpan sebagai teks exact untuk menghindari pembulatan Excel; nilai lebih kecil memakai numeric4decimal.
3. PDF dirender lokal; tidak mengambil URL eksternal. Cetak membuka tampilan khusus dengan cutoff/currency/scope/hash. Seluruh file memakai scope snapshot yang sama, termasuk unknown. Laporan WC lebar memakai A3 landscape pada PDF.
4. Tombol unduh menampilkan proses sebenarnya dan mencegah klik ganda. Bila gagal/timeout, periksa pesan lalu ulangi; jangan menganggap file sudah berhasil diunduh. Akses diperiksa lagi setelah file selesai dibuat. Revoke saat proses berjalan menahan file.
5. **Riwayat Laporan → Buka Snapshot** membuka hasil terdahulu. Grant member/peer sekarang tetap diperiksa. Snapshot lama tidak dihitung ulang setelah resync dan tidak diedit. Replay request sama tidak membuat duplikat; parameter berbeda membutuhkan request baru.

File dibuat on-demand, privat/no-store; tidak ada link publik atau email keluar. File temporary Excel dihapus sesudah bytes dibaca. Batas Excel2000baris dan PDF500baris; persempit filter dan buat snapshot baru bila terlalu besar. Tidak mengekspor diam-diam sebagian data. CSV laporan Phase10 lama tetap didukung melalui fitur legacy existing, dengan hak all-module lama; granular Bank-only tidak membuka snapshot legacy gabungan.

## Mengubah role dan permission

**Roles** menyediakan pencarian dan pagination. Buka role khusus → ubah nama/deskripsi → Tinjau & Simpan Metadata. Code permanen, system role dan role milik pengubah dikunci. Versi/revision mencegah editor lama menimpa perubahan terbaru.

**Menu Permissions** mengatur view; **Action Permissions** mengatur tindakan dari registry yang sama. Delapan action: view/create/update/delete/review/approve/export/manage. Tindakan tanpa handler ditandai tidak berlaku, tidak membuat endpoint atau permission fiktif. Permission tab lain dipertahankan. Tinjau diff sebelum konfirmasi. Export tanpa view jenis sama ditolak. Delete tidak disediakan untuk snapshot/audit/evidence immutable.

Perubahan berlaku pada pemeriksaan server berikutnya, termasuk halaman, submit dan download. Tidak ada permission cache permanen yang harus dibersihkan manual. UI menu yang masih terbuka dapat dimuat ulang untuk menyesuaikan hak terbaru.

## Approval Matrix

1. Admin berwenang → **Approval Matrix → Draft Versi**. Pilih perusahaan, transaction type, environment, currency, code, batas nominal dan role preparer/reviewer/approver. Masing-masing role wajib mempunyai permission tahap yang sesuai; satu orang tetap tidak boleh mengisi beberapa tahap.
2. Nominal minimum inklusif, maksimum eksklusif; maksimum kosong berarti tanpa batas. Untuk policy pertama, rentang harus mencakup0 sampai tak terbatas. Untuk membagi beberapa tier, siapkan draft yang saling melengkapi dan publikasikan set perubahan sekaligus. Gap/overlap ditolak.
3. Pembuat draft tidak dapat mempublikasikan draft sendiri. **Admin independen berwenang** memilih draft satu scope yang sama → Tinjau & Publikasikan Pilihan. Publication mengaktifkan tambahan pembatasan untuk kasus baru; bukan financial approval.
4. Versi published/steps/binding immutable. Gunakan **Buat versi baru** untuk koreksi. Kasus yang sudah berjalan mempertahankan versi lamanya. Funding dua perusahaan mengikat policy masing-masing perusahaan bila dikonfigurasi.
5. Rekening koran manual tanpa sumber SAP tetap memakai bukti rekening koran dan policy yang sama, dengan identitas SAP kosong; bukan hasil SAP live. Statement mengikat policy saat submit; Bank/AR/AP/Holding/WC saat create. Authority amount berasal dari data canonical server (gross statement movements, bank allocations/one transfer leg, document total, budget AR+AP, atau funding amount). Nominal tidak dapat diganti lewat permintaan approve. Amount unknown, role nonaktif, scope berubah atau binding tidak sah menahan proses.

Policy tambahan tidak menggantikan bukti eksternal, kemampuan company approval, kapasitas dana, exact amounts, source/cutoff rules atau tiga aktor. Kasus sebelum publikasi pertama tetap memakai kebijakan existing. Tidak ada auto-approval, perubahan dokumen SAP, atau deactivation shortcut untuk menghindari policy.

## Audit dan troubleshooting

**Administrasi → Audit Trail** → filter perusahaan/action/tanggal WIB → detail. Perubahan role mencatat actor, request ID, UTC timestamp, scope, before/after dan hasil; metadata role/permisson dan publication/binding ikut audit bertanda tangan. Verifikasi Rantai Audit memeriksa chain/head pada saat pemeriksaan, bukan validasi data SAP/bank.

403: minta Admin memeriksa role, dependency, Company Access aktif dan peer yang termasuk. Tanpa grant company, role saja tidak cukup. Source/cutoff stale: perbaiki bukti di modul asal lalu buat capture baru. Error integritas: tahan proses dan periksa audit, jangan mengedit tabel atau bypass guard. Error editor revision: muat ulang lalu review perubahan lagi. Tidak ada record: tampilkan empty state, jangan seed angka agar terlihat terisi.

Verifikasi data finansial SAP, Gmail consent, scanner, worker dan UAT nyata memerlukan evidence eksternal di luar CR ini. Setup atau metadata koneksi yang dikerjakan sesi lain tidak dianggap bukti finansial live. Screenshot QA berasal dari schema Testing dengan kontrak sintetis, bukan SAP live atau sertifikasi Production.
