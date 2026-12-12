> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# FAROS New Suite — Audit integrasi Gmail OAuth 2.0

## Temuan dan perubahan

OAuth baca-saja, PKCE, penyimpanan token terenkripsi, antrean impor serta jalur rekening koran dan kartu kredit sudah tersedia. Pengambilan sebelumnya memindai ulang rentang tanggal dan hasilnya hanya tercatat pada run serta dokumen hasil impor. Sistem belum punya checkpoint Gmail, daftar pesan aktual, atau status untuk lampiran yang dilewati. Kendali OAuth meminta consent pada setiap koneksi ulang dan satu rekening hanya dapat memiliki satu konfigurasi Gmail.

| Feature | Before | After | Evidence | Test Result |
|---|---|---|---|---|
| Gmail OAuth | PARTIAL. PKCE dan state sekali pakai tersedia, consent selalu diminta | Callback terikat sesi, pemakai, koneksi dan versi. Consent baru saat token offline diperlukan | GmailOAuth, RequestIdentifier | QA OAuth dengan HTTP mock |
| Multiple Account | PARTIAL. Satu konfigurasi per rekening | Beberapa alamat Gmail per rekening. Konfigurasi, filter, hak dan cursor per koneksi | Migrasi Gmail, tes scheduler multiakun | QA multiakun |
| Secure Token Storage | WORKING secara lokal. Encrypted cast tersedia | Token tetap terenkripsi, disembunyikan dari serialisasi dan absent dari job payload | MailboxConnection, FetchGmail | QA cek persistence dan payload |
| Automatic Token Refresh | PARTIAL. Refresh terkunci, status invalidasi belum terlihat | Refresh per koneksi mempertahankan refresh token lama. Token revoked mengubah status menjadi perlu otorisasi | GmailApi, GmailFetch | QA refresh, 401 dan invalid_grant |
| Initial Sync | PARTIAL. Rentang manual dipindai ulang | Default 30 hari, paginasi dan catch-up dari checkpoint sebelum pencarian | GmailHistory | QA pencarian dan catch-up |
| Incremental Sync | NOT IMPLEMENTED | History ID string, paginasi, deduplikasi dan bounded resync saat 404. Penghapusan email mempertahankan dokumen FAROS | GmailHistory, GmailMessageIntake | QA incremental, 404 dan retry |
| Automatic Scheduler | PARTIAL. Per jam dengan rentang tetap | Evaluasi tiap menit dan interval default lima menit per koneksi aktif | routes/console.php | QA interval dan isolasi tiap mailbox |
| Queue Worker | PARTIAL. Satu upaya Gmail per job | Job database atomik, empat upaya, backoff 30/120/480 detik, stale recovery dan checkpoint durable | FetchGmail, GmailFetch | QA antrean dan partial failure |
| Manual Sync | WORKING secara lokal. Tarik berdasarkan tanggal | Sinkronisasi Sekarang menggunakan jalur scheduler. Pengambilan historis tersedia terpisah | GmailController, gmail-sync-actions | QA form dan akses |
| Attachment Download | PARTIAL. PDF, XLSX dan CSV terpindai tanpa riwayat lampiran lengkap | MIME bersarang, inline dan attachment ID. Validasi isi/ukuran, private intake, dan status per lampiran | GmailMessageIntake, FileValidator | QA multi-lampiran dan unsupported |
| Duplicate Prevention | PARTIAL. Hash pada dokumen dan provenance bank | Deduplikasi identitas Gmail dan checksum intake dengan kaitan dokumen lama, termasuk upload manual | GmailInboxAttachment, StatementIntake, CreditCardDocuments | QA checksum, replay dan provenance |
| Bank Statement Routing | WORKING secara lokal melalui rekening pilihan | Tetap memakai intake rekening, dengan konflik jenis masuk tinjau dan identitas diperiksa parser | GmailMessageIntake, StatementValidation | QA karantina dan identitas sumber |
| Credit Card Routing | PARTIAL. Parser dan pemilihan kartu tersedia, alasan skip sebatas audit | Parser kartu existing memeriksa issuer, empat digit, uniqueness dan sumber. Hasil tercatat per lampiran | CreditCardDocuments, GmailInboxAttachment | QA kartu valid dan ambigu |
| Existing Parser Integration | WORKING secara lokal | Job scan/parsing Gmail tersimpan bersama intake melalui antrean database existing | StatementIntake, CreditCardDocuments | QA scanner, parsing, dan regresi |
| Account Mapping | PARTIAL. Rekening dipilih untuk mailbox | Cek akun aktif, company, environment, versi dan skop SAP. Bukti dokumen diperiksa sebelum approval | GmailFetch, StatementValidation | QA role, master, dan dokumen |
| CoA Mapping | WORKING pada kontrak FAROS | Gmail memakai CoA yang sudah tersimpan dan pasangan company/source master. Discovery tetap melalui modul existing | StatementIntake, CreditCardDocuments, SapBankGlTest | Regresi CoA sintetis |
| Review Workflow | WORKING secara lokal | Intake bank mengikuti scan dan draft/review FAROS. Kartu mengikuti validasi kartu. Konflik tercatat di detail Gmail | StatementWorkflow, GmailMessageIntake | Regresi workflow |
| UI Integration | PARTIAL. Derivasi tabel dari impor | Inbox Gmail menampilkan metadata, status dan dialog lampiran. Sambungan, jadwal, filter, dan riwayat memakai tampilan FAROS | Blade Gmail, operations-v3.js | QA render operasional dan preview |
| Security | PARTIAL. Baca-saja, state dan company grant tersedia | Jalur API tetap allowlisted, throttling, scrub callback, filter dan skop pesan tersimpan, revoke berbasis pemilik consent | Gmail API, middleware, route dan tests | QA RBAC, scope dan redaksi |
| Audit Trail | PARTIAL. Event run dan konfigurasi | Event retry, perubahan filter, koneksi ulang, pencabutan dan tinjau lampiran dengan kode aman | AuditTrailService, GmailFetch, GmailOAuth | QA verifikasi rantai audit |

