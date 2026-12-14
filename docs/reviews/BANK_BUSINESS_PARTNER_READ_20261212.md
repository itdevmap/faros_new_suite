# Pembacaan customer/vendor Bank — 12 Desember 2026

## Scope, ownership, acceptance dan rollback sebelum coding

User meminta pembacaan sistem diperbarui untuk vendor/customer dan hubungan mitra bisnis. Scope: Bank candidate/payment/jurnal/dokumen terkait pada sumber SMA Production; sumber nama/kode/jenis dari dokumen SAP yang sudah signed, pembayaran ke GL dibedakan dari BP. Tidak menebak identitas dari arah dana atau memo bebas; hubungan SAP bukan bukti bahwa pemilik rekening bank adalah BP tersebut. Identitas/nama asli tidak ditampilkan di prompt/log/evidence agregat.

Ownership: helper/probe dan service baru business-partner evidence; BankCandidateGraph/BankAllocationDocuments dan view terkait; projection/workbench bila perlu untuk memperbarui tampilan hasil immutable existing tanpa melepaskan113reservation. FinancialEvidenceProjection hanya bila fields diperlukan. Tidak mengedit approval/financial workflow, kredensial/sumber/permission atau signed snapshot existing. Semua dirty source dan perbaikan reader sebelumnya dipertahankan dengan preimage baru.

Acceptance: tampil kode/nama/customer/vendor dan asal bukti; payment DocType account tidak dianggap vendor/customer; multiple BP/nama konflik tetap review; native invoice/payment/journal relation terikat sumber/cutoff; tidak menambah poin BP tanpa bukti bank yang cocok secara eksplisit; ambiguity/amount/date/currency/capacity/independence tetap utuh. Existing signed result/candidate dan113provisional reservation dipertahankan. Snapshot tanpa master BusinessPartners tidak diklaim sebagai master lengkap/live. Tes fokus Bank dan native AR/AP document dependencies, bukan sweep modules.33migrasi existing Ran, tidak ada schema baru direncanakan.

Rollback: reverse owned hunks/preimages saja setelah cek latest shared changes. Pertahankan seluruh snapshot/result/candidate/reservation/audit. Cache display terenkripsi boleh expired melalui key versi kode; jangan menghapus shared cache atau reset database. Worker reload cooperative setelah idle, tanpa kill/reset antrean.

Relasi: signed snapshot → payment CardCode/CardName/DocType, invoice CardCode/CardName dan JE counterparty ShortName → bukti BP scoped → candidate/display. Approval dan alokasi tetap workflow original.

## Hasil

Pembaruan membaca nama/kode/jenis customer/vendor dari dokumen SAP yang sudah terverifikasi, memperkaya kandidat baru dan tampilan hasil lama tanpa mengubah signed payload lama. Pencarian dokumen Bank mendukung nama/jenis mitra melalui POST body. Payment `rAccount` ditampilkan sebagai akun GL; arah dana tidak menentukan customer/vendor. Customer refund pada outgoing payment dan penerimaan vendor pada incoming payment dipertahankan sesuai `DocType`.

Probe read-only source2/company1/Production/SMA, snapshot `3841020c-a775-4abe-8b85-5a780a12f9fe`, cutoff 2026-12-10: snapshot memiliki4.392 IncomingPayments (3.625customer,13supplier,754account),3.163 VendorPayments (539customer,974supplier,1.650account),2.910invoice penjualan dan1.272invoice pembelian. Seluruh payment business partner mempunyai nama. Nama kosong pada banyak outgoing payment merupakan dokumen account, sehingga tidak boleh dianggap vendor gagal terbaca. Tidak ada master BusinessPartners dalam snapshot ini; tidak ada SAP request baru.

Label2.341baris kandidat aktif (bukan jumlah mutasi/mitra unik):981customer,469vendor,891akun GL. Semua1.450kandidat BP memiliki nama sumber. Ada19kemunculan kandidat dengan variasi nama historis untuk kode sama; nama payment asli tetap tampil dengan peringatan. Tidak ada key kandidat yang kehilangan pemetaan. Nama/kode asli tidak disertakan dalam evidence agregat ini.

