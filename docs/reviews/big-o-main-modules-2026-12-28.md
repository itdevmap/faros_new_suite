# Audit Big-O modul utama FAROS - 28 Desember 2026

Audit statis terhadap **working tree saat ini**, termasuk perubahan lokal yang belum di-commit. Cakupan: Dokumen Bank, Rekonsiliasi Bank, AR, AP, Dashboard, dan Closing sebagai menu tambahan pada kelompok rekonsiliasi. Tidak ada perubahan kode aplikasi, database, worker, pasangan atau analisis finansial pada audit ini. Tidak mengakses DB QA atau menjalankan matching/analisis.

## Cara membaca

Big-O menunjukkan pertumbuhan pekerjaan terhadap ukuran input, bukan jumlah milidetik. Banyaknya baris hasil dan jumlah query bukan satu-satunya ukuran. Query tunggal COUNT atau hash seluruh hasil tetap dapat membaca banyak baris. Cache hit juga memiliki pekerjaan memvalidasi dependensi dan mendekode hasil.

Asumsi: akses associative array PHP rata-rata O(1), panjang nilai finansial/identitas normal dibatasi kontrak, jumlah keluarga dokumen tetap. Jika ukuran teks/payload ikut membesar, gunakan jumlah byte. Biaya engine SQL, OCR, lock, jaringan, I/O disk dan antrean dinyatakan terpisah; ini bukan EXPLAIN atau benchmark baru.

| Simbol | Ukuran |
|---|---|
| F, X, R | Byte berkas, ukuran grid/XML hasil ekstraksi, baris rekening koran |
| N, L, Y | Dokumen SAP, total baris anak SAP, total byte payload yang diverifikasi |
| B, G, J | Mutasi bank yang diperiksa, kandidat baris GL, jumlah dokumen JE |
| I, P, C | Invoice, IP/OP, akun kontrol |
| E, a_i, e_i | Relasi sumber total, aplikasi invoice i, relasi yang ditambahkan untuk invoice i |
| E_a, U | Edge kandidat assignment bank, nama/alias partner dalam katalog |
| V, A, H, Q | Baris metadata histori, event audit dalam scope, byte source-code yang di-hash, byte cache tampilan yang didekode |
| p, o, T | Ukuran halaman, offset halaman, baris hasil pasangan/trace |
| q, m, Z, K | Anggota pool grup, komponen maksimum, batas langkah pencarian, proposal grup |

## Ringkasan per modul

| Modul / jalur | Waktu dominan yang terlihat | Memori tambahan / catatan |
|---|---|---|
| Dokumen Bank: daftar | Pengambilan p baris beserta relasi + katalog terbatas; SQL COUNT/filter tetap tergantung data yang cocok | O(p + katalog + lampiran halaman), belum termasuk bukti dokumen terpilih |
| Dokumen Bank: ekstraksi/parser/validasi | Mendekati O(F + X + R) untuk traversal aplikasi; OCR/library dan regex perlu dinilai sendiri | O(X + R), sebagian extractor menampung grid/text penuh |
| Dokumen Bank: bukti/koreksi | O(F + R + Z_koreksi), Z_koreksi jumlah record/byte perubahan yang diperiksa | O(R + Z_koreksi); worst-case koreksi menyentuh semua R baris berulang kali |
| Bank: autentikasi snapshot baru | O(Y) untuk membaca, decode dan memeriksa dokumen asli, ditambah metadata/manifest | Batch membatasi buffer, tetapi manifest ID dan proyeksi hasil tetap tumbuh; bukan O(1) total RAM |
| Bank: pencarian individu | Build index + O(BU) pencarian nama + pemindaian bucket + O(B k log k) evaluasi/ranking | k yang dievaluasi <=200; 5 hanya batas kandidat keluaran. Bucket yang diperiksa bisa lebih besar |
| Bank: assignment | O(B log B + B E_a) worst-case augmenting paths | O(B + G + E_a); jika E_a=O(Bk), dapat menjadi O(B^2 k) |
| Bank: grup umum | Pemfilteran pool O(B_d G_d) per jendela, ditambah pencarian kombinasi yang dibatasi, pemeriksaan proposal dan sorting | Pool 24, m=4, Z=20.000, K<=500 pada default; pembatas tidak menghapus scan input |
| Bank-to-GL | Jalur inti O(N_meta + B + G + E + T log T), ditambah pemeriksaan payload/proof dan rincian jurnal | O(B + G + E + T + Q); membangun/sort hasil sebelum slice halaman |
| AR: analisis | Scan per kontrol O(C(N+L)); penelusuran relasi dapat mengulang aplikasi; pengurutan dan persistensi terpisah | O(N + L + I + P + E + Y_proyeksi) secara struktural, bukan hanya p baris |
| AP: analisis | Komponen AR/shared **ditambah O(PJ)** pada pencarian JE per OP | Ada scan seluruh JE untuk setiap OP; AR sudah mempunyai indeks receipt-journal |
| AR/AP: cache tampilan hit | O(V + A + H + Q) untuk fingerprint, audit aggregate dan decode cache, ditambah lookup SQL | Validasi awal ini tetap berjalan meskipun isi halaman tersedia di cache |
| Dashboard | Fingerprint O(V_dashboard + A_dashboard + H), decode Q dan aggregate bank/portfolio | Cache miss ringkasan membaca invoice/manifest di scope; bukan O(1) hanya karena KPI sedikit |
| Closing | Biaya pembacaan portfolio + bukti rekening koran + O(B + jumlah rekening/sumber) + payload histori | Lima checkbox tidak berarti hanya lima operasi; sumber dan bukti diperiksa terlebih dahulu |

