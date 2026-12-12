# Arsitektur sistem

**IMPLEMENTED** pada source. Runtime dan deployment eksternal **NOT VERIFIED**.

```mermaid
flowchart LR
    U[Browser] --> H[Laravel web dan middleware]
    H --> C[Workspace dan action controller]
    C --> B[Blade dan aset V3]
    C --> S[Services domain]
    S --> D[(MySQL dan audit)]
    S --> F[Storage privat]
    S --> Q[Database queue]
    T[Scheduler] --> Q
    Q --> W[Worker]
    W --> S
    S --> SAP[SAP Service Layer read-only]
    S --> Gmail[Gmail OAuth dan Gmail API]
    W --> O[Scanner dan OCR]
    D --> E[Evidence approved dan snapshot]
    E --> R[Bank AR AP dan Working Capital]
```

`public/index.php` menyerahkan request ke Laravel. Middleware menerapkan sesi, user aktif, request identity dan scope sumber. Controller merender Blade atau memanggil service domain. Eloquent, transaksi MySQL dan audit mengikat evidence. Intake memublikasikan mutasi approved. SAP menyediakan snapshot. Bank, AR dan AP mengolah keduanya. Working Capital dan laporan memakai sumber yang lolos pemeriksaan evidence. QA berjalan pada schema terjaga dengan fixture dan provider tiruan sesuai skenario.

Sumber [bootstrap](../../faros-app/bootstrap/app.php), [provider](../../faros-app/app/Providers/AppServiceProvider.php), [workspace](../../faros-app/app/Http/Controllers/WorkspaceController.php). Lihat [konfigurasi](../operations/configuration.md) dan [sinkronisasi](../business-process/data-synchronization.md).