## Berkas dan migrasi

- Baru pada aplikasi. `GmailHistory`, `GmailMessageIntake`, model `GmailInboxMessage` dan `GmailInboxAttachment`, partial Blade `gmail-connections`, `gmail-filter-fields`, `gmail-sync-actions`, serta `gmail-inbox-messages`.
- Diperbarui. Layanan OAuth/API/fetch, model mailbox/run, job `FetchGmail`, controller dan route Gmail, integrasi Email Inbox dan Kartu Kredit, private intake/queue, global source dan header middleware, konfigurasi Gmail, jadwal, contoh environment, `GmailPhase04Test` dan harness worker QA.
- Migrasi `2026_12_10_000002_add_gmail_sync_checkpoints_and_inbox` menambahkan checkpoint, konfigurasi dan riwayat pesan/lampiran. Batas unik rekening diganti indeks rekening untuk mendukung beberapa alamat yang terdaftar. Migrasi `2026_12_10_000003_add_gmail_inbox_source_scope` mencatat company, environment, sumber SAP dan tipe dokumen saat pesan diterima. Keduanya diterapkan pada dua schema QA. Riwayat lama yang berasal dari impor tetap tampil sebagai dokumen.
- Dependensi Composer dan npm tetap. FAROS memakai Laravel HTTP Client, Eloquent, Blade, scheduler, queue database, parser dan scanner existing.

## Konfigurasi Google dan deployment

