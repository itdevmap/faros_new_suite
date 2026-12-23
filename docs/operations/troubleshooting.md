# Troubleshooting

| Gejala | Cek awal |
|---|---|
| FAROS tidak terbuka | Konfirmasi port launcher dan proses pemilik. Periksa koneksi MySQL dan konfigurasi environment target |
| Sesi login berakhir | FAROS membuka kembali halaman masuk dengan formulir yang aktif. Jika sesi masih aktif dan formulir perlu diperbarui, gunakan **Muat ulang** di workspace |
| Dokumen tertahan | Cek worker intake, scanner dan signature, storage privat, MIME, checksum, status scan/parse dan izin |
| Rekonsiliasi Bank diblokir setelah pindah/salin database | Disk `statements` memakai `storage/app/private/bank-documents/<DB_DATABASE>/`. Pastikan berkas asli ikut dipulihkan ke namespace database target. `INTAKE_SOURCE_MISSING` berarti berkas tidak ditemukan; `INTAKE_CHECKSUM_CHANGED` berarti berkas ditemukan tetapi checksum berbeda. Pulihkan hanya salinan asli yang cocok dengan checksum dan bukti scan tersimpan; jangan mengubah checksum, audit, atau hasil matching untuk melewati pemeriksaan |
| Gmail kosong atau OAuth gagal | Cek redirect URI yang exact, challenge, callback, izin mailbox, filter, interval serta fetch run |
| Sync SAP gagal | Cek source aktif, company/CompanyDB, endpoint/TLS, worker SAP dan reason code sync. Snapshot yang tidak lengkap perlu diperiksa sebelum dipakai |
| Matching kosong atau draft tertahan | Cek approved statement, GL mapping, source version dan cutoff. Tinjau hard guard, kapasitas, hold dan evidence yang dipilih |
| Dashboard atau laporan tidak menampilkan angka | Cek periode, basis saldo, source, izin dan kondisi evidence. Pertahankan unknown ketika bukti kurang |

Command health worker ada pada [registri runtime](../technical/background-jobs.md). Pilih perintah sesuai scope dan environment. Catat request identifier atau run ID tanpa menyertakan data sensitif. Lihat [instalasi](installation.md), [konfigurasi](configuration.md) dan [workflow rekonsiliasi](../business-process/reconciliation-workflow.md).
