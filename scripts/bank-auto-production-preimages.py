from pathlib import Path
import shutil,json
R=Path(__file__).resolve().parent.parent;E=R/'docs/evidence/bank-production-auto-approval/2026-12-12';(E/'preimages').mkdir(parents=True,exist_ok=True)
files=['faros-app/app/Services/Reconciliation/BankMatchingAutomation.php','faros-app/app/Services/Reconciliation/ReconciliationWorkflow.php','faros-app/app/Services/Reporting/ManagementReports.php','faros-app/resources/views/workspace/pages/bank-workbench.blade.php']
for f in files:
 p=E/'preimages'/f;p.parent.mkdir(parents=True,exist_ok=True)
 if not p.exists():shutil.copyfile(R/f,p)
(E/'owned-existing-files.json').write_text(json.dumps(files,indent=2),encoding='utf8')
