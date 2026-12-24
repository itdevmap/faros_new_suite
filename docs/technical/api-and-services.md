# HTTP, service dan penanganan error

**IMPLEMENTED.** Aplikasi memakai route web Laravel, dengan respons JSON untuk aksi yang mendukungnya. Route, middleware, status, method dan parameter masing-masing dilacak di [registry](../../faros-app/routes/web.php).

| Keluarga route | Fungsi |
|---|---|
| `/dashboard`, `/workspace/{module}`, `/context/source` | Workspace dan source context |
| `/intake`, `/parsing`, `/statements`, `/credit-card-documents` | Scan, parse, upload dan approval dokumen |
| `/bank`, `/documents/ar`, `/documents/ap` | Matching, handoff, analisis dan case |
| `/sap`, `/gmail` | Registrasi, OAuth, sync dan status |
| `/control`, `/reports`, `/capital` | Otorisasi, audit, laporan dan kas |

Controller memvalidasi request dan mengalihkan ke service domain. Service memeriksa scope dan integritas sebelum menulis. Jobs menjalankan operasi antre. Error memakai reason code dan pesan operasional yang disanitasi. Gunakan request identifier, run ID dan audit dari scope yang sama saat menelusuri error.

GET Dashboard utama memakai `DashboardSummary`, sedangkan rincian/capture tetap memakai `ManagementReports`. Tidak ada endpoint atau kontrak transaksi bisnis baru. Server-Timing membedakan durasi request dan SQL; telemetry query terlama berisi nama tabel, durasi dan hash bentuk query tanpa SQL/binding. Navigasi existing membatalkan GET yang sudah tergantikan, sementara POST diselesaikan sekali sebelum navigasi berikutnya. Cache tampilan tetap di server dan respons privat memakai `no-store`. [Verifikasi request lengkap](../reviews/full-request-performance-2026-12-24.md).

Katalog `GET /bank/allocation-documents` mendukung `group_candidate=<UUID>` bersama `account_id`, `snapshot_id`, `bank_transaction_id`, `cutoff` dan `manual=1`. `BankGroupCandidateSelection` membaca kandidat milik hasil matching aktif dan mengembalikan `rows`, `group_selection` (bank_transaction_id, document_id, amount), serta `group_banks` (id, label, signed, remaining). Respons memakai `private, no-store` dan revisi sumber existing. Ini hanya mengisi editor; tidak membuat kasus, reservasi, alokasi atau approval. Filter/pagination katalog biasa tidak memotong anggota grup. Penyimpanan tetap melalui endpoint dan validasi alokasi manual existing.

`POST /bank/cases` untuk `kind=matching`, termasuk `manual_allocations`, `document_allocations` dan form GL lama, menyimpan keputusan Matching secara langsung (`completeMatching=true` internal). Kasus berstatus `matched`, state mutasi `ALLOCATED`, hasil penuh `MATCHED`; hasil parsial/selisih mempertahankan status sebenarnya. Respons kembali ke Matching tanpa `case_id` atau anchor review. Jalur tersebut tidak memerlukan hak submit/review/approve atau binding approval, dan tidak membuat approved snapshot. Hak `bank.match.create`, validasi evidence, hold, kapasitas, transaksi serta idempotency tetap berlaku. Kasus terminal tersebut ditolak oleh endpoint transisi approval dan batch.

Sumber [controllers](../../faros-app/app/Http/Controllers), [services](../../faros-app/app/Services), [OperationMessage](../../faros-app/app/Support/OperationMessage.php).
