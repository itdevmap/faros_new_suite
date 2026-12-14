from pathlib import Path
import json,shutil
R=Path(__file__).resolve().parent.parent;E=R/'docs/evidence/bank-account-last-six/2026-12-12';(E/'preimages').mkdir(parents=True,exist_ok=True)
files=[p for p in (R/'faros-app/resources/views').rglob('*.blade.php') if 'last_four' in p.read_text(encoding='utf-8-sig') or 'empat karakter terakhir' in p.read_text(encoding='utf-8-sig')]
owned=files+[R/f for f in ['faros-app/app/Models/BankAccount.php','faros-app/app/Http/Controllers/BankMatchingController.php','faros-app/app/Services/Reconciliation/BankCommandCenter.php','faros-app/app/Services/Reconciliation/BankBalanceOverview.php','faros-app/app/Services/WorkingCapital/CashConsolidation.php','faros-app/app/Services/Reporting/ManagementReports.php']]
for p in owned:
 dst=E/'preimages'/p.relative_to(R);dst.parent.mkdir(parents=True,exist_ok=True)
 if not dst.exists():shutil.copyfile(p,dst)
for p in files:
 s=p.read_text(encoding='utf-8-sig');s=s.replace('->last_four','->last_six').replace("$row['last_four']","$row['last_six']").replace('empat karakter terakhir','enam digit terakhir').replace('empat digit terakhir','enam digit terakhir');p.write_text(s,encoding='utf8')
for f in ['faros-app/app/Http/Controllers/BankMatchingController.php','faros-app/app/Services/Reconciliation/BankCommandCenter.php']:
 p=R/f;s=p.read_text(encoding='utf-8-sig').replace("'bank_code', 'last_four',","'bank_code', 'last_four', 'account_number',");p.write_text(s,encoding='utf8')
p=R/'faros-app/app/Services/WorkingCapital/CashConsolidation.php';s=p.read_text(encoding='utf-8-sig').replace("($a->last_four ?: '????')","$a->last_six");p.write_text(s,encoding='utf8')
p=R/'faros-app/app/Services/Reporting/ManagementReports.php';s=p.read_text(encoding='utf-8-sig').replace("mb_substr((string) $a->account_number, -4)","$a->last_six");p.write_text(s,encoding='utf8')
p=R/'faros-app/app/Services/Reconciliation/BankBalanceOverview.php';s=p.read_text(encoding='utf-8-sig').replace("'last_four' => $account->last_four,","'last_four' => $account->last_four, 'last_six' => $account->last_six,");p.write_text(s,encoding='utf8')
(E/'owned-files.json').write_text(json.dumps([str(p.relative_to(R)).replace('\\','/') for p in owned],indent=2),encoding='utf8')
print(json.dumps({'views':len(files),'runtime_files':len(owned)}))