1. Aktifkan Gmail API di project Google Cloud yang dikelola organisasi. Atur Branding, Audience dan Data Access pada Google Auth Platform. Pilih audience sesuai kebijakan Workspace dan daftarkan akun QA sebagai test user bila mode External Testing berlaku. Tambahkan scope `https://www.googleapis.com/auth/gmail.readonly`. Gmail readonly tergolong restricted. Verifikasi dan security assessment mengikuti audience, penyimpanan data dan kebijakan Google yang berlaku. [Gmail API scopes](https://developers.google.com/workspace/gmail/api/auth/scopes) · [Kebijakan data Google Workspace](https://developers.google.com/workspace/workspace-api-user-data-developer-policy)
2. Buat OAuth Client ID bertipe Web application. Daftarkan redirect URI FAROS yang persis sesuai skema, hostname, port dan path `/gmail/callback`. Untuk operator LAN gunakan domain yang dikelola organisasi dengan HTTPS dan resolusi yang dapat dijangkau browser. Google mengizinkan HTTP loopback untuk pengujian lokal. Jalankan persetujuan dari browser pada origin FAROS yang sama agar sesi dan state cocok. [OAuth web server dan redirect URI](https://developers.google.com/identity/protocols/oauth2/web-server)
3. Pada environment target, isi `APP_URL` dan variabel berikut melalui konfigurasi privat. Atur cookie produksi untuk HTTPS dan pastikan proxy/web server tidak menulis query string callback ke access log. Lindungi `APP_KEY` serta backup MySQL karena token Gmail mengikuti enkripsi FAROS.
   
   ```dotenv
   FAROS_GMAIL_CLIENT_ID=
   FAROS_GMAIL_CLIENT_SECRET=
   FAROS_GMAIL_REDIRECT_URI=
   FAROS_GMAIL_SYNC_ENABLED=false
   FAROS_GMAIL_SYNC_INTERVAL_MINUTES=5
   FAROS_GMAIL_INITIAL_SYNC_DAYS=30
   FAROS_GMAIL_JOB_TIMEOUT=600
   QUEUE_CONNECTION=database
   DB_QUEUE_RETRY_AFTER=900
   ```

4. Jalankan migrasi dengan akun migrator yang berwenang setelah backup. Worker dan web memakai akun runtime dengan akses tabel sesuai FAROS. Verifikasi `php artisan route:list --path=gmail`, `php artisan schedule:list`, dan `php artisan faros:intake:health --scanner-check --json`. Jalankan `php artisan faros:intake:work` sebagai proses terkelola. Worker yang sama memakai antrean `email,intake,parsing`. Pertahankan masa reservasi database di atas timeout 600 detik. Pada Windows, periksa batas proses scanner dan pengawasan worker karena PCNTL tidak tersedia. [Panduan runtime Windows](../guides/windows-intake-runtime.md)
5. Di Email Inbox, admin mendaftarkan alamat, master tujuan, dan pengirim tepercaya. Isi ID label Gmail dan potongan subjek bila diperlukan. Hubungkan Gmail dan verifikasi menggunakan mailbox QA serta dokumen sintetis. Operator dengan grant perusahaan menekan **Sinkronisasi Sekarang**. Setelah UAT langsung lulus, aktifkan `FAROS_GMAIL_SYNC_ENABLED=true`, aktifkan jadwal pada mailbox, dan jalankan `php artisan schedule:run` setiap menit via Task Scheduler atau cron. Mulai ulang worker setelah perubahan konfigurasi.

## Route Gmail

| Method | Path | Route |
|---|---|---|
| GET | /gmail/callback | gmail.callback |
| POST | /gmail/connections | gmail.create |
| POST | /gmail/connections/{connection}/authorize | gmail.authorize |
| POST | /gmail/connections/{connection}/disconnect | gmail.disconnect |
| POST | /gmail/connections/{connection}/fetch | gmail.fetch |
| POST | /gmail/connections/{connection}/filters | gmail.filters |
| POST | /gmail/connections/{connection}/schedule | gmail.schedule |
| POST | /gmail/connections/{connection}/sync | gmail.sync |
| GET | /gmail/runs/{run} | gmail.status |

Dialog lampiran memakai status existing `GET /intake/imports/{import}/status` dan `GET /credit-card-documents/{document}/status`. Kedua jalur menerapkan permission dokumen dan sumber terpilih.

## Bukti QA

- PHPUnit pada MySQL 3306 dan PHP 8.5.11 mencatat 74 tes lulus dengan 1.104 assertion. Suite mencakup consent OAuth, refresh dan revocation, pengirim dan skop, multiple account, checkpoint dan fallback, MIME, dedup, kegagalan parsial di tengah satu pesan, regresi upload dan kartu kredit, CoA, serta isolasi global source. Google API menggunakan mock HTTP. [Hasil PHPUnit](../../gmail/phpunit-qa.json)
- `schedule:run` menghasilkan satu job email pada database queue. Worker menyimpan checkpoint `105`. Dokumen sintetis Gmail selesai dipindai dengan ClamAV 1.4.7 dan signature `28206`, lalu selesai diparsing. Dokumen masuk status `submitted` sesuai pengaturan auto-submit yang berlaku dan menunggu review. Rantai audit lolos verifikasi. Worker QA juga membuktikan pemindaian yang gagal tetap memblokir dokumen saat definisi scanner tidak tersedia. [Hasil worker](../../gmail/worker-qa.json)
- Chrome pada loopback dan skema MySQL QA menjalankan enam pemeriksaan. Inbox operasional dan preview mengembalikan HTTP 200, tanpa error JavaScript atau overflow pada viewport 1366 × 768. Pengujian membuka dialog, memeriksa pesan yang perlu ditinjau, dan memastikan konsistensi tujuh tab. [Hasil browser](../../gmail/browser-inbox-qa.json) · [Email Inbox](../../gmail/screenshots/inbox-operational.png) · [Dialog lampiran](../../gmail/screenshots/inbox-attachment.png)
- Artisan mengonfirmasi sembilan route Gmail, jadwal evaluasi setiap menit, kompilasi Blade berhasil, dan kedua migrasi tercatat pada schema QA. PHP lint, pemeriksaan sintaks modul JavaScript, dan Pint pada berkas Gmail lulus.

## Batas operasional dan kesiapan

- Koneksi Gmail memakai satu tujuan terotorisasi per konfigurasi. Indikasi kartu kredit pada jalur rekening koran masuk tinjau. Finance menindaklanjuti dokumen dengan bukti identitas yang belum cukup melalui review dan pengaturan master yang tersedia.
- PDF terenkripsi, format tidak dikenal dan XLS lama memiliki status tinjau atau dilewati. Detail mencatat alasan. Ketersediaan berkas sumber mengikuti kebijakan mailbox Google. Operator dapat mengunggah format yang didukung melalui workflow privat FAROS.
- Pengujian jalur kartu kredit Gmail menggunakan mock scanner. Smoke test ClamAV untuk perubahan ini mencakup lampiran rekening koran. Percobaan terpisah untuk upload kartu manual mencapai timeout scanner pada host QA.
- Batas kerja default 100 pesan per run, 100 lampiran per pesan dan 21 halaman API. Oversubscription ditahan dengan status gagal dan cursor dipertahankan. Gunakan filter mailbox lebih spesifik atau pengambilan historis untuk investigasi. Fallback history 404 terbatas pada jendela awal yang dikonfigurasi, sehingga backlog di luar jendela memerlukan pengambilan berdasarkan periode. [Sinkronisasi Gmail dan History API](https://developers.google.com/workspace/gmail/api/guides/sync)
- Jika mailbox dipakai oleh beberapa konfigurasi, putuskan akses FAROS per koneksi. Kelola izin proyek Google dari akun pemilik bila semua koneksi memang perlu dihentikan. Dokumen yang sudah masuk mengikuti kebijakan retensi FAROS.
- UAT provider live masih terbuka. Google Client ID dan Client Secret kosong pada environment lokal yang diperiksa. UAT memerlukan project OAuth yang disetujui, callback yang diterima Google, serta mailbox QA berizin berisi lampiran sintetis. Belum ada perubahan schema production, penarikan Gmail nyata, matching dari intake Gmail, atau posting SAP.
