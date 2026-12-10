# Format nominal Working Capital — 10 Desember 2026

## Scope sebelum coding

Permintaan pengguna: pemisah ribuan dan dua angka desimal pada nominal. Scope: tampilan Working Capital (Ringkasan, Saldo Cut-off dan workspace mingguan), preview total, serta input nominal rencana AR/AP, reserve, biaya, funding dan atribusi actual. Format Indonesia: `1.234.567,89`. Nilai sumber, payload, perhitungan dan CSV tetap presisi DECIMAL(20,4); hanya tampilan dibulatkan ke dua desimal. Input fokus memperlihatkan presisi asli agar edit tidak menghilangkan desimal tersimpan. Nilai kosong tetap kosong/Belum tersedia.

Audit: `OperationalDashboard::money` memangkas nol desimal; Ringkasan mempunyai formatter lokal; weekly JS mempunyai formatter BigInt terpisah dan menerima input plain dot saja. Input saat ini memperlihatkan empat desimal tanpa grouping. Reuse formatter existing dengan opsi presisi, tanpa mengubah default modul lain. Backend validasi finance tetap canonical decimal, bukan string berseparator.

Ownership: `faros-app/app/Support/OperationalDashboard.php` (opsi format saja); Blade `weekly-workspace`, `cash-consolidation`, `working-capital` (formatter Laporan), `weekly/overview`, `weekly/editor`, `weekly/invoices`, `weekly/funding`, `weekly/funding-positions`, `weekly/actual`, `weekly/print`; JS `weekly-workspace.js` dan helper amount baru; focused unit/browser tests; dokumen/evidence/handover. Pertahankan seluruh perubahan pencarian sebelumnya pada file bersama. Audit tambahan memastikan Laporan existing menggunakan formatter lokal yang sama sehingga perlu opsi dua desimal juga; alur legacy lainnya tidak diubah.

Acceptance: fixed dua digit termasuk `0,00`; grouping dan pembulatan tepat tanpa float, termasuk negatif/nominal besar/carry; input lokal dinormalisasi sebelum dikirim; nilai presisi empat digit yang tidak diedit tidak berubah; invalid/over-allocation tetap ditolak; pencarian live/paging mempertahankan format dan pilihan; default formatter modul lain sama. Tidak ada schema/migration, SAP request/write, sync, approval atau mutasi keuangan aktual.

Rollback: simpan preimage working copy sebelum mengedit; pulihkan hanya hunks format dari preimage, jangan Git restore seluruh file yang berisi pekerjaan pencarian. Fase berjalan tetap; tidak ada deployment Production. Relasi tetap account → source/snapshot → AR/AP analysis → pilihan draft → approval/snapshot, tanpa tabel baru.

## Implementasi

Formatter existing mempunyai opsi `money(value, currency, 2)` dan helper angka `amount(value, 2)`. Semua penggunaan default tanpa opsi tetap mempertahankan perilaku modul lain. PHP menggunakan `bcround` HalfAwayFromZero, preview JavaScript menggunakan BigInt berskala empat desimal, tanpa float. Ringkasan, cut-off, tabel, forecast, budget/actual, laporan dan print menggunakan dua angka desimal tetap; CSV sumber tetap canonical.

Helper baru `public/js/working-capital-money.js` menangani format input dan serialisasi. `data-wc-amount` hanya dipasang pada input uang, tidak pada persentase/jumlah rekening. Nilai asli disimpan di state/dataset sementara browser. Saat fokus, pemisah ribuan dilepas untuk edit dan pecahan asli diperlihatkan (minimum dua, hingga empat digit jika bermakna). Blur menampilkan grouping dan dua desimal. `formdata` mengirim nilai canonical empat digit melalui API existing, termasuk funding/actual. Input kosong tidak berubah menjadi nol. Grouping rusak, negatif pada field nominal positif dan presisi berlebih ditolak; batas outstanding tetap diperiksa existing.

Input yang dipulihkan dari hasil pencarian live dihidrasi kembali dari canonical state, sehingga pembulatan tampilan tidak menimpa nominal yang dipilih. Biaya yang diedit hanya PIC/catatannya tetap membawa nominal asli. Data sumber, approval, audit view/save/revision, model, permission dan schema tidak berubah. Tidak ada fingerprint analisis yang diubah atau SAP write/sync.

```mermaid
flowchart LR
    Source[Saldo / payload DECIMAL 20,4] --> Display[Formatter tampilan dua desimal]
    Source --> Raw[State input presisi asli]
    Raw --> Display
    Edit[Input format Indonesia] --> Canonical[Normalisasi string empat desimal]
    Canonical --> Existing[Validasi dan workflow FAROS existing]
```

## Panduan singkat

