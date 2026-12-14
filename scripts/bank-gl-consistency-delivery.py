"""Finalize evidence from completed runs only; no finance writes."""
from pathlib import Path
import json,hashlib,difflib,xml.etree.ElementTree as ET
R=Path(__file__).resolve().parent.parent;E=R/'docs/evidence/bank-gl-consistency/2026-12-12'
root=ET.parse(E/'focused-final.xml');cases=root.findall('.//testcase')
assert cases and not root.findall('.//failure') and not root.findall('.//error') and not root.findall('.//skipped')
tests={'tests':len(cases),'assertions':sum(int(c.get('assertions',0)) for c in cases),'failures':0,'errors':0,'source':'focused-final.xml','initial_run':'focused.xml retained: wrong-sign synthetic fixture and unique-constraint fixture corrected, not runtime bypass'}
(E/'tests-summary.json').write_text(json.dumps(tests,indent=2),encoding='utf8')
a=json.loads((E/'baseline.json').read_text());b=json.loads((E/'final.json').read_text())
assert len(b['accounts'])==4 and all(x.get('consistent') for x in b['accounts'])
assert a['preservation']==b['preservation']
(E/'preservation-comparison.json').write_text(json.dumps({'tables':list(a['preservation']),'all_unchanged':True,'scope':'Ten financial/source/security table fingerprints, baseline to final; no snapshot or allocation mutation'},indent=2),encoding='utf8')
files=['faros-app/app/Services/Reconciliation/BankBalanceOverview.php','faros-app/app/Services/Reconciliation/BankWorkspaceSummary.php','faros-app/app/Http/Controllers/BankReconciliationController.php','faros-app/resources/views/workspace/pages/bank-gl-analysis.blade.php','faros-app/resources/views/workspace/pages/bank-summary.blade.php','faros-app/resources/views/workspace/pages/bank-balance-overview.blade.php','faros-app/tests/Feature/BankBalanceOverviewTest.php','faros-app/tests/Feature/BankGlAnalysisTest.php']
manifest=[];diff=[]
for f in files:
 old=(E/'preimages'/Path(f).name).read_bytes();new=(R/f).read_bytes()
 manifest.append({'path':f,'before_sha256':hashlib.sha256(old).hexdigest(),'after_sha256':hashlib.sha256(new).hexdigest()})
 diff.extend(difflib.unified_diff(old.decode('utf-8-sig').splitlines(True),new.decode('utf-8-sig').splitlines(True),fromfile='preimage/'+f,tofile=f))
(E/'file-manifest.json').write_text(json.dumps(manifest,indent=2),encoding='utf8');(E/'owned-contextual.patch').write_text(''.join(diff),encoding='utf8')
note=f'''<!-- BANK_GL_CONSISTENCY_AUDITED_20261212 -->
12 December 2026: Bank-to-GL consistency audit delivered within current phase. Actual SMA/source2/Production 1–10 December: all four selected-account comparisons agree exactly across header/detail/company row, and every daily gross/net sum agrees with period. No arithmetic discrepancy reproduced in those current values. Found and fixed misleading movement-versus-closing/company-versus-account presentation, missing opening difference despite valid baseline, snapshot-cutoff-changing header drill-through, and latent same-date multiple-document identity divergence. Explicit approved statement now pins selected account in overview and header; defaults have stable ID tie-break and authenticated activity-window eligibility. Other company accounts retain latest approved same-date evidence.

Added exact opening + movement = closing difference bridge, complete closing row, selected account/COA/currency scope and equal-opposite gross warning. Actual BCA2133: incoming and outgoing differences each Rp46,466,000 while net/closing difference0; global -Rp5,000 is offsetting +150m,0,-300.005m,+150m across accounts, not a full reconciliation. Actual existing signed GL evidence still only through10December; do not broaden to12December or force differences to zero.

{tests['tests']} focused tests/{tests['assertions']} assertions PASS; initial2synthetic fixture failures retained/corrected through normal workflow, no runtime bypass. Six actual rendered-component screenshots at1672/390, inspected; no page overflow; static Chromium capture, not authenticated browser/business UAT. Ten financial/source/security fingerprints unchanged. No migration/schema/SAP HTTP/write/approval/phase/UAT/worker restart. Read-only display cache queued normally after expiry and existing managed worker completed it; no purge or duplicate worker. Review/manual/evidence: docs/reviews/BANK_GL_CONSISTENCY_20261212.md, docs/guides/BANK_GL_ANALYSIS.md, docs/evidence/bank-gl-consistency/2026-12-12. User refreshes Bank-to-GL Ctrl+F5. Rollback only owned contextual changes; preserve prior GL proof/latency and concurrent work.
<!-- /BANK_GL_CONSISTENCY_AUDITED_20261212 -->

'''
for name in ['docs/CURRENT_PHASE.md','docs/DECISION_LOG.md','docs/HANDOVER_LOG.md']:
 p=R/name;s=p.read_text(encoding='utf-8-sig')
 if '<!-- BANK_GL_CONSISTENCY_AUDITED_20261212 -->' not in s:p.write_text(note+s,encoding='utf8')
