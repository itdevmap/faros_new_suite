# Working Capital & Budget Mingguan

**IMPLEMENTED** untuk saldo cut-off, rencana, forecast, funding, realisasi dan laporan. UAT nominal lintas company **NOT VERIFIED**.

Budget Mingguan, Budget vs Actual, Rencana AR/AP, Forecast, dan Funding Holding punya fungsi berbeda. Draft dirujuk ke periode dan bukti yang dipilih, lalu masuk review dan approval sesuai versi dan izin. Cut-off menggunakan evidence saldo bank/GL. Hanya evidence sah yang masuk perhitungan actual. Transfer antar-company diperhitungkan sesuai scope dan eliminasi konsolidasi. Unknown disajikan sebagai belum tersedia.

Sumber [WorkingCapitalController](../../faros-app/app/Http/Controllers/WorkingCapitalController.php), [WeeklyWorkspaceController](../../faros-app/app/Http/Controllers/WeeklyWorkspaceController.php), [WeeklyPlanning](../../faros-app/app/Services/WorkingCapital/WeeklyPlanning.php). Lihat [arsip desain dan kontrak Working Capital](../archive/working-capital).
