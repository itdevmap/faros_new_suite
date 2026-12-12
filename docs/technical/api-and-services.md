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

Sumber [controllers](../../faros-app/app/Http/Controllers), [services](../../faros-app/app/Services), [OperationMessage](../../faros-app/app/Support/OperationMessage.php).
