import hashlib,json,difflib
from pathlib import Path
root=Path.cwd();out=root/'docs/evidence/dashboard-2/2026-12-13';pre=out/'preimages'
shared=['faros-app/routes/web.php','faros-app/app/Http/Controllers/GlobalSourceController.php','faros-app/app/Http/Middleware/ApplyGlobalSource.php','faros-app/app/Services/Reporting/DashboardDisplayProjection.php','faros-app/resources/views/layouts/dashboard-v3.blade.php','faros-app/resources/views/workspace/global-source-picker.blade.php','faros-app/tests/Feature/CanonicalFinancialPageTest.php']
added=['faros-app/app/Services/Reporting/BankBalanceConsolidation.php','faros-app/app/Http/Controllers/BankConsolidationController.php','faros-app/resources/views/workspace/pages/bank-consolidation.blade.php','faros-app/public/css/bank-consolidation.css','faros-app/public/js/bank-consolidation.js','faros-app/tests/Feature/BankBalanceConsolidationTest.php']
paths=shared+added+['faros-app/public/js/operations-v3.js']
patch=[];manifest=[]
for name in paths:
 file=root/name;before=pre/name.replace('/','__')
 manifest.append({'path':name,'sha256':hashlib.sha256(file.read_bytes()).hexdigest(),'ownership':'additive shared hunk' if name in shared or 'operations-v3.js' in name else 'new file','preimage_sha256':hashlib.sha256(before.read_bytes()).hexdigest() if before.exists() else None})
 if before.exists():patch.extend(difflib.unified_diff(before.read_text(encoding='utf8').splitlines(True),file.read_text(encoding='utf8').splitlines(True),fromfile='baseline/'+name,tofile=name))
(out/'owned-shared.patch').write_text(''.join(patch),encoding='utf8');(out/'runtime-manifest.json').write_text(json.dumps(manifest,indent=2),encoding='utf8')
print(json.dumps({'runtime_files':len(paths),'preserved_shared_preimages':len(shared)}))
