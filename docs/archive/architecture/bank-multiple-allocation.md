> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Bank Multiple Allocation — adapter dokumen

## 10 Desember 2026 — Sudut pandang GL dan pembalikan

Baris GL terbuka di Bank-to-GL dapat membuka workbench dengan filter `gl_key` saat matching V2 aktif. Filter mengambil kandidat tersimpan dari run dan state yang sama dengan pencarian dari sisi bank. Link dapat menampilkan hasil kosong jika run belum selesai atau kandidat tidak termasuk hasil yang disimpan. Draft dan keputusan menggunakan endpoint Bank yang sama.

Pembalikan alokasi final memakai case `bank` dengan payload `kind=reversal`. Maker, reviewer, dan approver harus berbeda. Snapshot asli dan row `bank_allocations` tetap dapat diaudit. Setelah approval, event `bank.allocation_reversed` mengikat snapshot koreksi ke snapshot asli. Pembaca kapasitas hanya melepas alokasi jika event, case, dan snapshot koreksi terautentikasi. Pembalikan ditolak bila transaksi masih memiliki reservasi, transfer, bukti Holding, atau klasifikasi kas yang terdeteksi. Pembalikan tidak mengubah dokumen SAP. Fitur ini tidak menambah tabel.

Draft matching dapat mencadangkan kapasitas sebelum review. Pembuat draft dengan izin `bank.match.create` dapat membatalkan kasus berstatus `draft` atau `changes_requested` melalui `POST /bank/cases/{case}/withdraw`. Tindakan ini memeriksa versi kasus dan sumber aktif pada sesi. Event `recon.withdrawn` mencatat keputusan terminal dan reservasi milik kasus dilepas dalam transaksi yang sama. Dengan begitu, pembuat dapat menutup draft yang tertahan setelah snapshot berubah dan menggunakan snapshot terbaru. Kasus yang sudah diajukan memakai tindakan review, dan alokasi approved memakai reversal.

19 November 2026. Tidak ada migration, tabel atau kolom baru. Dokumen sumber tetap berasal dari snapshot SAP read-only yang sudah tersedia. Engine matching dan penerbitan alokasi kas tetap memakai jalur sebelumnya.

```mermaid
flowchart LR
    B[Mutasi bank yang sah] --> C[Katalog dokumen sesuai sumber dan rekening]
    S[Snapshot SAP terautentikasi] --> C
    C --> D[Pilihan checkbox dan nominal]
    D --> R[Resolve server dan pemeriksaan kapasitas]
    R --> G[Gabungan unik baris GL bank]
    G --> W[Workflow draft review approval existing]
    W --> F[Snapshot final dan BankAllocation existing]
    D --> E[Atribusi dokumen di payload terenkripsi dan bertanda tangan]
    E --> W
```

`BankAllocationDocuments` mengindeks IP, OP, AR, AP, CM-AR, CM-AP dan JE. Atribusi invoice mengikuti PaymentInvoices yang memiliki mata uang, partner, tanggal/cut-off dan relasi yang valid; enum serta kode numerik tipe dokumen didukung. Nominal tidak diketahui bernilai null. Relasi duplikat dan dokumen tanpa bank GL tidak dapat dipilih. Satu induk payment/JE dan anak invoice tidak boleh dipilih bersama; beberapa anak yang sah diagregasi menjadi satu alokasi kas, sehingga tidak menggandakan nominal GL. Ini adalah atribusi bank, bukan model settlement AR/AP atau bukti historis tanggal pelunasan yang tidak tersedia.

Katalog display berada pada cache terenkripsi immutable `BankWorkspaceProjection`, versi `v2-documents`, dengan binding kode/scope dan batas 900 detik yang sudah berlaku. Pembacaan katalog memeriksa scope dan kapasitas terkini; penyimpanan serta setiap tahap finansial melakukan resolve ulang terhadap evidence penuh. ID SHA-256 mengikat perusahaan, sumber, environment, rekening, keluarga dokumen, identitas, GL dan peran; stabil antar-snapshot untuk mencegah pemakaian ulang atribusi yang telah disetujui. Snapshot bukan pengganti pemeriksaan kapasitas terkini.

GET `/bank/allocation-documents` menyediakan katalog awal/filter/pagination 15 baris. POST `/bank/allocation-documents/search` melakukan pencarian read-only dengan kata pencarian di body, CSRF dan source revision; UI tidak memasukkan nomor dokumen/partner pencarian ke URL. Keduanya membutuhkan bank.match.view dan source/account scope; tipe AR/credit AR membutuhkan ar.view, AP/credit AP membutuhkan ap.view. Metadata audit katalog hanya scope/count, tanpa kata pencarian atau PII.

## Kamus payload tambahan

Disimpan dalam payload JSON terenkripsi pada case/snapshot existing; checksum dan audit workflow existing mencakup isinya. Tidak ada perubahan ERD fisik.

| Field | Isi / aturan |
| --- | --- |
| document_allocations | Array 1–100 pasangan document_id dan amount desimal positif; server menolak ID asing/duplikat/field tambahan |
| allocation_bank_transaction_id | UUID satu mutasi bank dalam scope yang sah |
| document_evidence | Metadata sumber dan nominal alokasi yang diturunkan server; klien tidak berwenang menetapkannya |
| allocations | Bentuk kanonik existing, satu pasangan bank/GL setelah agregasi; seluruh pemeriksaan kas, arah, mata uang, cut-off dan kapasitas original tetap berlaku |

Input raw GL existing tetap didukung untuk kompatibilitas; tidak boleh dicampur dengan document_allocations pada satu permintaan. Case lama tetap memakai revalidation lama. Handler `OperationMessage` memberi pesan aman untuk pilihan, hubungan dan kapasitas yang tidak sah. Tidak ada koneksi SAP baru atau worker baru untuk pencarian ini.