| Rekening | Kandidat | Customer | Vendor | Akun GL | BP bernama | Cache katalog dokumen, bytes* |
|---|---:|---:|---:|---:|---:|---:|
|3|2.173|888|462|823|1.350|7.324.124|
|4|22|0|4|18|4|6.646.623|
|5|146|93|3|50|96|6.691.324|

*JSON lines+documents terukur; envelope kecil menambah metadata, tetap di bawah limit8MiB. Cold build30,158/32,184/29,890detik; partner cache warm1,516/1,461/1,787detik. Bukan SLA. Full catalog lama berisi duplikasi payment mentah dan melampaui8MiB sehingga tidak tersimpan. Dependency pencarian nama diperbaiki dengan sibling cache documents-only yang menghapus duplikasi tersebut; ketiganya terbukti tersedia dengan `deferBuild:true`. Limit8MiB dan memory guards tidak dinaikkan. Companion partners hanya label, tanpa cash catalog; daily tetap agregat harian.

## Aturan pembacaan dan dampak

`BankBusinessPartnerEvidence` menggunakan CardCode/CardName/DocType dari payment, peran invoice penjualan/pembelian, dan ShortName pada baris pihak lawan jurnal jika unik dan didukung dokumen sumber. Field bebas/memo/substrings tidak dipakai untuk menetapkan identitas. Dokumen sesudah cut-off/tanpa tanggal valid tidak menyumbang identitas. Missing DocType hanya dapat ditopang peran unik dari dokumen sumber; DocType invalid tidak ditebak. Dua mitra atau hubungan payment-jurnal ganda tetap ambigu. Nama konflik tanpa nama dokumen langsung tidak dipilih secara arbitrer. Identitas SAP tidak meningkatkan skor business_partner atau membuktikan identitas pada rekening koran.

Scope terdampak: Rekonsiliasi Bank → Matching, kandidat, pemilih/search/detail dokumen dan legacy matching view. Dokumen invoice/payment AR/AP yang muncul pada Bank adalah dependency langsung; permission AR/AP dan company/source context tetap diterapkan di endpoint. Tidak mengubah workflow atau reader menu AR/AP penuh. Projection cache encrypted, bound ke company/source/environment/CompanyDB melalui konteks snapshot, account mapping, row digest, cutoff, currency, code version, dan runtime database; akses diperiksa pada setiap read.

Tidak ada migration/tabel/kolom baru;33migration existing Ran. Diagram hubungan ada pada panduan; data dictionary tabel tidak berubah. Financial formula, capacity, economic keys, document row IDs, original immutable results/candidates, approval, reference policy dan reservations tidak dimodifikasi. Scope tidak membuka fase/gate baru dan tidak mengedit canonical UAT checklist.

## Integritas data dan runtime

`display-runtime.json` dan `display-runtime-final.json` merekam hash streaming seluruh baris10tabel: allocations, cases, final snapshots, reservations, matching runs/results/candidates/current, SAP snapshots/sync runs. Seluruh hash dan count identik. Counts:223allocations,5cases,5final snapshots,336reservations,13matching runs,2.727results,31.641historical candidates,396current bank rows,10SAP snapshots,18sync runs. Angka history berbeda dari2.341kandidat aktif sumber SMA dan137mutasi SMA.

Tidak melepaskan113provisional reservations atau meminta analisis ulang untuk mengganti label. Hasil137transaksi SMA dari pekerjaan reader sebelumnya tetap113siap review,12ambiguity,12hard-review; pembaruan identitas ini tidak mengesahkan match/approval baru. Audit engineering terpisah dicatat dengan checksum/counts, tanpa nama/kode mitra asli. Native catalog endpoint tetap mencatat `bank.allocation_documents_viewed`; snapshot dan kandidat baru memakai audit/integrity workflow existing.

Worker reconciliation dimuat ulang cooperative saat idle/antrean kosong (9232→21068) untuk memuat kode baru. Tidak kill/reset antrean atau mengubah worker SAP/intake. Evidence `worker-before.json`, `worker-reloaded.json` dan status akhir.

