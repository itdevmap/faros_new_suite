# Panduan pengembangan

1. Baca [AGENTS](../../AGENTS.md) dan halaman domain dari [indeks](../README.md). Periksa status Git, route terkait, migrasi dan hasil uji terbaru. Catat scope, file ownership, acceptance dan rollback sebelum coding.
2. Gunakan Laravel Blade, controller/service dan komponen yang sudah ada. Terapkan validation, permission dan source scope di server, termasuk query dan transition. Pertahankan kalkulasi desimal, bukti approved, dan compatibility data existing.
3. Uji perubahan menu dan menu terkait beserta negative guard. Jalankan [uji terisolasi](testing.md). Bedakan bukti source, runtime QA, dan UAT bisnis.
4. Perbarui dokumen domain, keputusan jika signifikan, dan catat dampak migrasi, hubungan tabel, evidence, batasan dan langkah pemulihan yang relevan.

Sumber [Laravel app](../../faros-app), [panduan UI](../ui-ux/design-system.md), dan [keputusan](../decisions/index.md).
