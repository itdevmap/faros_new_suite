"""Package only this continuation's owned files. No environment, credentials or database dump."""
from pathlib import Path
import datetime,difflib,hashlib,json,zipfile,xml.etree.ElementTree as ET
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/ar-completeness/2026-11-22'
before=json.loads((OUT/'before-manifest.json').read_text())
new=[
 'faros-app/app/Services/Sap/SapArCollector.php','faros-app/app/Services/Sap/SapRuntime.php',
 'faros-app/app/Services/Reconciliation/ArReadiness.php','faros-app/app/Services/Reconciliation/ArReportComparison.php','faros-app/app/Services/Reconciliation/SapActivityWindow.php',
 'faros-app/routes/sap-runtime.php','faros-app/resources/views/workspace/pages/ar-source-coverage.blade.php',
 'faros-app/database/migrations/2026_11_22_000001_add_ar_source_coverage_mode.php',
 'faros-app/tests/Feature/ArSourceCoverageTest.php','faros-app/tests/Unit/ArReportComparisonTest.php','faros-app/tests/Unit/SapRuntimeTest.php','faros-app/tests/Unit/SapActivityWindowTest.php',
 'scripts/ar-compare-sap-report.php','scripts/ar-refund-capability.php','scripts/migrate-ar-coverage.php',
 'docs/reviews/AR_COMPLETENESS_SCOPE_20261122.md','docs/reviews/AR_COMPLETENESS_DESIGN_20261122.md','docs/reviews/AR_COMPLETENESS_DELIVERY_20261122.md','docs/guides/AR_SOURCE_COMPLETENESS.md']
new += [p.relative_to(ROOT).as_posix() for p in (ROOT/'scripts').glob('ar-completeness*') if p.is_file()]
files=sorted(set(before)|set(new));manifest=[];patch=[]
with zipfile.ZipFile(OUT/'source-before.zip','w',zipfile.ZIP_DEFLATED) as a,zipfile.ZipFile(OUT/'source-after.zip','w',zipfile.ZIP_DEFLATED) as b:
 for name in files:
  p=(ROOT/name).resolve()
  if not p.is_relative_to(ROOT) or not p.is_file():raise RuntimeError('Owned file missing')
  raw=p.read_bytes();old=b''
  if name in before:
   old=(OUT/'preimages'/name).read_bytes()
   if hashlib.sha256(old).hexdigest()!=before[name]:raise RuntimeError('Preimage checksum mismatch')
   a.writestr(name,old)
  b.writestr(name,raw)
  manifest.append({'path':name,'action':'MODIFIED' if name in before else 'ADDED','before_sha256':before.get(name),'after_sha256':hashlib.sha256(raw).hexdigest()})
  patch.extend(difflib.unified_diff(old.decode('utf-8-sig').splitlines(keepends=True),raw.decode('utf-8-sig').splitlines(keepends=True),fromfile='a/'+name,tofile='b/'+name))
(OUT/'manifest.json').write_text(json.dumps(manifest,indent=2),encoding='utf8');(OUT/'owned-source.patch').write_text(''.join(patch),encoding='utf8')
protected=json.loads((OUT/'protected-before.json').read_text());mismatches=[p for p,h in protected.items() if hashlib.sha256((ROOT/p).read_bytes()).hexdigest()!=h]
cases={};runs=[]
for p in sorted(OUT.glob('*.xml'),key=lambda p:p.stat().st_mtime):
 if not p.stat().st_size:continue
 tree=ET.parse(p).getroot();count=failed=0
 for t in tree.iter('testcase'):
  key=t.get('classname','')+'::'+t.get('name','');status='FAIL' if any(t.find(x) is not None for x in ['failure','error']) else ('SKIPPED' if t.find('skipped') is not None else 'PASS');count+=1;failed+=status=='FAIL';cases[key]={'status':status,'evidence':p.name,'assertions':int(t.get('assertions','0'))}
 runs.append({'file':p.name,'tests':count,'failures':failed})
tests={'unique_cases':len(cases),'passed':sum(v['status']=='PASS' for v in cases.values()),'unresolved':[k for k,v in cases.items() if v['status']!='PASS'],'latest_assertions':sum(v['assertions'] for v in cases.values()),'runs':runs,'cases':cases};(OUT/'test-results.json').write_text(json.dumps(tests,indent=2))
browser=json.loads((OUT/'browser-checks.json').read_text());controls=json.loads((OUT/'controls-browser-checks.json').read_text());history=json.loads((OUT/'history-cohort-preservation.json').read_text());audit=json.loads((OUT/'audit-local-after.json').read_text());testing=json.loads((OUT/'audit-testing-after.json').read_text());baseline=json.loads((OUT/'audit-local-before.json').read_text())
complete={'at_utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'implementation':'DELIVERED_LOCAL_TESTING','technical_status':'PASS' if not tests['unresolved'] and not mismatches and browser['status']=='PASS' and controls['status']=='PASS' and history['status']=='PASS' and audit['audit']['valid'] and testing['audit']['valid'] else 'FAIL','business_acceptance':'WAITING_FOR_EXTERNAL_EVIDENCE','unique_test_cases':tests['unique_cases'],'latest_case_assertions':tests['latest_assertions'],'manifest_entries':len(manifest),'protected_files':len(protected),'protected_mismatches':mismatches,'security_unchanged':audit['security_fingerprints']==baseline['security_fingerprints'],'migration_impact':'2 additive sap_sync_runs fields;31 migrations/68 tables','source_id':1,'source_snapshot':'a34a0cf2-8453-4c0a-b5e9-405a15e29026','final_analysis':'34a22f5e-e36e-4796-aed4-057a6a4d3836','finance_before':baseline['counts'],'finance_after':audit['counts'],'bank_automation_delta_disclosed':True,'old_source_and_analysis_authenticated':True,'browser_financial_forms_submitted':False,'limitations':['Historical/IR/complex monetary evidence incomplete;541 invoice balances remain unproved historically','19 customer payment residuals remain unverified:17 cancellations,2 non-invoice relationships','12 additional source configurations and official SAP reports not supplied;business UAT pending','No whole-company customer-ledger/GL certification, no new15k/10-user P95 certification, no Production deployment']}
(OUT/'completion.json').write_text(json.dumps(complete,indent=2));print(json.dumps({k:v for k,v in complete.items() if k not in ['finance_before','finance_after','limitations']},indent=2))
