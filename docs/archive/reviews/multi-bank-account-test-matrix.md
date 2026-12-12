> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Multi Bank Account — regression test matrix

17 November 2026. **Status audit, bukan hasil implementasi.** Reuse SAP/scanner fixtures hanya pada guarded Testing. Akun contoh PMO/BCA/Mandiri di sini sintetis; tidak boleh dimasukkan ke database operasional.

| # | Kasus lampiran / acceptance | Bukti tahap audit | Test yang wajib pada implementasi |
|---|---|---|---|
| 1 | Company1rekening | Probe HTTP create pertama PASS | Browser tambah/master/dropdown/saldo1rekening |
| 2 | Company5rekening | Probe HTTP5create GL berbeda PASS | Master/filter/pagination/dropdown/report5rekening |
| 3 | Tiga rekening bank sama | Probe3dari5bank sama PASS | Alias/nomor berbeda, explicit selection, identity uniqueness |
| 4 | CompanyBbank sama | Belum diuji khusus task ini | Same bank/number company lain dengan source/GL benar; crosscompany denial |
| 5 | PDFrekening1 | Belum diuji khusus task ini | Scan/parse identity/approval/transaction account1; mismatch diblokir |
| 6 | Excelrekening2 | Belum diuji khusus task ini | XLSX mapping account2, currency/source/provenance, no carryover account1 |
| 7 | CSVrekening3 | Belum diuji khusus task ini | Identity dan fingerprint account3; dedupe hanya cakupan rekening sesuai |
| 8 | Emailidentitas terdeteksi | Kode reviewed; bukan live test | Validated connection+attachment identity, peraccount grant, quarantine/review |
| 9 | Emailidentitas ambigu | Gap router/manual-assignment ditemukan | Manual review, tidak auto-rekening pertama, no approval/financial inclusion |
| 10 | Rekonsiliasi tiap rekening | Kode account/GL binding reviewed |5accounts independently match; no shared allocation; totals/cutoff/evidence |
| 11 | Transfer antarrekening satu company | Belum diuji khusus task ini | BCA→Mandiri; both-account rights; signs/currency/window/capacity; no double cash |
| 12 | Banyak rekening banyak GL |5uniqueGL valid di CashEvidence PASS | Save/update duplicateGL diblokir under source lock; source/DB/env/currency negatives |
| 13 | WCtotal5rekening | Belum dibuat verified financial fixtures | Verified5cutoffs sum exact; aggregate percompany/currency; Budget company baseline once |
| 14 | Satu rekening MISSING | Probe5missing null PASS; mixed4+1belum |4verified+1missing: aggregate unknown/known subset explicit; no missing=0 |
| 15 | User2dari5rekening | GAP: account grant belum ada | Query/service/route/download/preview/approval/report/export/job deny other3; revocation rechecks |
| 16 | Inactive tidak boleh upload baru | Dropdown exclude1inactive PASS | HTTP/direct service/background upload deny; master deactivation audited |
| 17 | Histori inactive tetap dibaca sesuai grant | Gap active-only bank selection reviewed | Approved statement/match/report archive remains integrity checked/readable; new actions deny |
| 18 | Existing data tetap utuh | Runtime/migration SHA dan local counts compare pada completion | DB before/after record/hash/provenance/account snapshot checks, no destructive migration |
| 19 | Approved snapshot terisolasi rekening | Binding source code reviewed | Crossaccount snapshot/allocation injection fails; old signed snapshot unchanged after metadata edit |
| 20 | Tidak menulis SAP | Seluruh probes fakeHTTP onlyGETCOA+Login/Logout; selectedSAPnegatives PASS | Keep policy negative tests all POST/PATCH/PUT/DELETEbusiness paths, no real posting |

Tambahan wajib: stale revision/wrongenvironment409 (probePASS), duplicate physical account (probePASS), Admin metadata tanpa upload (probePASS), forged GL/source/currency, alias validation, no fullaccount leakage in logs/audit/UI, deny invalid same-company account grant, inactive historical access revoke, own privilege escalation/lastAdmin/3actors, source version changes during save, grant revoke during export, first→second save browser flow, no default multiaccount upload, >100accounts lookup/report completeness, explicit all_accounts includes newly created accounts only within approved scope, incomplete account rights never masquerade as company total, budget original baseline/reforecast/cutoff approvals/no doublecount, IDR/USD isolation.

## Evidence nyata tahap audit

`docs/evidence/multi-bank-account/2026-11-17/`:

- `audit-probes.xml`: percobaan awal1assertion gagal karena scope Admin retained Testing lebih besar; dipertahankan.
- `audit-probes-final.xml`:7tests/126assertions PASS setelah company filter pada probe dibetulkan.
- `selected-regression.xml`:29tests/385assertions PASS termasuk7probe yang sama; tidak dijumlah.
- Runtime before/after/preservation dan local/testing audit metadata: dibaca tanpa credential/PII.

Full20acceptance implementasi belum dijalankan. Screenshot baru belum dibuat; tidak ada UI baru pada audit. SAP/Gmail/scanner/browser live bukan bagian bukti ini.
