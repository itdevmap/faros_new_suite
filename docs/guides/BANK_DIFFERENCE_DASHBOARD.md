# Bank Difference pada Dashboard

Di Dashboard Keuangan, buka **Filter periode & laporan rinci**, pilih **1–31 Oktober 2026**, kemudian **Terapkan Periode**. Pada sumber SMA Testing yang diperiksa 23 November 2026, kartu menampilkan **Rp0 — Parsial: 1 / 2 rekening · 2026-10-31**.

Klik kartu **Bank Difference** untuk membuka Bank-to-GL pada rekening dan tanggal bukti tersebut. Saldo rekening ****5454 dan GL sama-sama Rp64.154.337,38; selisihnya Rp0. Rekening ****2133 belum mempunyai rekening koran approved pada tanggal tersebut, sehingga **total selisih seluruh rekening tetap belum dapat dipastikan**.

Angka pada kartu adalah **saldo bank dikurangi saldo GL** untuk pasangan rekening dengan bukti pada tanggal yang sama. Label Parsial wajib dibaca bersama angka: Rp0 parsial bukan bukti seluruh perusahaan seimbang, seluruh mutasi matched, atau closing disetujui. Selisih nonnol yang terbukti juga ditampilkan.

Dashboard Keuangan dapat menampilkan **saldo terakhir tersedia** pada satu tanggal rekening koran approved yang sama, paling akhir sebelum atau pada cut-off. Tanggal saldo bank dan batas snapshot SAP ditampilkan terpisah. Selisih historis ini tidak menjadi saldo terverifikasi pada cut-off yang lebih baru. Tidak ada pencampuran saldo terakhir dari tanggal yang berbeda antar rekening. Menu yang mensyaratkan tanggal cut-off tepat tetap membutuhkan bukti tepat pada tanggal tersebut.

Saat cache tampilan GL belum tersedia, worker menyiapkan bukti tampilan dari snapshot lokal yang sudah tersimpan. Panel Bank Difference menunjukkan jumlah rekening yang sudah dibandingkan dan terus memeriksa hasil secara otomatis, termasuk saat AR/AP dan ringkasan lainnya sudah siap. Angka yang baru tersedia tetap diberi label **Parsial** selama cakupan belum lengkap. Halaman diperbarui ketika jumlah pasangan atau hasil pemeriksaan berubah; status yang sama tidak memicu muat ulang berulang. Jika koneksi terputus atau batas pemeriksaan tercapai, pilih **Coba periksa kembali**.

Bank Difference yang buktinya sudah lengkap juga dapat tampil lebih dahulu saat ringkasan lain masih disiapkan. Angka AR/AP atau proyeksi yang belum tersedia tetap menunggu pemeriksaannya sendiri.

Tidak ada sinkronisasi atau posting SAP dari pemeriksaan ini. Jika saldo bank sendiri belum tersedia, menunggu worker tidak menggantikan rekening koran yang masih kurang. Nilai nol yang terbukti berbeda dari **Belum tersedia**. Ringkasan yang telah disiapkan tidak berarti rekonsiliasi atau closing sudah disetujui.

Perbaikan pembaruan Bank Difference tanggal 13 Desember 2026 dan bukti pengujiannya: [hasil pemeriksaan](../reviews/BANK_DIFFERENCE_READY_20261213.md).

Gunakan **Ctrl+F5** jika browser masih menampilkan kartu versi lama. Penyiapan bukti saat kondisi dingin bisa memerlukan waktu; batas eksekusi GET ringkasan Dashboard kini 60 detik, tanpa mengubah batas atau tindakan approval/POST.