- Tampilan: `Rp1.234.567,89`, `Rp1.000,00`, `Rp0,00`; tidak tersedia tetap **Belum tersedia**.
- Pada input, ketik misalnya `1.234.567,89` atau `1234567,89`; gunakan koma untuk pecahan dan titik untuk ribuan. Format plain dari kode existing tetap diterima bila tidak menyerupai grouping Indonesia. `1.234` berarti seribu dua ratus tiga puluh empat; gunakan `1,234` untuk pecahan.
- Saat meninggalkan input, nilai ditampilkan dengan dua desimal. Nilai sumber `12.500,1256` tampil `12.500,13`; membuka lalu meninggalkan kolom tanpa edit tetap menyimpan `12500.1256`, bukan `12500.1300`.
- Muat ulang halaman setelah pembaruan; gunakan Ctrl+F5 bila modul JavaScript lama masih tersimpan.

## Hasil pengujian

- **2 unit tests / 39 assertions PASS**: nol, negatif, half-away rounding, carry, nominal besar di atas batas integer aman JavaScript, null serta default formatter modul lain. [Output](../evidence/wc-amount-format/2026-12-10/unit-tests.txt).
- **6 focused feature/regression tests / 57 assertions PASS**: render invoice/cut-off tanpa financial writes; nominal parsial dan forecast eksak; over-allocation/duplicate; immutable approval/revisi; CSV/print/export scope; global source revision/environment/read-only guards. [Output](../evidence/wc-amount-format/2026-12-10/feature-tests.txt).
- **23 Chrome checks PASS**, 0 exception JS: locale/parser/nominal besar, dua desimal pada AP/reserve/AR/cut-off/Ringkasan, hidden four-decimal serialization, fokus/blur tanpa edit, save/reload canonical `12500.1256`, edit PIC tidak membulatkan nominal, pencarian live mempertahankan format/pilihan, over-allocation, expense dialog/canonical reload, FormData funding/actual, mobile tanpa page overflow, tanpa request SAP. [Hasil](../evidence/wc-amount-format/2026-12-10/browser/results.json).
- Screenshot desktop 1672×941 dan mobile 390×844 diperiksa secara visual: [AP](../evidence/wc-amount-format/2026-12-10/browser/ap-amount-desktop.png), [Saldo Cut-off](../evidence/wc-amount-format/2026-12-10/browser/cutoff-amount-desktop.png), [AR mobile](../evidence/wc-amount-format/2026-12-10/browser/ar-amount-mobile.png). Green Premium dan scroll tabel existing tetap; tidak ada theme/framework baru.
- `php -l` formatter dan kedua file test PASS; `git diff --check` PASS (notifikasi CRLF normalisasi Git bukan kegagalan). [33 migration existing Ran](../evidence/wc-amount-format/2026-12-10/migration-status.txt), tidak menjalankan migration baru.
- Semua browser/draft memakai database Testing guarded dan identitas synthetic terisolasi. Identitas QA ditutup/dinonaktifkan, server/browser milik pengujian berhenti. Server/worker pengguna, sumber aktual, approval dan saldo aktual tidak dimutasi. Event audit view/save/revision existing tetap; tidak perlu event financial mutation untuk format tampilan.

Dua percobaan browser pertama berhenti pada pemeriksaan fokus: Chrome headless tanpa focus emulation mengubah activeElement tetapi tidak mengirim focusin. Pemeriksaan terisolasi membuktikan listener berjalan saat focus emulation diaktifkan; runner diperbaiki dan seluruh 23 pemeriksaan diulang PASS. Raw hasil/capture percobaan pertama/kedua dipertahankan, bukan dilaporkan PASS. Tidak ada runtime bypass untuk menutupi kegagalan tersebut.

Perubahan ini tidak membulatkan saldo sumber/payload atau mengubah CSV ke format lokal. Presisi lebih dari dua digit hanya diperlihatkan saat edit bila memang ada. Pengujian teknis terisolasi bukan klaim business UAT/SAP live atau benchmark 15k/10 pengguna; canonical checklist UAT dan fase/gate Production tetap.

File aktual: formatter PHP existing; 10 Blade yang disebut pada scope; `public/js/weekly-workspace.js`; helper baru `public/js/working-capital-money.js`; unit test baru `tests/Unit/WorkingCapitalMoneyTest.php`; satu method test tambahan pada `tests/Feature/WeeklyWorkspaceTest.php`; runner `scripts/working-capital-money-browser.py`; dokumen dan bukti. Preimage working copy termasuk perubahan pencarian sebelumnya berada dalam [folder rollback](../evidence/wc-amount-format/2026-12-10/preimages/manifest.json). Daftar file/checksum/hasil akhir dalam [verification.json](../evidence/wc-amount-format/2026-12-10/verification.json).
