# Verifikasi pemulihan request Matching Bank

- `node.json`: 13/13 skenario lulus dengan source JS aktual dan fetch/DOM/timer sintetis.
- `browser.json`: 13/13 skenario yang sama lulus dalam native Chrome terisolasi; nol JavaScript exception.
- `runtime-assets.json`: ketiga aset yang disajikan server LAN sama dengan workspace. Dua tes Laravel penjagaan source revision/company rights lulus, 13 assertion, pada schema QA terisolasi.

Jalankan ulang dari root: `node scripts/test-bank-workbench-recovery.mjs` dan `python scripts/check-bank-workbench-recovery-browser.py` (Chrome lokal). Tes sintetis tidak membuat request matching atau mengakses database/SAP. Tidak mengukur durasi worker Production.

Setelah browser memuat versi lama, muat ulang sekali untuk mengambil cache key import terbaru. Timeout berikutnya dapat dipulihkan lewat **Coba lagi** pada run yang sama.
