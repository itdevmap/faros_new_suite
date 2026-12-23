# Pemulihan request Matching Bank

Scope: `bank-workbench.js`, cache key import pada `operations-v3.js` dan `control-v3.js`, tes request recovery dan dokumentasi. Perubahan lain yang sudah ada dipertahankan. Tidak ada perubahan database, aturan matching, hasil, alokasi, approval atau permission.

Acceptance: setiap request memakai signal baru; timeout menampilkan pesan Indonesia; retry pembacaan status memakai GET run yang sama, tanpa POST atau reload seluruh halaman; klik ganda tidak menimbulkan request paralel; page teardown membatalkan request tanpa error; pergantian sumber/sesi meminta reload; retry POST yang belum terkonfirmasi menggunakan jalur idempoten normal.

Verifikasi: simulasi request/timer terkontrol dengan source JS aktual pada Node dan native Chrome. Bukan UAT finansial operasional. Rollback: kembalikan delta recovery pada tiga file JS dan cache key import; tidak perlu rollback data.
