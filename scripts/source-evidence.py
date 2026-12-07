"""Secret-free source inventory/backups. Does not copy actual env, vendor, storage or evidence."""
from pathlib import Path
import hashlib,json,shutil,sys,tempfile,zipfile
ROOT=Path(__file__).resolve().parent.parent
phase=sys.argv[1]
if phase not in ['05','06','07','08','09','10']:raise SystemExit('Explicit authorized phase required')
OUT=ROOT/f'docs/evidence/phase-{phase}/2026-11-17';OUT.mkdir(parents=True,exist_ok=True)
def files():
    paths=[]
    for base in ['faros-app/app','faros-app/config','faros-app/database','faros-app/resources','faros-app/public','faros-app/routes','faros-app/tests','scripts','docs']:
        paths += [p for p in (ROOT/base).rglob('*') if p.is_file() and '__pycache__' not in p.parts and 'evidence' not in p.relative_to(ROOT).parts]
    if phase=='10':paths += [p for p in (ROOT/'faros-app/bootstrap').rglob('*') if p.is_file() and 'cache' not in p.parts]
    paths += [ROOT/'faros-app'/p for p in ['composer.json','composer.lock','.env.example','phpunit.xml']]
    paths += [ROOT/p for p in ['00_START_HERE/README.md','README_CODEX.md','AGENTS.md']]
    return {p.relative_to(ROOT).as_posix():hashlib.sha256(p.read_bytes()).hexdigest() for p in paths}
if '--before' in sys.argv:
    if (OUT/'session.json').exists():raise SystemExit('Existing precode evidence cannot be overwritten')
    inv=files();back=Path(tempfile.mkdtemp(prefix='faros-phase'+phase+'-before-'))
    for name in inv:
        target=back/name;target.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(ROOT/name,target)
    (OUT/'session.json').write_text(json.dumps({'backup_directory':str(back),'inventory':inv},indent=2),encoding='utf8')
else:
    data=json.loads((OUT/'session.json').read_text(encoding='utf8'));old=data['inventory'];new=files();back=Path(data['backup_directory'])
    with zipfile.ZipFile(OUT/'source-before.zip','w',zipfile.ZIP_DEFLATED) as z:
        for name in old:
            if (back/name).is_file():z.write(back/name,name)
    delta={'changed':[k for k,v in old.items() if k in new and new[k]!=v],'new':[k for k in new if k not in old],'removed':[k for k in old if k not in new]}
    (OUT/'inventory-after.json').write_text(json.dumps(new,indent=2),encoding='utf8');(OUT/'inventory-diff.json').write_text(json.dumps(delta,indent=2),encoding='utf8')
    print(json.dumps({k:len(v) for k,v in delta.items()}))
