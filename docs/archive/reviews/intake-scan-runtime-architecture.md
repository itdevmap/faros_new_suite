> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Scan runtime: state, bukti, dan telemetry

Database queue tetap `database`, queue scan `intake`, parser `parsing`. Upload/origin privat immutable dan after-commit dispatch dipertahankan. ScanStatement menggunakan unique-until-processing plus row lock dan attempt UUID untuk mencegah duplikasi dispatch maupun scanner bersamaan. Hasil attempt lama tidak dapat menimpa attempt baru. Lock transaksi tidak ditahan selama proses antivirus.

```mermaid
flowchart LR
    U[Upload privat + checksum] --> Q[PENDING_SCAN / intake]
    Q --> S[SCANNING / attempt UUID]
    S --> C[CLEAN / signed audit]
    S --> I[INFECTED / ditolak]
    S --> F[SCAN_FAILED / karantina]
    S --> N[SCANNER_UNAVAILABLE / karantina]
    F --> R[Repair + authorized retry]
    N --> R
    R --> Q
    C --> P[parsing queue / existing parser]
    P --> A[Existing review dan approval]
```

State publik enam nama di atas. Penyimpanan kompatibel: `pending`, `scanning`, `clean`, `infected`, `blocked`; `blocked` dibedakan menjadi scanner-unavailable vs scan-failed melalui safe reason code. Pending ketika scanner tidak siap ditampilkan unavailable tetapi queue pending tetap disimpan. Antrean dan keamanan adalah informasi berbeda. Tidak ada persentase scan palsu; indikator indeterminate selama proses berjalan.

ClamAV harus absolut, engine didukung, database tersedia dan fresh. Scan ulang memeriksa file readable/format/checksum sebelum dan setelah proses. Exit 0 adalah clean; 1 infected; lainnya, timeout, limit/encrypted alert, bukti berubah atau permission berubah menutup akses. Detail stdout/stderr/path tidak dikirim ke UI/audit. signed `import.scanned` dengan checksum, version, actor/company tetap syarat parser/download; mengubah flag clean saja tidak cukup.

Setelah clean, ScanStatement meminta parser existing menggunakan UUID request deterministik, row lock dan pemeriksaan tidak ada parse run sebelumnya. Handoff tidak melewati parser ready/evidence/current authorization guards. Default mapping dapat memerlukan koreksi operator; scan clean tidak menjamin validasi mapping, approval atau rekonsiliasi. Kegagalan enqueue parser dicatat `import.auto_parse_deferred`, tidak mengubah hasil scan; operator dapat meminta parsing melalui tab existing setelah perbaikan.

## ERD dan dictionary delta

```mermaid
erDiagram
    BANK_ACCOUNTS ||--o{ STATEMENT_IMPORTS : owns
    STATEMENT_IMPORTS ||--o{ STATEMENT_ORIGINS : provenance
    STATEMENT_IMPORTS ||--o{ STATEMENT_PARSE_RUNS : parses
    STATEMENT_IMPORTS {
        uuid id PK
        datetime scan_started_at "nullable UTC datetime6"
        datetime scan_finished_at "nullable UTC datetime6"
        uuid scan_attempt_id "nullable current scanner lease"
    }
```

Tidak ada relasi baru atau perubahan tabel keuangan. `scan_started_at`: awal attempt terbaru; `scan_finished_at`: waktu terminal attempt (termasuk kegagalan); `scan_attempt_id`: token concurrency, bukan permission. Retry mengosongkan telemetry attempt terkini; audit append-only mempertahankan riwayat attempt sebelumnya. `scanned_at`/`scan_checksum` dan bukti signed lama tetap berlaku; upload lama boleh mempunyai telemetry null, tidak dibuatkan timestamp palsu.

## Audit coverage

`import.received`, origin/dedupe dan download tetap; ditambah `import.scan_started`, terminal `import.scanned` atau `import.scan_blocked`, `import.scan_retried`, `import.auto_parse_deferred`. Existing parser-request/run/approval events tetap. Query status dibatasi bank.statement.view company scope; retry menggunakan bank.statement.upload + mutation lock. Konfigurasi Admin tidak memberi hak finance otomatis. No SAP calls/writes ditambahkan.

Worker singleton: flock private per APP_ENV/database, heartbeat/lease status. File lock bebas atau heartbeat basi berarti worker tidak siap, tanpa menebak berdasarkan PID lama. Worker timeout 600 < retry_after 900. Scanner proses memiliki timeout sendiri untuk Windows tanpa pcntl. Stale scan memerlukan repair/retry; hasil lama ditolak berdasarkan UUID. Portable setup tidak menambah service global atau mengubah antivirus Windows.
