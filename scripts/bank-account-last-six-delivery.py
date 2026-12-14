from pathlib import Path
import json,hashlib,difflib,xml.etree.ElementTree as ET
R=Path(__file__).resolve().parent.parent;E=R/'docs/evidence/bank-account-last-six/2026-12-12'
cases={}
for n in ['focused.xml','related.xml','compact.xml']:
 tree=ET.parse(E/n);assert not tree.findall('.//failure') and not tree.findall('.//error') and not tree.findall('.//skipped')
 for c in tree.findall('.//testcase'):cases[(c.get('class'),c.get('name'))]={'name':c.get('name'),'class':c.get('class'),'assertions':int(c.get('assertions',0)),'evidence':n}
tests={'tests':len(cases),'assertions':sum(c['assertions'] for c in cases.values()),'cases':list(cases.values())}
assert tests['tests']==12 and tests['assertions']==96
(E/'tests-summary.json').write_text(json.dumps(tests,indent=2),encoding='utf8')
files=json.loads((E/'owned-files.json').read_text());manifest=[];diff=[]
for f in files+['faros-app/tests/Feature/CashConsolidationTest.php']:
 p=R/f;old=E/'preimages'/f
 if not old.exists():old=E/'preimages'/p.name
 a=old.read_bytes();b=p.read_bytes();manifest.append({'path':f,'before_sha256':hashlib.sha256(a).hexdigest(),'after_sha256':hashlib.sha256(b).hexdigest()})
 diff.extend(difflib.unified_diff(a.decode('utf-8-sig').splitlines(True),b.decode('utf-8-sig').splitlines(True),fromfile='preimage/'+f,tofile=f))
for f in ['faros-app/tests/Unit/BankAccountSuffixTest.php','faros-app/tests/Feature/BankAccountSuffixDisplayTest.php']:
 b=(R/f).read_bytes();manifest.append({'path':f,'new':True,'after_sha256':hashlib.sha256(b).hexdigest()})
(E/'file-manifest.json').write_text(json.dumps(manifest,indent=2),encoding='utf8');(E/'owned-contextual.patch').write_text(''.join(diff),encoding='utf8')
note='''<!-- BANK_ACCOUNT_SIX_DIGITS_20261212 -->
12December2026: user-authorized six-character bank account suffix now shared by current FAROS labels. Added derived BankAccount.last_six from existing encrypted account_number, preserves leading zeroes; original last_four4column/hash/identity untouched. Missing/invalid ciphertext returns unavailable marker without query or invented digits; account_number/account_hash remain hidden in serialization.22Bladeviews across statements/history/bank/ARreceipt/WorkingCapital/weekly/funding updated; narrow Matching/CommandCenter account projections include encrypted source internally; overview safe suffix, cash consolidation and newly built report labels updated. Historical immutable captured reports retain original signed labels.

12focused tests/96assertions PASS: accessor/privacy/zero SQL; actual upload/history/Matching/Bank-to-GL; CommandCenter/narrow Matching; WC masked detail/all weekly tabs/AR search and export negatives. All Blade templates compiled.9actual authorized Production account labels verified six characters, full numbers absent from HTML/JSON, account table hash unchanged during view, no SAP HTTP/forms. Two static actual-component screenshots1366/390 inspected, selector expanded in QA DOM only, no page overflow after restoring extracted wrapper classes; not authenticated browser/businessUAT. No runtime CSS redesign, schema/migration/financial/SAPwrite/phase/UAT/worker change.28runtimefiles (22views+6PHP),3testfiles; manifest/preimages/contextual patch and evidence docs/evidence/bank-account-last-six/2026-12-12. Manual/review docs/guides/USER_MANUAL_BANK_STATEMENT.md and docs/reviews/BANK_ACCOUNT_LAST_SIX_20261212.md. User Ctrl+F5; no account re-registration needed. Preserve concurrent dirty work; rollback only owned deltas.
<!-- /BANK_ACCOUNT_SIX_DIGITS_20261212 -->

'''
for f in ['docs/CURRENT_PHASE.md','docs/DECISION_LOG.md','docs/HANDOVER_LOG.md']:
 p=R/f;s=p.read_text(encoding='utf-8-sig')
 if '<!-- BANK_ACCOUNT_SIX_DIGITS_20261212 -->' not in s:p.write_text(note+s,encoding='utf8')
