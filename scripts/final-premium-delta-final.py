"""Whole requested UI scope regression; guarded PHPUnit Testing schema only."""
import subprocess,re,json,time,shutil
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/final-premium/2026-11-18'
start=time.time()
r=subprocess.run([shutil.which('php'),'-d','memory_limit=512M','vendor/bin/phpunit','--colors=never','--filter','FoundationTest|FinalPremiumInboxTest|FinalPremiumChartTest|BankAccountStatusTest|SnapshotReadBudgetTest','--log-junit',str(OUT/'delta-final-junit.xml')],cwd=ROOT/'faros-app',capture_output=True,text=True)
s=r.stdout+r.stderr
s=re.sub(r'((?:name="_token"[^>]*value|name="csrf-token"[^>]*content)=")[^"]+',r'\1[REDACTED]',s)
(OUT/'delta-final.txt').write_text(s,encoding='utf8')
result={'exit_code':r.returncode,'seconds':round(time.time()-start,3),'tail':s[-1800:]}
(OUT/'delta-final-result.json').write_text(json.dumps(result,indent=2),encoding='utf8')
print(json.dumps(result))
raise SystemExit(r.returncode)
