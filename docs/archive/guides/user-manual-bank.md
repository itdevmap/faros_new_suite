> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# User Manual — Bank Reconciliation
1. Pilih company, sumber SAP, bank account dan period.
2. Pastikan statement validated dan SAP sync period tersedia.
3. Tab **Matching** menampilkan mutasi bank kiri, kandidat GL/payment SAP kanan; lihat confidence + evidence.
4. Pilih counterpart, alokasikan satu-ke-satu/banyak-ke-satu/banyak-ke-banyak dengan validasi over-allocation.
5. Tab **Transfer** membandingkan dua mutasi rekening dan journal antarbank/intercompany; timing difference dapat pending.
6. Tab **Selisih**: investigate, usulkan jurnal/tindakan SAP; action tetap di FAROS dan hanya diverifikasi via resync.
7. Review → independent approval → approved immutable snapshot.
8. Tab **Bank-to-GL**: opening/closing + reconciling items, jangan anggap matched transaction = saldo reconciled.
