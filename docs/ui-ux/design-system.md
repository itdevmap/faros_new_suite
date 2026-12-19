# Design system FAROS V3

Gunakan palet mint-green FAROS, sidebar hijau dengan logo FAROS di bagian atas, dan komponen Blade/CSS yang sudah dipakai workspace. Gunakan ikon registry, indikator aktif, akses keyboard, dan fokus yang terlihat. Referensi visual tersedia pada [aset UI](../ui-reference) dan [token terdahulu](../archive/legacy/ui-design-tokens.md).

| Token | Standar |
|---|---|
| Page dan surface | `--color-bg: #f1faf4`, `--color-surface: #ffffff` |
| Navigasi dan action | `--color-sidebar: #164b3b`, `--color-primary: #158454` |
| Teks dan batas | `--color-text: #17372d`, `--color-muted: #5d776c`, `--color-border: #d5e9df` |
| Feedback | `--color-success: #12814e`, `--color-warning: #a36a17`, `--color-error: #c54652` |
| Tipografi dasar | `--faros-font-sans` dengan Segoe UI dan fallback Arial/sans-serif. Shell memakai angka tabular. |
| Judul dan menu | Judul workspace 17?23 px mengikuti viewport, label menu 13 px, label grup 11 px. |
| Tinggi komponen | Header global 54 px, header workspace 62 px atau 55 px di layar sempit, kontrol header 34 px. |
| Sidebar | 240 px, 220 px pada viewport ?1200 px, 64 px ketika diciutkan, panel offcanvas pada viewport ?760 px. |
| Ikon dan jarak | Ikon navigasi 20 px, jarak kontrol header 8 px atau 5 px di layar sempit. |

- Pakai layout V3 dan header bersama. Judul yang panjang memakai ellipsis, sementara keterangan workspace bisa dibuka lewat kontrol informasi di sebelah judul.
- Mulai viewport 1024 px, shell desktop memakai sidebar 192 px dan jarak antarkomponen yang lebih rapat. Rekonsiliasi AR dan AP memakai tiga panel ketika area kerjanya mencapai 1040 px. Ukuran teks mengikuti ukuran bawaan komponen dan pengaturan browser.
- Pada susunan tiga panel AR/AP, filter bergulir di dalam kartunya. Daftar invoice menyajikan tiap dokumen dalam satu baris dengan pengguliran vertikal. Saat lebar kolom terbatas, Aksi menampilkan tanggal, payment terkait, dan nilai lengkap untuk invoice tersebut.
- Gunakan `faros-amount` pada nominal beserta mata uang, tanda minus, dan desimalnya. Biarkan kartu dan label menyesuaikan lebar yang tersedia agar angka tetap utuh dalam satu baris.
- Pada viewport ?1200 px, tombol Sumber membuka form yang sama dalam panel. Pada viewport ?760 px, tombol navigasi membuka sidebar offcanvas. Escape menutup panel aktif dan mengembalikan fokus ke pemicu.
- Pakai label aksesibel pada tombol ikon. Biarkan tab dan tombol membungkus ke baris berikut saat lebar terbatas. Pertahankan kolom tabel jika ruang cukup. Pada panel sempit, susun isi setiap baris menjadi kartu dengan label dari judul kolom. Gunakan gulir vertikal untuk daftar panjang.
- Gunakan filter server dan paginasi untuk tabel besar. Tampilkan status kosong, memuat, gagal, restricted, dan belum terverifikasi sesuai hasil.
- Form dan dialog mempertahankan scope dan validasi server serta memberi umpan balik ketika menyimpan atau memproses.

Sumber [CSS dasar](../../faros-app/public/css/faros.css), [CSS shell](../../faros-app/public/css/workspace-shell.css), [layout V3](../../faros-app/resources/views/layouts/dashboard-v3.blade.php), [komponen](../../faros-app/resources/views/components), [JavaScript shell](../../faros-app/public/js/v3-shell.js). Lihat [navigasi](navigation.md).
