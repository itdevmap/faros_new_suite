# Data aktif, versi bersama dan histori

Implementasi 22 Desember 2026 memisahkan identitas operasional dari bukti ekstraksi. Snapshot tetap menjadi bukti immutable pada waktunya; snapshot baru mengacu pada versi dokumen yang sudah ada bila isinya identik. Ekstraksi kumulatif tetap membaca ulang periode lengkap dari SAP agar saldo/status terbaru tidak dicampur dengan saldo snapshot lama.

Identitas SAP memakai company, source, environment, CompanyDB, object dan source key. `sap_current_documents` memuat satu pointer aktif per identitas. `sap_document_versions` mengikat isi ke baris sumber asli. Manifest berurutan `sap_snapshot_row_sets` dan `sap_snapshot_row_links` memungkinkan beberapa snapshot membaca versi fisik yang sama. Pembaca tetap memverifikasi namespace, urutan, seluruh isi, hash publikasi dan audit. Query biasa dibatasi per snapshot/object; hash streaming mengambil ID berurutan dahulu kemudian baris melalui primary key, tanpa menyortir seluruh payload terenkripsi per halaman. Versi lama dan manifest tidak dapat diubah atau dihapus melalui operasi biasa. Trigger menolak penambahan baris fisik pada publikasi/analisis yang membership-nya sudah disegel.

Ketidakhadiran hanya ditandai `MISSING_IN_COVERAGE` pada object dan tanggal yang tercakup ekstraksi period lengkap. Ekstraksi parsial/open-items tidak dianggap sebagai penghapusan global. Pointer current adalah indeks turunan, bukan bukti approval atau izin melakukan posting SAP.

AR/AP menyimpan fakta per versi hasil dan membership per analysis run. Reader dengan filter run mengembalikan konteks run yang diminta, sementara `origin_run_id` mempertahankan pemilik asli untuk autentikasi index hash. Pencarian berdasarkan ID saja mempertahankan pemilik historis; tindakan exception memakai resolver current yang memverifikasi analisis terkait. Metadata tanggal ekstraksi portofolio berasal dari konteks run. Perubahan saldo, aplikasi pembayaran, relasi, status, aging atau hasil verifikasi tetap menghasilkan versi fakta baru. Kandidat spekulatif AR/AP tidak dibuat.

Bank tetap mengevaluasi seluruh kandidat yang dibutuhkan untuk penentuan kapasitas, lalu menyimpan maksimal lima kandidat per hasil. Kandidat identik pada mutasi dan namespace yang sama memakai record fisik bersama. Membership menyimpan rank per hasil; urutan dan ID kandidat terikat pada signed result. Kandidat yang masih direferensikan tidak boleh dipangkas oleh retensi.

Refresh otomatis dapat memakai ulang run Bank selesai jika seluruh publikasi, cakupan, hari ekstraksi WIB, cut-off, daftar mutasi, kode engine, aturan, konfigurasi rekening dan state finansial tetap setara. Checkpoint audit mengikat current state, reservation, allocation dan epoch perubahan finansial. Perubahan kapasitas/hold/policy atau input SAP baru menggagalkan reuse. Retry eksplisit tetap meminta evaluasi baru. Reuse tidak membuat kasus, reservation atau approval tambahan.

AR/AP memakai identitas input publikasi yang setara untuk memilih analisis existing pada cut-off, currency, periode dan versi engine yang sama. Pergantian hari ekstraksi atau perubahan input membutuhkan validasi baru. Fakta identik hasil validasi tersebut tetap dibagi melalui referensi.

Pemakaian ulang sengaja konservatif: perubahan input SAP atau perluasan periode dapat menjalankan ulang matching seluruh rekening untuk menilai kompetisi kandidat dan kapasitas. Implementasi ini belum melakukan invalidasi komputasi per kelompok dependensi. Hasil aktif tetap satu per mutasi; versi identik tidak disalin menjadi payload/kandidat baru.

Manifest run AR/AP dan hasil Bank baru dikompresi lossless sebelum enkripsi menggunakan codec existing. Reader juga menerima encrypted JSON lama. Representasi kompresi tidak mengubah hash logis. Histori, alokasi, kasus, approval dan audit tidak dihapus. Retensi existing untuk analisis lama tetap melindungi bukti terikat dan batas umur yang berlaku. Tidak ada penghapusan otomatis bukti finansial berdasarkan umur.

## Operasi dan rollback

Migrasi additive: `2026_12_22_000002`–`000004`. Migrator lokal khusus memverifikasi host 127.0.0.1:3306, schema dan runtime user yang tepat; akun migrator hanya dimuat sementara. Runtime mendapat SELECT/INSERT pada bukti immutable, UPDATE terbatas pada indeks current, serta SELECT view logis. Gunakan backup seluruh database termasuk view, trigger, manifest, versi dan audit; ekspor tabel sumber saja tidak cukup untuk restore.

Dari root repositori, `php scripts/operational-lifecycle.php --source=1` memberi inventaris agregat dan digest bukti tanpa credential atau detail dokumen. Adopsi awal harus menunjuk snapshot asli secara eksplisit: `--source=1 --adopt=<uuid> --apply`. Tanpa `--apply` hanya menampilkan rencana. Service menolak indeks current yang sudah terinisialisasi, pending source, snapshot stale/nonaktif, source version yang berbeda, atau bukti yang tidak autentik. Adopsi mengautentikasi seluruh sumber sebelum dan sesudah pembuatan referensi, dalam transaksi dan source lock. Baris legacy tidak ditambah, ditulis ulang atau dihapus.

Setelah referensi baru terisi, rollback schema ditolak. Pertahankan reader logical/reference dan codec ECV1 walaupun writer dimatikan; lakukan perbaikan maju. `FAROS_SAP_SHARED_DOCUMENT_VERSIONS=false` menghentikan writer SAP bersama untuk publikasi berikutnya, tetapi tidak mengubah reader maupun histori yang sudah tersimpan. Restart worker secara graceful setelah deployment agar engine dan reader konsisten.

Ukuran file InnoDB tidak otomatis menyusut. Perubahan ini membatasi pertumbuhan salinan berikutnya; angka penghematan aktual harus diukur terpisah dari ukuran logical payload dan free pages. Tidak ada klaim bahwa seluruh histori lama sudah direklamasi.