N_meta berarti metadata logical snapshot yang masih dibaca saat memakai proyeksi, berbeda dari autentikasi payload Y. Rumus di tabel adalah komponen dominan pada jalur yang diperiksa, bukan tight bound untuk seluruh helper/error path yang mungkin dipanggil. Bagian berikut menunjukkan loop konkret dan pengecualiannya.

## Temuan prioritas

### 1. AP melakukan scan JE untuk setiap OP

Dalam loop VendorPayments, `array_filter($e['objects']['JournalEntries'], ...)` dieksekusi kembali untuk setiap payment. Waktu O(PJ), memori sementara sampai O(J). Jika P dan J sama-sama membesar dua kali, bagian ini bisa bertambah sekitar empat kali.

AR membangun `$receiptJournals` sekali, lalu lookup menggunakan identitas payment. Build O(J), lookup rata-rata O(1) per payment, selain memproses jurnal/line yang benar-benar terkait. AP dapat memakai pola indeks yang setara dengan tetap menjaga semua identitas, ambiguity, cancellation, currency dan pemeriksaan alokasi. Belum diimplementasikan pada audit ini.

Bukti: [ApAnalysis.php:184](../../faros-app/app/Services/Reconciliation/ApAnalysis.php#L184); pembanding AR: [ArAnalysis.php:159](../../faros-app/app/Services/Reconciliation/ArAnalysis.php#L159).

### 2. AR/AP masih menyaring aplikasi berulang pada penambahan relasi

Closure `$add` pada SourceGraph melakukan `array_filter($i['applications'], ...)` setiap menambahkan edge. Bagian ini O(sum_i e_i * a_i), bukan sekadar O(E). Jika satu invoice memiliki banyak aplikasi dan relasi, perilakunya dapat kuadratik terhadap data invoice tersebut. Memori graph O(I+E), ditambah array sementara per filter.

Prioritas perbaikan: indeks aplikasi berdasarkan invoice/kind/source_key dan indeks khusus identitas IR, sebelum menambahkan edge. Target traversal O(E + jumlah aplikasi), dengan tetap mempertahankan relasi tidak terbukti dan bukti pelunasan yang berbeda.

Bukti: [ArSourceGraph.php:17](../../faros-app/app/Services/Reconciliation/ArSourceGraph.php#L17), [ApSourceGraph.php:17](../../faros-app/app/Services/Reconciliation/ApSourceGraph.php#L17).

AR/AP **tidak** menjalankan pencarian kandidat pembayaran pada jalur analisis aktif: rekomendasi diset kosong. Class `ArRecommendations` lama masih ada, tetapi tidak dipanggil oleh `calculate` saat ini. Tidak tepat menyimpulkan analisis aktif O(I*P) dari class legacy itu.

Bukti: [ArAnalysis.php:215](../../faros-app/app/Services/Reconciliation/ArAnalysis.php#L215), [ApAnalysis.php:214](../../faros-app/app/Services/Reconciliation/ApAnalysis.php#L214).

### 3. Lima kandidat bank tidak membuat pencarian menjadi O(5)

Index tanggal/nominal/referensi dibangun satu kali dan lookup bucket rata-rata O(1). Namun isi bucket tetap harus diperiksa. Filter partner berada sebelum penambahan accepted key; banyak entry yang ditolak dapat tetap membuat bucket besar dipindai walau accepted key dibatasi 200. Worst-case scan kandidat tetap O(BG). Evaluasi/ranking maksimum 200 entry memberi O(B k log k), dan penyimpanan lima kandidat adalah O(5B)=O(B) pada dimensi jumlah transaksi.

Pencocokan nama juga membaca katalog partner untuk setiap mutasi: O(BU) bila panjang/token nama dianggap terbatas. Token slicing menambah faktor ukuran teks bila asumsi tersebut dilepas. Resolusi nama dipakai ulang antar-pass assignment, sehingga tidak selalu dihitung ulang untuk transaksi yang sama.

Bukti: [SmartBankMatching.php:436](../../faros-app/app/Services/Reconciliation/SmartBankMatching.php#L436), [BankPartnerNameMatcher.php:28](../../faros-app/app/Services/Reconciliation/BankPartnerNameMatcher.php#L28).

### 4. Assignment bank memiliki worst-case lebih besar dari scan kandidat biasa

`BankCandidateAssignment::plan` mencoba augmenting path untuk tiap transaksi dengan BFS ke kandidat dan pemilik sebelumnya. Dalam kasus paling sulit satu percobaan dapat menyentuh seluruh graph edge. Bound O(B E_a + B log B), bukan O(B+G). Pada graph jarang/unik, perilaku praktis jauh lebih ringan. Tidak ada klaim bahwa data operasional sekarang mencapai worst-case tersebut.

Bukti: [BankCandidateAssignment.php:10](../../faros-app/app/Services/Reconciliation/BankCandidateAssignment.php#L10).

### 5. Grup bank: kombinatorial, tetapi sudah dibatasi

Generator `subsets` menelusuri kombinasi sampai ukuran m. Untuk pool q, jumlah kemungkinan sampai ukuran m adalah sum binomial(q,r), r=2..m. Untuk m tetap, bound pertumbuhan O(q^m); menjadi eksponensial O(2^q) hanya bila ukuran subset dapat tumbuh sampai q. Jadi **bukan** pencarian 2^seluruh-mutasi-bank tanpa batas.

Default source: q<=24, m=4, maksimum 20.000 search states dan 500 proposal. Kombinasi ukuran 2..4 dari 24 entry berjumlah **12926** sebelum pruning. Counter pencarian direset untuk tahap many-to-many dan pemanggilan per jendela; 20.000 bukan batas keseluruhan satu run. Policy/rule tersimpan dapat memiliki batas komponen berbeda.

Biaya di luar recursive search tetap penting: `pool()` memfilter seluruh sisi lawan per anchor (O(B_d G_d)); pembentukan proposal memeriksa lawan yang tersedia; `decomposable` membandingkan proposal satu sama lain (O(K^2) dengan jumlah komponen terbatas); hasil di-sort. Batas search states tidak membatasi seluruh biaya ini. Target perbaikan adalah pre-index pool berdasarkan hari/arah/nominal dan menghindari scan yang identik, tanpa menganggap pencarian yang terpotong sebagai bukti match unik.

Bukti: [BankGeneralGrouping.php:19](../../faros-app/app/Services/Reconciliation/BankGeneralGrouping.php#L19), [BankGeneralGrouping.php:152](../../faros-app/app/Services/Reconciliation/BankGeneralGrouping.php#L152); default [bank_matching.php:21](../../faros-app/config/bank_matching.php#L21).

### 6. Pagination tidak menghilangkan biaya ringkasan penuh

Bank-to-GL sudah memakai grouping/signature untuk pasangan saldo unik, bukan selalu cross-join semua Bank x GL. Namun allocation/open rows dan pasangan/trace dibentuk serta di-sort sebelum `array_slice(...,20)`. Karena itu 20 baris di browser bukan O(20) kerja server.

AR/AP cache miss juga memverifikasi manifest dan membaca seluruh invoice/payment di scope untuk aging, status dan total sebelum paginasi daftar. Kartu ringkasan bukan query satu record saja. Filter periode membantu workset tertentu, tetapi tidak menghapus kewajiban membaca kapasitas/relasi di luar periode ketika memang dipakai verifier.

Bukti: [BankGlAnalysis.php:272](../../faros-app/app/Services/Reconciliation/BankGlAnalysis.php#L272), [BankGlAnalysis.php:412](../../faros-app/app/Services/Reconciliation/BankGlAnalysis.php#L412), [ArWorkspace.php:142](../../faros-app/app/Services/Reconciliation/ArWorkspace.php#L142).

### 7. Fingerprint histori/source-code tetap berbiaya meski cache hit

`DocumentWorkspaceDisplay::fingerprint` menelusuri metadata run/snapshot/case/task/claim, menghitung stamp audit dan membaca hash file Services/Models/Support/Casts sebelum cache hasil dapat dipakai. V dapat bertambah mengikuti histori, tidak hanya periode yang tampak. Karena itu warm cache tidak otomatis O(p), apalagi O(1).

Dashboard mempunyai pola digest dependensi yang serupa. Penggantian dengan version/generation yang lebih ringkas memerlukan invalidasi lengkap untuk semua perubahan relevan, termasuk referensi logical snapshot dan perubahan permission/source. Jangan sekadar menghapus pemeriksaan untuk mengejar angka latency.

Bukti: [DocumentWorkspaceDisplay.php:120](../../faros-app/app/Services/Reconciliation/DocumentWorkspaceDisplay.php#L120), [DashboardDisplayVersion.php:15](../../faros-app/app/Services/Reporting/DashboardDisplayVersion.php#L15), [DashboardSummary.php:16](../../faros-app/app/Services/Reporting/DashboardSummary.php#L16).

### 8. DP dan persistensi tetap memiliki faktor tersendiri

Pendanaan DP sudah dibucket per advance, sehingga bukan scan seluruh payment tanpa indeks. Namun setiap draw dapat menghitung ulang prefix tanggal/pendanaan pada bucket advance yang sama. Komponen biaya berupa sum_a d_a * f_a ditambah scan tanggal pada bucket draw, dengan d_a jumlah draw dan f_a total baris funding terkait. Banyak draw pada satu advance dapat memicu pertumbuhan kuadratik. Ini terpisah dari kandidat AR/AP yang sudah dinonaktifkan.

`AnalysisResultRecords::store` dipanggil per dokumen, dengan lookup/upsert/verifikasi versi. Jumlah round-trip publikasi dapat tumbuh O(I+P), walaupun masing-masing lookup memakai index dan payload dedup. Linear query count tetap mempunyai konstanta latency jaringan yang besar.

Bukti: [DownPaymentSettlement.php:146](../../faros-app/app/Services/Reconciliation/DownPaymentSettlement.php#L146), [AnalysisResultRecords.php:72](../../faros-app/app/Services/Reconciliation/AnalysisResultRecords.php#L72).

## Dokumen Bank, Dashboard dan Closing

- Dokumen Bank memakai pagination dan eager-loading relasi pada daftar, dengan katalog rekening/selector dibatasi. Parser dan validator mengunjungi grid/baris; loop di dalam loop dokumen-anak tidak otomatis O(N^2) bila tiap child hanya dikunjungi sekali. Bukti dokumen terpilih juga membaca isi/hasil parsing dan correction chain. Z_koreksi menghitung perubahan yang benar-benar disimpan; bukan asumsi bahwa semua koreksi memuat seluruh dokumen. OCR, XLSX decompression/XML dan regex tidak diberi jaminan formal dari jumlah baris semata. Bukti: [IntakeController.php:32](../../faros-app/app/Http/Controllers/IntakeController.php#L32), [StatementParser.php:13](../../faros-app/app/Services/Parsing/StatementParser.php#L13), [StatementValidation.php:12](../../faros-app/app/Services/Parsing/StatementValidation.php#L12), [StatementEvidence.php:14](../../faros-app/app/Services/Parsing/StatementEvidence.php#L14).
- Snapshot dibaca penuh saat mempersiapkan proyeksi terautentikasi yang belum ada. Chunk menurunkan buffer sekaligus, tidak mengubah waktu total O(Y). PDO cursor juga dapat membuffer hasil metadata; jangan menganggap setiap `cursor()` O(1) RAM. Bukti: [SnapshotEvidence.php:111](../../faros-app/app/Services/Reconciliation/SnapshotEvidence.php#L111).
- Dashboard menggabungkan reader ringkasan portfolio/bank dan validasi versi. Cache ringkasan tersedia tidak menghilangkan seluruh pekerjaan metadata, source-code dan aggregate. Halaman membaca bukti existing, tidak perlu memulai analisis baru hanya karena audit ini. Bukti: [DashboardSummary.php:16](../../faros-app/app/Services/Reporting/DashboardSummary.php#L16), [DashboardDisplayVersion.php:15](../../faros-app/app/Services/Reporting/DashboardDisplayVersion.php#L15).
- Closing memeriksa seluruh sumber BU, coverage rekening koran, portfolio dan state mutasi; histori yang ditampilkan dibatasi 10. Biayanya mengikuti data/bukti tersebut, bukan jumlah lima status saja. Tindakan simpan/tutup perlu pemeriksaan fresh tersendiri. Bukti: [MonthlyClosing.php:51](../../faros-app/app/Services/Reporting/MonthlyClosing.php#L51).

## SQL dan batas pembacaan notasi

Dengan index yang sesuai, satu pencarian B-tree kira-kira O(log M + hasil). OFFSET menambah baris yang dilewati, COUNT/aggregate membaca range yang cocok, dan sort tanpa index menambah biaya sorting. Rencana eksekusi, indeks aktual, distribusi data serta cache DB menentukan konstanta dan jumlah baris nyata. Karena audit ini statis, rumus PHP di atas bukan pengganti EXPLAIN ANALYZE pada data produksi.

Waktu 100-200 ms tidak dapat ditentukan dari Big-O saja. O(N) pada payload besar atau DB dingin dapat lebih lambat daripada O(N log N) pada metadata kecil. [Pengukuran SQL dan controller/Blade yang sudah dijalankan](query-latency-2026-12-28.md) adalah bukti terpisah; audit ini tidak mengulang benchmark, mengakses QA atau menjalankan worker finansial.

## Urutan tindak lanjut

1. Indeks JE di AP sebelum loop OP: hilangkan scan O(PJ) yang jelas.
2. Indeks aplikasi/relasi AR/AP dan reuse prefix funding DP, dengan uji nominal, tanggal, cancellation dan namespace tetap sama.
3. Pool grouping Bank berdasarkan tanggal/arah/nominal; ukur kepadatan kandidat dan graph assignment.
4. Ringkasan/version stamp terpelihara untuk GET yang aman, bukan memindahkan full scan ke setiap klik.
5. Paginasi/penyiapan trace hanya untuk bagian yang ditampilkan; tetap sediakan ekspor seluruh hasil secara eksplisit.

Status: **audit source selesai; perubahan algoritma belum dilakukan**. Daftar di atas adalah temuan dan usulan tahap berikutnya, bukan klaim bahwa seluruh jalur telah diperbaiki atau menjadi O(1).

Tindak lanjut setelah audit: indeks JE AP, aplikasi source graph AR/AP dan kompetitor grup Bank sudah diimplementasikan serta dibandingkan terhadap versi sebelum perubahan. Lihat [hasil implementasi terpisah](reconciliation-algorithm-optimization-2026-12-28.md). Rumus dan referensi audit di atas mendokumentasikan source sebelum refactor; batas yang belum diubah dicatat pada laporan implementasi.
