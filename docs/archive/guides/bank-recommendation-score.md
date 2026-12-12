> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- BANK_REFERENCE_EXCEPTION_20261119 -->
Keputusan terbaru pengguna19November2026: referensi bank sementara dianggap memenuhi syarat dan memperoleh poin referensi penuh sesuai bobot run, sampai validasi diaktifkan kembali. Bukti kecocokan asli tetap dicatat terpisah; UI menandai pengecualian. Contoh60 menjadi90 bila hanya referensi yang kurang. Syarat lain dan keunikan tetap wajib. [Panduan pengecualian](bank-reference-exception.md). Penjelasan referensi ketat di bawah berlaku saat pengecualian tidak aktif dan untuk hasil historis sebelum kebijakan ini.
<!-- /BANK_REFERENCE_EXCEPTION_20261119 -->

# Cara membaca rekomendasi dan skor rekonsiliasi bank

19 November 2026. Buka Rekonsiliasi Bank → Matching → pilih transaksi → **Rincian skor …/100** pada kandidat SAP. Rincian menampilkan bobot aturan saat pencarian dijalankan, poin yang benar-benar diperoleh dan jumlahnya. Bukti terautentikasi untuk contoh pengguna ada di [actual-score.json](../../evidence/bank-layout-score/2026-11-19/actual-score.json).

Skor adalah penjumlahan aturan deterministik untuk mengurutkan rekomendasi. Ini bukan probabilitas, model AI, tingkat akurasi hasil uji historis atau persentase kelengkapan seluruh pemeriksaan. Tidak ada ketentuan “skor minimal60/80/90 otomatis disetujui”. Kelayakan dan approval diperiksa terpisah dari skor.

| Komponen | Bobot default | Kapan mendapat poin |
|---|---:|---|
| Nominal |30|Sisa nominal mutasi bank sama persis dengan sisa kapasitas baris GL SAP dan nilainya positif. Perbandingan memakai decimal tepat, bukan pembulatan float. Jika berbeda mendapat0. |
| Referensi |30|Field referensi mutasi bank tersedia dan cocok utuh dengan salah satu referensi kandidat SAP setelah spasi awal/akhir dibuang dan huruf diseragamkan menjadi kapital. Tidak memakai kemiripan teks, substring atau menebak nomor dari deskripsi. Jika kosong/tidak sama mendapat0. |
| Hubungan dokumen |20|Hubungan payment–jurnal–rekening bank terbukti, termasuk akun kas/bank, nominal, arah, mata uang, tanggal serta bukti tidak dibatalkan/reversal yang dipersyaratkan. Jurnal manual memakai bukti identitas jurnal dan rekening bank yang sesuai. Jika hubungan tidak terbukti mendapat0. |
| Tanggal |10|Jarak absolut tanggal bank dengan tanggal baris GL maksimal7 hari kalender, dan kedua tanggal tidak melewati cut-off. Poin berkurang menurut rumus di bawah. |
| Mitra bisnis |10|Saat ini selalu0 karena sumber bank belum menyediakan identitas business partner terverifikasi. Nama/nomor BP di SAP saja tidak cukup untuk menyatakan kedua pihak cocok. |
| Jumlah bobot |100|Jumlah poin kandidat berasal dari lima komponen di atas. |

**Contoh60/100 pada gambar pengguna telah diperiksa dari kandidat tersimpan yang ditandatangani**, bukan diperkirakan dari gambar: nominal30 + referensi0 + hubungan dokumen20 + tanggal10 + mitra bisnis0 = **60**. Selisih tanggal0hari. Seluruh delapan hard constraints pada contoh bernilai true kecuali strong_reference=false; karena itu kandidat masih Perlu Review. Field referensi bank pada detail tidak tersedia. Referensi yang hanya ada di sisi SAP tidak menghasilkan30 poin.

Rumus tanggal untuk jarak `d`:

`poin_tanggal = floor(bobot_tanggal × (8 − d) / 8)`

Rumus hanya berlaku jika `d ≤ 7` dan kedua tanggal `≤ cut-off`; jika tidak, poin0 dan syarat tanggal gagal. `floor` berarti pembulatan ke bawah ke bilangan bulat. Dengan bobot default10:

| Selisih hari |0|1|2|3|4|5|6|7|Lebih dari7 / melewati cut-off|
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| Poin tanggal |10|8|7|6|5|3|2|1|0|

Karena10 poin mitra bisnis belum diberikan, maksimum efektif default saat ini adalah **90/100**, meskipun pasangan memenuhi seluruh syarat wajib. Skor tidak dinormalisasi ulang menjadi100. Pasangan90 dapat diproses otomatis jika unik dan seluruh syarat lain terpenuhi; kandidat60 tidak otomatis lolos hanya karena nominal dan tanggalnya sama. Jika ada aturan bobot lain yang diterbitkan secara sah, gunakan bobot pada run kandidat tersebut, bukan tabel default ini. Publikasi bobot baru tidak mengubah skor atau bobot historis kandidat lama.

| Pemeriksaan wajib pada “Alasan & hubungan dokumen” | Arti |
|---|---|
| namespace_currency |Mata uang kandidat sama dengan mutasi bank. Isolasi company/source/environment/CompanyDB juga diperiksa oleh konteks sumber sebelum kandidat dipakai. |
| direction |Dana masuk/keluar bank searah dengan baris bank pada jurnal SAP. |
| within_seven_days_and_cutoff |Jarak tanggal maksimal7 hari dan kedua tanggal tidak melewati cut-off. |
| positive_capacity |Kedua sisa kapasitas masih positif. |
| exact_residual_amount |Kedua sisa nominal sama persis. |
| strong_reference |Referensi bank tersedia dan cocok utuh dengan referensi SAP. |
| verified_relationship |Hubungan dokumen, jurnal dan rekening bank terverifikasi sesuai kontrak bukti. |
| search_coverage_complete |Pencarian mempunyai cakupan bukti yang lengkap. Batas kandidat atau bukti yang terpotong tidak dianggap lengkap. |

Setelah itu sistem masih membutuhkan pasangan yang **unik**, tanpa konflik reservasi/alokasi atau hold, sumber/versi/snapshot yang sah, hak akses pelaksana dan kebijakan approval yang berlaku. Keputusan manusia yang mengembalikan/menolak kasus tidak dilewati. Kandidat ditata dengan kandidat eligible lebih dahulu, lalu skor tertinggi, lalu identitas ekonomi sebagai urutan stabil jika seri. “Teratas” berarti urutan rekomendasi, bukan persetujuan.

Perubahan tampilan ini tidak mengubah bobot, rumus, hasil matching, approval atau data bank/SAP. Deskripsi panjang kini dibungkus di dalam selnya; nominal dan status tetap di kolom masing-masing. Klik transaksi untuk membaca uraian penuh pada detail. Tekan Ctrl+F5 jika gaya lama masih tersimpan di browser.

Sumber implementasi: [BankCandidateGraph.evaluate](../../../faros-app/app/Services/Reconciliation/BankCandidateGraph.php), [BankMatchingRules.DEFAULT_WEIGHTS](../../../faros-app/app/Services/Reconciliation/BankMatchingRules.php), [SmartBankMatching](../../../faros-app/app/Services/Reconciliation/SmartBankMatching.php). UI baru memakai komponen kandidat dan bobot run yang sudah terautentikasi, tanpa menghitung atau menyimpan ulang skor.