p=R/'docs/reviews/BANK_GL_CONSISTENCY_20261212.md';s=p.read_text(encoding='utf8')
if '## Findings and delivery' not in s:
 s+='''
## Findings and delivery

'''+note+'''
| Finding | Repair / outcome |
|---|---|
| Header movement labelled broadly as Bank-to-GL Difference; company aggregate and selected account compared without clear scope | Header explicitly Selisih Mutasi Neto Bank–GL, masked account/currency, selected-account detail caption; no data arithmetic rewritten |
| Opening difference cell always said baseline required, even with certified closing | Compute existing bank and GL opening from closing minus period movement; show exact opening difference, closing row and accounting bridge; missing stays unknown |
| Neto0 can conceal equal nonzero gross differences | Explicit visible warning whenever gross incoming/outgoing differ despite net0, independent of matching status |
| Header drill-through replaced snapshot cutoff with statement end | Preserve current snapshot cutoff; statement ID retains comparison period separately |
| Detail accepts explicit approved document while overview always picked latest same-date document; automatic header/detail ties not uniformly ordered | Overview accepts exact selected document, validates same active-source account/date/currency; selected account evidence ID retained, invalid identity rejected; header uses same ID; defaults ordered period_end/approved_at/id |
| Summary eligible statement start used dependency lower bound rather than authenticated activity window | Apply same SapActivityWindow start as detail; dependency history is not actual collection coverage |

## Actual values and why panels may differ

SMA source2 Production, snapshot3841020c-a775-4abe-8b85-5a780a12f9fe, snapshot end12Dec, comparison1–10Dec. Current actual numbers were already consistent before the presentation/selection repair; no fabricated pre-existing numeric failure. Every final account passes full summary comparison equality, exact bank/GL/closing difference equality with company row, approved statement identity, daily incoming/outgoing sums and daily net sum. JSON evidence: before.json (initial), baseline.json, final.json.

| Account | Bank closing | GL closing | Bank minus GL |
|---|---:|---:|---:|
| BCA5454 |142,671,756.18|-7,328,243.82|150,000,000.00|
| BCA2133 |4,236,270.27|4,236,270.27|0.00|
| JATIM7778 |150,207,049.49|450,212,049.49|-300,005,000.00|
| PANIN0421 |275,463,732.47|125,463,732.47|150,000,000.00|
| Company IDR |572,578,808.41|572,583,808.41|-5,000.00|

These source-backed differences require transaction investigation, not software rewriting to zero. BCA2133 bank incoming53,534,000/outgoing51,882,700; GL incoming7,068,000/outgoing5,416,700. Both gross differences46,466,000 offset, leaving net0. The audit does not classify the cause as a missing journal or complete matching without evidence. Ordinary provisional Matched remains separate from final approved allocations.

## Owned files / relationships

'''+ '\n'.join('- `'+f+'`' for f in files)+'''

No table changes or physical ERD changes; one additive nullable display field rows.statement_id identifies the selected approved source. New optional fifth BankBalanceOverview.read argument is backward compatible. Documentation/manual/handover updated. Helpers: bank-gl-consistency.php, bank-gl-consistency-preview.php, bank-gl-consistency-screenshot.py, bank-gl-consistency-runtime.php, bank-gl-consistency-ui.py, bank-gl-consistency-delivery.py and bank-gl-consistency-audit.php. Preimages and contextual patch identify owned deltas within previously dirty shared files. No matching/OCR/AR/AP/WorkingCapital engine changes.

```mermaid
flowchart LR
 S[Authenticated snapshot and activity window] --> A[Selected approved statement ID]
 A --> H[Header movement for selected account]
 A --> D[Account detail and opening/movement/closing bridge]
 A --> O[Same selected account evidence in company overview]
 S --> G[Source/date/currency-bound GL opening and movements]
 G --> H
 G --> D
 G --> O
```

## Validation and provenance

Tests: BankGlAnalysisTest, BankBalanceOverviewTest, BankWorkspaceSummaryTest. focused-final.xml is full final run; no deduplication needed. Initial focused.xml records two fixture defects (wrong expected sign and invalid duplicate unique statement FK); corrected arithmetic fixture and second fixture through actual scan/parse/three-actor approve path, preserving runtime constraints. Six screenshots from authorized actual Blade components, at1672desktop and390mobile; account3/4 overview/detail, inspected with internal mobile table scroll/no whole-page overflow. screenshot-checks.json records static provenance. It is not a logged-in browser test or business UAT acceptance.

Preservation comparison covers10tables, all identical; no own SAP requests, new sync, financial updates, approval or role changes. Preview controller adds normal signed workspace read audits. Engineering completion audit binds manifest checksum. Existing display worker handles normal expired cache warming, no process restart. Migration status checked: all existing migrations ran, including unrelated existing Holding designation; none added/run by this task.

## User steps / limitations / rollback

Refresh Rekonsiliasi Bank > Bank-to-GL Ctrl+F5. Compare the same masked account, currency and period. Company total sums all same-date eligible accounts; detail/header refer to one selected account. Movement difference compares flows, closing difference includes pre-existing opening difference. Neto0 never certifies gross matching; inspect incoming/outgoing, daily rows and final allocations. Existing10Dec proof cannot certify12Dec; new12Dec source evidence requires ordinary sync/preparation. No full application sweep or canonical UAT update.

Rollback only owned hunks from contextual patch after checking hashes, never whole-file restore or finance/source/audit deletion. Retain previous signed historical date-bound proof, streaming verification, latency changes, source policies and independent concurrent work. No approval needed to complete this already-authorized corrective audit; no next phase opened.
'''
 p.write_text(s,encoding='utf8')
