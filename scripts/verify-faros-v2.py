"""Secret-free source diff, syntax checks, UAT continuity and reproducible artifact manifest."""
import ast, difflib, hashlib, json, subprocess, zipfile
from datetime import datetime, timezone
from pathlib import Path

ROOT=Path(__file__).resolve().parent.parent
APP=ROOT/'faros-app'
OUT=ROOT/'docs/faros-v2/evidence/phase-b'
baseline=json.loads((OUT/'source-before.json').read_text(encoding='utf8'))
before={i['path']:i['sha256'] for i in baseline['files']}
source=ast.parse((ROOT/'docs/faros-v2/evidence/audit_repository.py').read_text(encoding='utf8'))
namespace={'__file__':str(ROOT/'docs/faros-v2/evidence/audit_repository.py')}
definitions=[n for n in source.body if isinstance(n,(ast.Import,ast.ImportFrom,ast.FunctionDef)) or isinstance(n,ast.Assign) and any(isinstance(t,ast.Name) and t.id in ('ROOT','OUT','APP') for t in n.targets)]
exec(compile(ast.Module(body=definitions,type_ignores=[]),'<source-inventory>','exec'),namespace)
current={i['path']:i for i in namespace['inventory']()}
owned_scripts=['migrate-faros-v2.php','faros-v2-sap-contract.php','qa-v2-workload.php','faros-v2-benchmark.py','verify-faros-v2.py','faros-v2-local-readiness.php','faros-v2-regression.py','faros-v2-delivery.py','faros-v2-check-delivery.py']
for relative in ['docs/testing/FAROS_UAT_CHECKLIST.json','docs/testing/FAROS_UAT_CHECKLIST.md']+['scripts/'+n for n in owned_scripts]:
    p=ROOT/relative
    if p.is_file():current[relative]={'path':relative,'sha256':hashlib.sha256(p.read_bytes()).hexdigest(),'bytes':p.stat().st_size}
changes=[{'path':p,'before':before.get(p),'after':current.get(p,{}).get('sha256')} for p in sorted(set(before)|set(current)) if before.get(p)!=current.get(p,{}).get('sha256')]
checks=[];syntax=[]
checks.append({'name':'canonical_uat_history_unchanged','passed':all(before[p]==current[p]['sha256'] for p in ['docs/testing/FAROS_UAT_CHECKLIST.json','docs/testing/FAROS_UAT_CHECKLIST.md'])})
checks.append({'name':'canonical_reference_assets_unchanged','passed':not any(c['path'].startswith(('assets/ui/','docs/ui-reference/')) for c in changes)})
checks.append({'name':'no_source_file_deleted','passed':not any(c['after'] is None for c in changes)})
for c in changes:
    p=ROOT/c['path']
    if p.suffix=='.php' and not p.name.endswith('.blade.php') and p.exists():
        run=subprocess.run(['php','-l',str(p)],capture_output=True,text=True,cwd=APP)
        syntax.append({'path':c['path'],'exit_code':run.returncode})
checks.append({'name':'changed_php_syntax','passed':all(s['exit_code']==0 for s in syntax),'files':len(syntax)})
with zipfile.ZipFile(OUT/'source-before.zip') as originals:
    names=set(originals.namelist());diff=[]
    for c in changes:
        relative=c['path'];p=ROOT/relative
        if not p.exists() or p.suffix.lower() not in ('.php','.py','.ps1','.js','.css','.json','.xml','.md'):continue
        old=originals.read(relative).decode('utf-8-sig',errors='replace').splitlines(True) if relative in names else []
        new=p.read_text(encoding='utf-8-sig',errors='replace').splitlines(True)
        diff.extend(difflib.unified_diff(old,new,fromfile='before/'+relative,tofile='after/'+relative))
    (OUT/'implementation.patch').write_text(''.join(diff),encoding='utf8')
with zipfile.ZipFile(OUT/'changed-source.zip','w',compression=zipfile.ZIP_DEFLATED) as archive:
    for c in changes:
        if c['after']:archive.write(ROOT/c['path'],c['path'])
result={'captured_at_utc':datetime.now(timezone.utc).isoformat(),'git':'Unavailable; no .git or Git executable','baseline':baseline.get('captured_at_utc'),'files':list(current.values()),'changes':changes,'syntax':syntax,'checks':checks}
(OUT/'source-final.json').write_text(json.dumps(result,indent=2,ensure_ascii=False)+'\n',encoding='utf8')
print(json.dumps({'changed_files':len(changes),'php_syntax_files':len(syntax),'checks':checks}))
if any(not c['passed'] for c in checks):raise SystemExit(1)