p=R/'docs/reviews/BANK_ACCOUNT_LAST_SIX_20261212.md';s=p.read_text(encoding='utf8')
if '## Delivered' not in s:s+='''

## Delivered

'''+note+'''
## Exact runtime ownership

'''+ '\n'.join('- `'+f+'`' for f in files)+'''

Tests: new Unit/BankAccountSuffixTest, new Feature/BankAccountSuffixDisplayTest and single expected display assertion in existing CashConsolidationTest. Existing suite results: focused.xml6/37 + related.xml5/51 + compact.xml1/8 =12unique/96assertions, no skips. Related test scope restricted to display consumers: WC consolidation detail, weekly tab GET smoke, AR selection search GET and export formatting/privacy, not broad financial engine sweep. Synthetic tests rolled back in testing database; no actual account/role/approval changes. Source scan finds no last_four display references in application Blade; internal stored field remains intentionally4characters. All templates compile with artisan view:cache.

## Data dictionary / relationships

No physical ERD/schema change. Existing bank_accounts.account_number encrypted remains the sole complete identity; existing last_four varchar4 retained for compatibility. New last_six virtual read-only attribute derives last6characters per read, no persistence, no accessor-triggered SQL, no automatic model JSON append. Short legacy values return their existing characters, not invented padding. Missing/invalid ciphertext returns??????. Compact account catalog reads encrypted account_number in original authorized query; hidden serialization still omits complete number and account_hash. Overview adds display-only rows.last_six while retaining last_four contract. Current CashConsolidation.masked_account and new ManagementReports.account_label use same suffix. Frozen report payloads/hashes remain immutable and can retain original4digit labels; new captures use6. No rewrite of existing signed reports or financial proofs.

```mermaid
flowchart LR
 E[Existing encrypted account_number] --> M[BankAccount last_six accessor]
 M --> V[22 current Blade label consumers]
 M --> O[Bank overview and cash consolidation safe suffix]
 M --> R[New report labels]
 E --> H[Hidden from array / JSON]
 L[Existing last_four and account hash] --> I[Unchanged stored identity]
```

## Actual checks / operation / rollback

Actual authorized actor4 Production upload catalog has9accounts, all six-character suffixes visible and full account numbers absent from rendered HTML/JSON. Two PMI BCA accounts formerly sharing2525 now visibly distinct by6characters; no public full identity printed/logged. Actual-display-checks.json stores counts/booleans and raw-table hashes only. Screenshot1366/390static components; dropdown size expanded solely in inspection DOM. Original extracted preview lacked wrapper class, initial mobile overflow corrected in QA harness by restoring application wrapper/min-width/reset, without changing runtimeCSS. No login browser/SAP/live posting/businessUAT assertion. Existing managed services untouched; regular web requests load accessor; no account upload/re-registration or worker restart required.

Helpers: bank-account-last-six-edit.py (one-time scoped edit/preimages), preview.php, screenshot.py, delivery.py, audit.php. Engineering audit binds file manifest hash; no finance action. No schema/migration added or applied, physical relationships unchanged. To rollback, reverse only contextual owned diffs and new virtual attribute; do not restore entire shared dirty controllers/services/views, alter encrypted source/last_four/hash or delete reports/audits. Keep earlier Bank-to-GL proof/latency work and independent concurrent changes. No new phase gate requested or opened.
''';p.write_text(s,encoding='utf8')
p=R/'docs/guides/USER_MANUAL_BANK_STATEMENT.md';s=p.read_text(encoding='utf-8-sig')
manual='''<!-- SIX_DIGIT_ACCOUNT_DISPLAY -->
Nomor rekening pada tampilan FAROS kini disamarkan dengan **6 digit terakhir**, misalnya `••••000123`. Berlaku pada pilihan upload, identitas rekening, riwayat/filter, rekonsiliasi, pilihan rekening AR, Working Capital/funding dan laporan baru. Angka nol di depan akhiran tetap tampil. Tekan Ctrl+F5 jika masih melihat4digit; tidak perlu mendaftarkan ulang rekening atau mengupload dokumen lagi. Pilih juga perusahaan/bank/environment yang benar; akhiran6digit tidak selalu unik. Nomor lengkap tetap terenkripsi dan tidak ditampilkan. Rekening pendek lama tidak ditambah angka buatan; jika sumber identitas tidak tersedia, UI menampilkan??????. Arsip laporan immutable yang dibuat sebelumnya mempertahankan label aslinya.
<!-- /SIX_DIGIT_ACCOUNT_DISPLAY -->

'''
if '<!-- SIX_DIGIT_ACCOUNT_DISPLAY -->' not in s:p.write_text(manual+s,encoding='utf8')
p=R/'docs/architecture/SECURITY_AUTH_AUDIT.md';s=p.read_text(encoding='utf-8-sig')
if '<!-- SIX_DIGIT_ACCOUNT_DISPLAY -->' not in s:p.write_text('<!-- SIX_DIGIT_ACCOUNT_DISPLAY -->\n12December2026 user-authorized account display standard: last6characters from encrypted BankAccount.account_number, leading zeroes retained, full identity/account_hash hidden in model serialization; original stored last_four/hash and report evidence immutable. No role/source/permission relaxation or schema changes. Missing source never reconstructed from4digit metadata. Details: docs/reviews/BANK_ACCOUNT_LAST_SIX_20261212.md.\n<!-- /SIX_DIGIT_ACCOUNT_DISPLAY -->\n\n'+s,encoding='utf8')
print(json.dumps({'runtime_files':len(files),'tests':tests['tests'],'assertions':tests['assertions'],'schema_changes':0}))
