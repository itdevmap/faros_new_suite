# Dashboard dan Temuan tanpa worker

Scope: ringkasan Dashboard Keuangan, konsolidasi saldo bank, dan tab Temuan bank membaca bukti lokal secara langsung saat cache dingin, lalu menggunakan cache dengan scope/version/permission yang sama. Pembacaan tidak menjadwalkan job tampilan atau analisis AR/AP. Sinkronisasi, intake, matching, dan analisis yang memang belum dibuat tetap merupakan proses terpisah.

Ownership: controller dashboard/Temuan, projection tampilan, pembacaan portfolio dan saldo bank, helper scope request, pengujian terkait, serta dokumentasi domain/handover. Pertahankan perubahan aset frontend yang sudah ada. Tidak ada migrasi, perubahan .env, rematch, approval, atau restart worker operasional.

Acceptance: cache dingin/hangat dapat dibaca dengan queue database tanpa worker; flag async lama tidak memaksa halaman ini mengantre; tidak ada dispatch/auto-start worker pada jalur tersebut; sumber, cutoff, izin, integritas, null untuk bukti tidak tersedia, dan audit tetap berlaku. Uji endpoint, status/live card, penolakan akses, cache invalidation, serta lint PHP/Blade.

Rollback: kembalikan hanya perubahan delivery ini dan helper baru; cache memakai namespace berbeda sehingga hasil async lama tidak disalahgunakan. Jangan rollback perubahan aset frontend sebelumnya atau data operasional.
