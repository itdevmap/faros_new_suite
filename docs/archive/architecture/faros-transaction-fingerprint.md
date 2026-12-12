> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Identitas transaksi pembayaran FAROS

Checksum statement, fingerprint mutasi bank, hash evidence dan namespace publikasi yang sudah ada melindungi identitas lokal masing-masing. Identitas payment baru perlu mengikat sumber aplikasi, scope company/source/environment/CompanyDB, case, mutasi canonical, arah pembayaran dan revisi payload yang disetujui.

## Kontrak yang ditargetkan

| Elemen | Aturan |
|---|---|
| Transaction ID | Tetap sama ketika intent yang sama diperiksa atau dicoba ulang secara sah |
| Payload hash | Bentuk kanonik, urutan alokasi stabil, angka `Decimal` eksak. Perubahan material mengharuskan revisi dan review |
| Idempotency | Constraint persisten dan lock source/intent. Pencarian identity di SAP melengkapi lock lokal |
| Provenance | Bukti verifikasi identity dan echo payload yang konsisten. Payment tanpa identity terverifikasi diklasifikasikan sebagai eksternal atau belum teratribusi |
| Cancellation | Bukti pembatalan dari provider tertaut ke payment yang sudah dikonfirmasi dan namespace yang sama |
| Outcome tidak diketahui | Blokir pengiriman ulang sampai outcome dibuktikan. Lookup kosong hanya membolehkan recovery sesuai kontrak resmi |

Nama kandidat `U_FAROS_SRC`, `U_FAROS_TXID`, `U_FAROS_HASH` dan `U_FAROS_RECON` memerlukan verifikasi tipe, panjang, objek dan izin baca/tulis dari SAP atau gateway resmi. Tidak ada UDF yang dibuat oleh pekerjaan ini.

## Identitas mock yang sudah berjalan

- `tx_id` adalah UUID intent persisten. Constraint unik per bank transaction dan per case, ditambah penguncian source, mencegah pembuatan dua intent melalui jalur yang sama. Request ulang dengan scope dan payload identik mengembalikan intent yang sama.
- `payload_hash` dihitung dari payload kanonik yang mencakup source dan revisi, company, CompanyDB, environment, arah pembayaran, identitas dan fingerprint mutasi, case dan hash-nya, BP, currency, GL, tanggal, dan daftar alokasi dengan presisi `Decimal`. Alokasi diurutkan berdasarkan identitas invoice.
- `source_app=FAROS`, `schema=1`, `tx_id`, `mode=MOCK`, hash dan payload menjadi identitas yang diperiksa saat lookup. Klaim attempt dipersist sebelum mock dipanggil. Outcome ambigu menjaga reservasi intent hingga ada keputusan yang dapat dibuktikan.
- Bukti perubahan status dibubuhi tanda tangan melalui audit FAROS. Referensi `MOCK-…` berasal dari simulator. Atribusi pembayaran manual atau aplikasi lain dan identitas yang benar-benar tersimpan di SAP memerlukan kontrak provenance dan verifikasi sandbox.

Perubahan material menyebabkan konflik identitas atau `APPROVAL_INVALIDATED`. Simulator ini menahan intent lama dan belum menyediakan tindakan untuk menggantinya dengan revisi yang disetujui. Rilis posting memerlukan alur supersesi append-only yang membuktikan status intent lama, melepaskan kapasitas secara terkendali dan menjaga korelasi antar-revisi.
