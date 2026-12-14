"""Bind scoped automation code to tests and real, still-progressing worker evidence."""
from pathlib import Path
import difflib,hashlib,json,subprocess,xml.etree.ElementTree as ET
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/evidence/ar-matched-approval/2026-12-14'
names=['app/Services/Reconciliation/ArMatchedReviewEvidence.php','app/Services/Reconciliation/ArMatchedApproval.php','app/Jobs/ApproveMatchedReceivables.php','app/Jobs/AnalyzeReceivables.php','app/Services/Reconciliation/ReconciliationWorkflow.php','app/Services/Reporting/ManagementReports.php','app/Providers/AppServiceProvider.php','app/Support/OperationMessage.php','config/v2.php','.env.example','public/css/ar-workspace.css','resources/views/workspace/pages/ar-workspace.blade.php','resources/views/workspace/pages/ar-detail.blade.php','resources/views/workspace/pages/ar-detail-actions.blade.php','resources/views/workspace/pages/ar-automatic-approval.blade.php','tests/Feature/ArMatchedApprovalTest.php']
files={};patch=[]
for short in names:
 name='faros-app/'+short;p=ROOT/name;pre=OUT/'preimages'/name.replace('/','__');before=pre.read_text(encoding='utf8') if pre.exists() else ''
 files[name]={'before_sha256':hashlib.sha256(pre.read_bytes()).hexdigest() if pre.exists() else None,'after_sha256':hashlib.sha256(p.read_bytes()).hexdigest()}
 patch.extend(difflib.unified_diff(before.splitlines(keepends=True),p.read_text(encoding='utf8').splitlines(keepends=True),fromfile='a/'+name if pre.exists() else '/dev/null',tofile='b/'+name))
(OUT/'owned.patch').write_text(''.join(patch),encoding='utf8',newline='\n')
reverse=subprocess.run(['git','apply','--reverse','--check',str(OUT/'owned.patch')],cwd=ROOT,capture_output=True,text=True);assert reverse.returncode==0,reverse.stderr
cases={}
for name in ['new-final.xml','related.xml','claim-final.xml','view-final.xml','audit-actor-final.xml']:
 for c in ET.parse(OUT/name).iter('testcase'):cases[(c.get('classname'),c.get('name'))]={'assertions':int(c.get('assertions','0')),'passed':not any(c.find(k) is not None for k in ['failure','error','skipped'])}
assert cases and all(c['passed'] for c in cases.values())
browser=json.loads((OUT/'browser-checks.json').read_text());assert len(browser['checks'])==22 and all(c['passed'] for c in browser['checks'])
before=json.loads((OUT/'preserve-before.json').read_text())['tables'];after=json.loads((OUT/'preserve-after.json').read_text())['tables'];assert before==after
live=json.loads((OUT/'live-proof.json').read_text());assert live['verified_cases']>0 and live['verified_invoice_rows']>0
status=json.loads((OUT/'runtime-status.json').read_text());enabled=json.loads((OUT/'enabled.json').read_text());worker=json.loads((OUT/'worker-ensure.json').read_text())
assert enabled['enabled'] and enabled['authenticated'] and worker['worker']['running'] and not worker['stop_requested']
assert len(status['runs'])==3 and all(r['state']['status'] in ['queued','approving','completed'] for r in status['runs'])
summary={'tests':len(cases),'assertions':sum(c['assertions'] for c in cases.values()),'browser_checks':len(browser['checks']),'all_passed':True,'reverse_patch_checked':True,'files':files,'preserved_tables':list(after),'migration_count':35,'directive':enabled,'live_authenticated':live,'status_observed':status,'remaining_work':'Background backfill continues in the managed worker; this manifest does not claim all4918 invoices approved. Current blocked groups remain held with explicit reasons. No new financial action required from users for valid matched records.','limits':'Focused synthetic Testing/Chrome checks and real local FAROS publication are not business UAT, live SAP report certification or deployment. No SAP business write, new account/grant or schema change.'}
(OUT/'delivery-manifest.json').write_text(json.dumps(summary,indent=2),encoding='utf8')
print(json.dumps({k:v for k,v in summary.items() if k in ['tests','assertions','browser_checks','all_passed','reverse_patch_checked','live_authenticated','remaining_work']}))