## Pengujian

Suite final **37tests/183assertions PASS**,3menit41,461detik, peak70MiB pada PHP512MiB. Evidence tests-final.xml/txt. Checkpoint awal36tests/176assertions PASS; suite akhir menambahkan verifikasi companion dokumen. Tes meliputi refund customer, penerimaan vendor, akun GL, jenis invalid/missing, cutoff, multiple BP, konflik nama, isolation, escaped HTML, pencarian POST/source revision, akses dicabut; suite existing fokus capacity/double counting/approval independence, integrity/stale namespace dan Production switch. Checkpoint tidak dijumlahkan dengan suite final yang overlap. PHP lint12file PASS. Node tidak tersedia di PATH sehingga standalone JavaScript syntax command tidak dijalankan; browser benar-benar menjalankan module baru dan memverifikasi tanpa runtime exception. Tidak dihitung sebagai node PASS.

Browser final21/21PASS pada fixture sintetis di databaseTesting terjaga: source selection/login, nama+jenis customer/vendor, pencarian nama POST native, HTML berbahaya tampil sebagai teks pada kandidat/picker, desktop/mobile tanpa overflow, tanpa JS exception, GET/pencarian/analisis tidak menciptakan financial final cases/allocations. Screenshot customer-desktop.png, vendor-desktop.png, vendor-mobile.png, vendor-search-mobile.png di evidence/browser. QA actors/company/source retired; own server/browser stopped. Tidak ada screenshot data mitra nyata; bukan business UAT/live SAP pass.

Percobaan gagal dipertahankan untuk provenance: fixture pencarian pertama tidak menyertakan source_revision lalu ditolak409 (fixture diperbaiki, guard tetap); fingerprint helper awal memakai bulk historical candidate payload dan kehabisan512MiB, diganti streaming lazyById tanpa mengubah app reader; satu diagnostic cache pending akibat codehash berubah saat build; browserattempt1 mencoba membuka manual picker setelah provisional match menyembunyikan draft section, kemudian urutan test diperbaiki ke sebelum analisis (15checkpoint, final21PASS). Tidak melemahkan assertions atau memaksa membuka draft untuk status matched.

## File ownership, panduan dan rollback

Runtime: service baru BankBusinessPartnerEvidence.php; BankCandidateGraph.php, BankAllocationDocuments.php, BankWorkspaceProjection.php, BankMatchingWorkbench.php, BankReconciliationController.php, bank-workbench.blade.php, bank-matching-v2.blade.php, partial baru bank-business-partner.blade.php, bank-multiple-allocation.js. SmartBankMatching.php dan FinancialEvidenceProjection.php preimage direkam tetapi tidak diedit pada task ini. Tests baru BankBusinessPartnerEvidenceTest.php dan BankBusinessPartnerReadTest.php. Scripts probe/display-check/browser/isolated fixture/worker reload untuk task ini; docs panduan/review/handover dan evidence. Owned patch berbasis preimage task, bukan git HEAD yang sudah memuat dirty work lain.

Panduan [BANK_CUSTOMER_VENDOR_EVIDENCE.md](../guides/BANK_CUSTOMER_VENDOR_EVIDENCE.md). Nama hanya menurut dokumen terpilih, bukan master terbaru/active status. Pembacaan full-company annual AR/AP dan opening historis belum dinyatakan selesai. Tidak ada deployment eksternal, real SAP posting, perubahan permission/policy atau approval finansial.

Rollback hanya delta task menggunakan owned.patch/preimages setelah cek pekerjaan bersama terbaru. Jangan restore seluruh shared file, reset DB, hapus audit/snapshot/result/candidate/reservation, atau clear shared cache. Cache akan kedaluwarsa atau berganti key hash kode. Reload worker cooperative jika kode dibalik; pertahankan currency source2 IDR dan seluruh perbaikan reader sebelumnya. Perbaikan sudah diotorisasi oleh user; tidak meminta persetujuan berulang untuk pekerjaan dalam scope ini.
