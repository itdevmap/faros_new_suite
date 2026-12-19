# Master Data

**IMPLEMENTED** untuk Bank, Rekening Bank, Kartu Kredit, mapping GL dan discovery CoA. Hasil discovery pada seluruh company live **NOT VERIFIED**.

Bank menyimpan kode, nama dan status. Rekening Bank dan Kartu Kredit menyimpan issuer, company, currency, identitas terproteksi dan kode GL opsional sesuai master. Validasi GL mengikuti jenis akun dan scope. Status aktif dan izin menjadi prasyarat pemakaian pada intake.

Di **Rekening Bank**, pengguna dengan izin `admin.companies` dapat memilih **Lihat nomor lengkap** pada rekening dalam lingkup perusahaan dan sumber aktif. Pilih **Sembunyikan nomor** untuk kembali ke empat digit terakhir. FAROS mencatat pembukaan nomor pada audit tanpa menyertakan nomor rekening.

Di **Rekening Bank** atau **Kartu Kredit**, buka **Sinkronisasi CoA** dan pilih satu sumber SAP dalam scope perusahaan aktif. Pilihan ini tidak mengubah global context. **Ambil CoA terbaru** meminta ChartOfAccounts melalui antrean SAP dan meneruskan hasilnya ke discovery. **Proses snapshot** menerapkan hasil dari snapshot CoA terverifikasi yang sudah terbit. **Pratinjau snapshot** memperlihatkan kandidat dan konflik sebelum penyimpanan. Discovery membuat dan memetakan master lokal secara otomatis bila bukti lengkap. Kandidat yang meragukan ditahan untuk review.

Fingerprint discovery mengikat metadata CoA yang dipakai klasifikasi, Master Bank aktif dan kata kunci kartu. Publikasi dari sync biasa tidak mengulangi discovery jika input dan cakupan izin yang sama sudah terjadwal atau selesai. Refresh CoA yang diminta secara eksplisit mengambil CoA saja dan memprosesnya tanpa memicu matching atau analisis AR/AP.

Kandidat rekening dengan pola nomor rekening dan penanda bank atau mata uang ditampilkan untuk review bila penerbit belum cocok dengan Master Bank aktif. Discovery kartu menampilkan status GL yang dibekukan atau nonaktif di SAP. Pembuatan otomatis membutuhkan GL yang memenuhi syarat, bank penerbit, mata uang, dan empat digit terakhir yang dapat dibuktikan.

Discovery bank memerlukan `admin.companies` dan `sap.connection.manage`. Discovery kartu dapat memakai `credit_card.master.manage` dengan `sap.view` dan akses perusahaan, atau kombinasi admin bank dengan grant kartu. Pengambilan CoA terbaru juga membutuhkan `sap.sync.execute` dan sumber yang sudah lulus uji koneksi. Jika sumber tidak tersedia dalam lingkup aktif, workspace menampilkan alasannya.

Penyimpanan master memeriksa kepemilikan mapping GL agar mapping aktif tidak digunakan dua kali dalam namespace yang sama. Rekening dan kartu hasil discovery mengikuti jalur intake dan scope yang sama dengan master manual. Pengaitan Gmail menggunakan pilihan mailbox yang eksplisit.

Kode GL SAP disimpan dari `ChartOfAccounts.Code`. Tabel juga dapat menampilkan `FormatCode` pada snapshot yang cocok. Nilai tampilan ini tidak mengubah mapping. [MasterDataController](../../faros-app/app/Http/Controllers/MasterDataController.php) · [AccountDiscoveryController](../../faros-app/app/Http/Controllers/AccountDiscoveryController.php) · [Verifikasi integrasi](../reviews/master-data-operational-integration.md) · [Audit permission dan refresh CoA](../reviews/permission-coa-discovery-finalization.md)
