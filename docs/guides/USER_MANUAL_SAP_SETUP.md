# Update18November2026 — SAP worker memory

Follow [SAP_SYNC_MEMORY_RECOVERY.md](SAP_SYNC_MEMORY_RECOVERY.md) for SAP512M worker startup and new-request retry. Earlier plain worker command below is superseded for SAP. Scanner/intake settings unchanged. Actual SAP retry not yet verified.

# UI07 / Phase03 — Koneksi SAP & Sync

Open `/workspace/sap` with configuration Admin. Create a real FAROS company under Otorisasi & Audit → Company Access → Company Registry (company code/name). In SAP → Data Source, fill company, environment, CompanyDB, HTTPS Service Layer URL, **Username SAP** and **Password SAP**, then **Daftarkan Source**. The internal credential reference is generated automatically; no manual secret-reference, IP allowlist or terminal input is required. Use a URL ending in `/b1s/v1` or `/b1s/v2`. The FAROS server must be able to reach SAP through its network/VPN. With certificate verification enabled, a private CA needs to be trusted by the FAROS server; the explicit Testing option is described below.

For an existing source, choose it under **Sumber terdaftar** and click **Pilih Sumber**. Under **Kredensial sumber terpilih**, enter both username and password and click **Simpan Kredensial**. Stored credentials are never prefilled or displayed again. Validation errors require re-entering both credential fields; ordinary company/source fields may be retained. To add another connection, open **Daftarkan source baru**. Password spaces are preserved; use the actual SAP read-only account credentials.

Saving registers/stores credentials only; it does not contact SAP or establish a successful connection. Continue to **Test Koneksi**. Replacing credentials increments the source version and clears the previous connection-test result, so run Test Koneksi again before sync. Only `sap.connection.manage` may save credentials/TLS preferences; financial/view access alone cannot. Source company/environment/CompanyDB remain fixed. Credentials are encrypted at rest; audit contains source/version/change metadata without username/password. Production remains disabled and requires TLS certificate verification. The hidden CLI is still an optional server administration fallback, not a required UI step. No real SAP credentials should be sent in chat.

**Self-signed certificate on Testing:** under the selected source, choose **Verifikasi sertifikat TLS → Nonaktif · khusus Testing**, then **Simpan Pengaturan TLS**, then **Test Connection**. This follows the user's stated setup preference. You do not need to re-enter username/password to change TLS. Default is Aktif; Production cannot opt out. Changing TLS increments the source version and clears previous test readiness; rotating credentials preserves the chosen TLS setting. Opting out skips certificate/hostname authentication for this Testing source, while HTTPS encryption, destination validation and read-only SAP requests remain. Prefer Aktif plus a trusted SAP CA when certificate authentication is needed.

If a test shows **Sertifikat TLS SAP belum dapat diverifikasi**, the TLS handshake failed before login; the source/credentials remain saved. DNS, timeout and connection-opening failures now have separate messages without raw provider details. A successful test means Login, read-only metadata GET and Logout completed under the configured identity; it does not sync business objects or verify financial evidence.

The previous **Alamat SAP belum diizinkan oleh konfigurasi server** restriction has been removed at the user's request. Refresh and save again through the frontend; you do not need to register the address/IP in server configuration. Saving validates URL format and stores credentials without contacting SAP. **Test Koneksi** then resolves the hostname (or uses the IP in the URL), checks the destination and attempts Login/read-only metadata/Logout. If the hostname cannot be found, FAROS shows a DNS/network/VPN message and keeps the encrypted saved configuration. Loopback/link-local/multicast addresses are not SAP network destinations accepted by this setup. A shared profile-menu template syntax error that previously hid the old rejection behind HTTP500 has also been corrected and recompiled. Do not send credentials in chat.

Test Koneksi reads metadata only. “Metadata terbaca” means successful authentication/read under configured identity; it does not verify bank balance, external evidence or historical completeness. Production is intentionally not enabled. Config Admin has no sync right automatically; use separate actor with sap.sync.execute + company grant.

Sync Periode takes explicit date window and objects; duplicate request key is idempotent, different data with same key rejected, parallel source run rejected. Worker processes queued/running; Riwayat polls actual counts/object progress every5s, displays failed/completed with sanitized error. Failed request can be retried through a new explicit request; old completed evidence retained. No timer-based success. No operational dummy-sync button.

Image07 composition: retained Sidebar/topbar, prominent source disclosure/four tabs, two setup/sync cards, lower history and three policy panels. Actual empty company/source/history replaces Connected/25 mock runs. Canonical mint palette reused. Six approved financial preview views/assets unchanged; screenshots compared in Phase03 evidence. Native forms have pending/disabled states and server errors. No frontend framework replaced.

Database rollback: never drop populated immutable snapshots/audit. Dedicated migrator --phase=03 --testing --rollback-test-only tested only while empty; runtime DDL denied. Source rollback reverses Phase03-owned dispatch/routes/shared sap branch and new files after inspection, preserving Phase02. Phase03 source boundary backup was taken after implementation for later phase rollback; it is not a pre-Phase03 backup. No Git history available.


Bank GL opening evidence (22 November2026): partial JournalEntries+COA sync now queues missing bank opening preparation where permitted. Existing snapshots use Bank-to-GL action. See [BANK_GL_BALANCE_SYNC.md](BANK_GL_BALANCE_SYNC.md) for Windows queue, resume, retry and private-evidence backup. Normal366day sync bound and Production gate retained.


## Kontrol worker dan Scheduler ? 28 Desember 2026

Administrator dapat mengaktifkan/menghentikan Dokumen, SAP, Rekonsiliasi, Closing dan Scheduler pada panel Worker & Scheduler di modul ini. Stop persisten dan menunggu pekerjaan aktif selesai. [Panduan lengkap](WORKER_CONTROLS.md).
