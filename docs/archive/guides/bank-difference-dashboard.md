> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Bank Difference pada Dashboard

Di Dashboard Keuangan, buka **Filter periode & laporan rinci**, pilih **1–31 Oktober 2026**, kemudian **Terapkan Periode**. Pada sumber SMA Testing yang diperiksa 23 November 2026, kartu menampilkan **Rp0 — Parsial: 1 / 2 rekening · 2026-10-31**.

Klik kartu **Bank Difference** untuk membuka Bank-to-GL pada rekening dan tanggal bukti tersebut. Saldo rekening ****5454 dan GL sama-sama Rp64.154.337,38; selisihnya Rp0. Rekening ****2133 belum mempunyai rekening koran approved pada tanggal tersebut, sehingga **total selisih seluruh rekening tetap belum dapat dipastikan**.

Angka pada kartu adalah **saldo bank dikurangi saldo GL** untuk pasangan rekening dengan bukti pada tanggal yang sama. Label Parsial wajib dibaca bersama angka: Rp0 parsial bukan bukti seluruh perusahaan seimbang, seluruh mutasi matched, atau closing disetujui. Selisih nonnol yang terbukti juga ditampilkan.

Jika memilih cut-off 18 November, kartu tetap **Belum tersedia**, karena belum ada saldo rekening koran pada tanggal tersebut. Sistem tidak menggunakan saldo Oktober sebagai saldo November.

Saat cache tampilan GL belum tersedia, worker menyiapkan bukti tampilan dari snapshot lokal yang sudah tersimpan. Jika ada saldo bank tetapi GL masih disiapkan, kartu menjelaskan **menyiapkan saldo GL; muat ulang setelah selesai**. Setelah worker selesai, gunakan tombol muat ulang Dashboard. Tidak ada sinkronisasi atau posting SAP dari filter ini. Jika saldo bank sendiri belum tersedia, menunggu worker tidak menggantikan rekening koran yang masih kurang.

Gunakan **Ctrl+F5** jika browser masih menampilkan kartu versi lama. Penyiapan bukti saat kondisi dingin bisa memerlukan waktu; batas eksekusi GET ringkasan Dashboard kini 60 detik, tanpa mengubah batas atau tindakan approval/POST.
