# Perbaikan regresi dashboard

Scope: DashboardDisplayVersion dan tes dashboard yang benar-benar memuat analisis AR/AP. Log runtime membuktikan SQL 1176 karena force index tabel fisik diterapkan pada logical view. Pertahankan UI, data, izin, audit dan seluruh pekerjaan lokal. Hilangkan hint hanya pada reader logical; urutan dan seluruh identitas hasil tetap masuk digest.

Acceptance: versi dashboard dapat dibaca dengan run AR/AP existing dan shared records, perubahan membership tetap mengubah versi, endpoint/dashboard tersedia tanpa SQL 1176. Verifikasi QA terjaga, lalu pembacaan runtime lokal dan browser tanpa tindakan finansial. Tidak ada migrasi/data finansial yang diubah. Rollback hanya hunk pembaca ini; hindari mengembalikan reader yang tidak kompatibel dengan logical view.