p=R/'docs/guides/BANK_GL_ANALYSIS.md';s=p.read_text(encoding='utf-8-sig')
if 'Membaca hasil yang berbeda antar panel' not in s:s+='''

## Membaca hasil yang berbeda antar panel (audit12Desember2026)

- **Selisih Mutasi Neto Bank–GL** di header dan detail adalah arus masuk dikurangi keluar pada satu rekening dan periode yang tertulis. Tautan mempertahankan cut-off SAP dan rekening koran yang sama.
- **Posisi Saldo Perusahaan** menjumlah rekening aktif pada perusahaan/sumber/tanggal yang sama, terpisah per mata uang. Angka perusahaan dapat berbeda dari detail satu rekening. Pilihan dokumen rekening terpilih kini digunakan sama oleh detail dan tabel perusahaan; rekening lain memakai dokumen approved terbaru pada tanggal tersebut.
- **Selisih saldo akhir = selisih saldo awal + selisih mutasi neto**. Tabel menampilkan ketiganya. Saldo awal yang terbukti tidak lagi diberi pesan seolah baseline hilang; bukti yang benar-benar hilang tetap belum terbukti.
- Neto0 dapat menyembunyikan selisih uang masuk/keluar yang saling mengimbangi. Peringatan ditampilkan; periksa arus bruto, analisis harian dan sisa alokasi. Matched sementara berbeda dari alokasi approved final.

Contoh aktual SMA10Desember: total selisih -Rp5.000 berasal dari empat rekening dengan selisih +Rp150juta,0,-Rp300.005.000,+Rp150juta. BCA2133 neto0, tetapi selisih uang masuk dan keluar masing-masingRp46.466.000. Kondisi ini perlu ditelusuri lewat bukti transaksi; sistem tidak membuat jurnal atau mengubah angka agar seimbang. Laporan audit: ../reviews/BANK_GL_CONSISTENCY_20261212.md.
'''
p.write_text(s,encoding='utf8')
print(json.dumps({'tests':tests,'actual_accounts_consistent':4,'preservation_tables':10,'owned_runtime':6,'owned_test_files':2}))
