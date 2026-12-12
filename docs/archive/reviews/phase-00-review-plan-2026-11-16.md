> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Phase 00 — Scope dan ownership review 2026-11-16

Status awal: `PHASE_0_DESIGN_REVIEW`, belum ada approval Phase 0/1. Owner pekerjaan sesi ini: Codex `/root`; tidak menggunakan agen tambahan.

## Scope sebelum perubahan

Review paket, sembilan gambar (08/09 otoritatif untuk visual), demo lokal, fixture, relasi data, keamanan, audit, serta gate. Jalankan pemeriksaan paket dan browser lokal; dokumentasikan hasil aktual dan kekurangan. Selaraskan instruksi Phase 00 yang masih meminta implementasi dengan batas design-only pada master prompt. Tema mint dan seluruh tab Working Capital menjadi kriteria wajib.

## File ownership

- Baru: `docs/reviews/PHASE_00_REVIEW_PLAN_2026-11-16.md` (dokumen ini), `docs/reviews/PHASE_00_REVIEW_2026-11-16.md` (matriks, relasi, temuan dan bukti), `docs/guides/PHASE_00_DEMO_REVIEW.md` (panduan evaluasi).
- Update terbatas: `docs/phases/PHASE_00.md`, `docs/prompts/PROMPT_PHASE_00.md`, `docs/CURRENT_PHASE.md`, `docs/DECISION_LOG.md`, `docs/HANDOVER_LOG.md`.
- Bukti baru: `docs/evidence/phase-00/2026-11-16/` untuk screenshot, hasil pemeriksaan, hash inventori dan metadata run. Helper browser sementara berada di direktori temporary, bukan kode aplikasi.
- Tidak mengambil ownership `demo/`, `laravel-starter/`, fixture, atau aset referensi. Tidak membuat backend/modul baru.

## Acceptance criteria

1. Baca instruksi wajib, semua arsitektur, manual, Phase 00, fixture dan gambar. Catat konflik spesifikasi.
2. Verifikasi tampilan mint Dashboard, Rekening Koran/OCR, Bank, AR, AP, Working Capital, SAP dan Administrasi melalui browser; simpan screenshot asli.
3. Review sembilan tab Working Capital; bedakan budget/plan/actual, null/zero, cut-off, approval dan funding draft. Tidak memberi klaim pass kontrol backend dari mockup.
4. Jalankan validator paket, periksa fixture dan sintaks PHP; simpan perintah/hasil. Katalog 150 skenario bukan 150 pengujian engine.
5. Sediakan matriks gate dengan PASS/PARTIAL/FAIL/NOT IMPLEMENTED, diagram relasi, coverage audit, risiko, manual dan handover. Phase tetap 0; keputusan persetujuan milik pengguna.

## Inventori dan migrasi

Paket tidak memiliki `.git`; `git` juga tidak ditemukan di PATH maupun lokasi standar Git yang diperiksa. Git status/diff tidak dapat tersedia; gunakan inventori SHA-256 sebelum/sesudah untuk mendeteksi perubahan sesi. `tests/` kosong saat inspeksi awal. Terdapat satu migrasi referensi `laravel-starter/database/migrations/2026_11_16_000001_create_companies_and_sap_sources.php`, belum dijalankan. Tidak ada instalasi Laravel penuh atau koneksi MySQL yang diverifikasi.

Tidak ada perubahan tabel, migrasi up/down, seed, DB, atau SAP. ERD/dictionary existing tetap rancangan; diagram review memberi konteks dan daftar gap, bukan schema terimplementasi.

## Kontrol dan rollback

Hanya jalankan server PHP demo pada loopback; tidak melakukan request SAP, email fetch, atau akses DB. Simpan bukti sintetis; jangan masukkan rahasia. Catat PID server/browser milik sesi dan hentikan sesudah pengambilan bukti.

Rollback dokumentasi: pulihkan hanya berkas existing yang diubah sesi ini dari salinan sebelum perubahan; hapus hanya dokumen/bukti baru yang tercantum di ownership setelah memastikan path berada di workspace ini. Jangan gunakan reset/clean atau menghapus pekerjaan lain. Helper dan profil browser sementara dapat dihapus hanya dari direktori temporary khusus sesi. Tidak diperlukan rollback database.
