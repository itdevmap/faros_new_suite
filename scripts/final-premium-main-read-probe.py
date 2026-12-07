"""Read-only main-database snapshot budget probe; emits no IDs or payload."""
import subprocess,shutil,json
from pathlib import Path
root=Path(__file__).resolve().parent.parent
code="""<?php require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();$s=App\\Models\\SapSnapshot::latest('captured_at')->firstOrFail();try{app(App\\Services\\Reconciliation\\SnapshotEvidence::class)->read($s->id,['JournalEntries','ChartOfAccounts'],$s->period_end);$status='READ_OK';}catch(DomainException $e){$status=$e->getMessage();}echo json_encode(['status'=>$status,'peak_bytes'=>memory_get_peak_usage(true),'limit'=>ini_get('memory_limit'),'mutations'=>false]);"""
r=subprocess.run([shutil.which('php'),'-d','memory_limit=128M'],input=code,text=True,capture_output=True,cwd=root/'faros-app')
if r.returncode:raise RuntimeError('Read-only budget probe failed')
v=json.loads(r.stdout)
(root/'docs/evidence/final-premium/2026-11-18/main-read-budget.json').write_text(json.dumps(v,indent=2))
print(json.dumps(v))
