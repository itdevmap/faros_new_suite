"""Capture task-owned preimages and directly protected dependencies before editing."""
from pathlib import Path
import hashlib,json
R=Path(__file__).resolve().parent.parent
O=R/'docs/evidence/wc-consolidation/2026-11-22'
O.mkdir(parents=True,exist_ok=True)
owned=['faros-app/app/Http/Controllers/WorkingCapitalController.php','faros-app/app/Http/Middleware/ApplyGlobalSource.php','faros-app/resources/views/workspace/pages/working-capital.blade.php']
protected=[]
for pattern in ['faros-app/app/Services/WorkingCapital/*.php','faros-app/app/Services/Reconciliation/*.php','faros-app/database/migrations/*.php','faros-app/app/Services/AccessControl.php','faros-app/app/Services/GlobalSourceContext.php','faros-app/resources/views/workspace/operations/working-capital.blade.php','faros-app/resources/views/layouts/dashboard-v3.blade.php','faros-app/routes/web.php','docs/testing/FAROS_UAT_CHECKLIST.json']:
 protected.extend(p.relative_to(R).as_posix() for p in R.glob(pattern) if p.is_file())
def snapshot(paths,copy=False):
 result={}
 for name in sorted(set(paths)):
  b=(R/name).read_bytes();result[name]=hashlib.sha256(b).hexdigest()
  if copy:
   target=O/'preimages'/name;target.parent.mkdir(parents=True,exist_ok=True);target.write_bytes(b)
 return result
assert not (O/'before.json').exists(),'Never overwrite captured baseline'
(O/'before.json').write_text(json.dumps(snapshot(owned,True),indent=2))
(O/'protected-before.json').write_text(json.dumps(snapshot(protected),indent=2))
print(json.dumps({'owned':len(owned),'protected':len(set(protected))}))
