"""Read-only CR inventory/migration audit; never seed, migrate or call SAP."""
import hashlib, json, os, shutil, subprocess, sys, zipfile
from datetime import datetime, timezone
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
APP = ROOT / 'faros-app'
OUT = ROOT / 'docs/evidence/report-center-rbac/2026-11-17'
OUT.mkdir(parents=True, exist_ok=True)
MODE = sys.argv[1] if len(sys.argv) > 1 else 'before'
EXCLUDED = {'vendor', 'node_modules', 'storage', '.git'}

def inventory():
    result = {}
    for p in APP.rglob('*'):
        rel = p.relative_to(APP)
        if not p.is_file() or EXCLUDED.intersection(rel.parts) or any(x.startswith('.env') for x in rel.parts) or rel.parts[:2] == ('bootstrap', 'cache'):
            continue
        result[str(rel).replace('\\', '/')] = hashlib.sha256(p.read_bytes()).hexdigest()
    return result

current = inventory()
(OUT / f'app-source-{MODE}.json').write_text(json.dumps(current, indent=2), encoding='utf8')
if MODE == 'before':
    with zipfile.ZipFile(OUT / 'owned-documents-before.zip', 'w', zipfile.ZIP_DEFLATED) as z:
        for name in ['CURRENT_PHASE.md', 'DECISION_LOG.md', 'HANDOVER_LOG.md', 'UI_REDESIGN_PLAN.md']:
            p = ROOT / 'docs' / name
            if p.exists(): z.write(p, 'docs/' + name)
    attachment = Path('C:/Users/ghear/.codex/attachments/2c86493c-fb87-4148-bf1e-0767c3f6fde7/Pasted text.txt')
    (ROOT / 'docs/reviews/REPORT_CENTER_RBAC_REQUEST.md').write_text(attachment.read_text(encoding='utf8'), encoding='utf8')
    audits = []
    for environment, schema in [('local', 'faros_phase01_local'), ('testing', 'faros_phase01_testing')]:
        env = os.environ.copy(); env['APP_ENV'] = environment
        code = r"""<?php require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $c=config('database.connections.mysql');
        if(!in_array($c['host'],['127.0.0.1','localhost'],true) || (int)$c['port']!==3307 || $c['database']!==%s){fwrite(STDERR,'Scope guard refused');exit(2);}
        $tables=['roles','permissions','role_permissions','user_roles','user_company_access','audit_events','management_reports','approval_workflows','approval_steps'];
        $structure=[];foreach($tables as $t){if(!Illuminate\Support\Facades\Schema::hasTable($t)){$structure[$t]=['exists'=>false];continue;}
        $structure[$t]=['exists'=>true,'columns'=>Illuminate\Support\Facades\DB::select('SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_KEY FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',[$t]),'indexes'=>Illuminate\Support\Facades\DB::select('SELECT INDEX_NAME,COLUMN_NAME,NON_UNIQUE,SEQ_IN_INDEX FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY INDEX_NAME,SEQ_IN_INDEX',[$t]),'foreign_keys'=>Illuminate\Support\Facades\DB::select('SELECT COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND REFERENCED_TABLE_NAME IS NOT NULL',[$t])];}
        echo json_encode(['environment'=>app()->environment(),'migrations'=>Illuminate\Support\Facades\DB::table('migrations')->orderBy('id')->get(['migration','batch']),'schema'=>$structure],JSON_THROW_ON_ERROR);
        """ % json.dumps(schema)
        run = subprocess.run([shutil.which('php')], input=code, cwd=APP, env=env, capture_output=True, text=True, creationflags=subprocess.CREATE_NO_WINDOW)
        if run.returncode:
            raise RuntimeError('Read-only schema audit refused/failed; no credentials or SQL errors emitted.')
        audits.append(json.loads(run.stdout))
    (OUT / 'schema-readonly.json').write_text(json.dumps(audits, indent=2), encoding='utf8')
    print(json.dumps({'git_available': bool(shutil.which('git')), 'git_directory': (ROOT/'.git').exists(), 'app_files':len(current), 'migrations':{a['environment']:len(a['migrations']) for a in audits}, 'database_mutations':False}))
else:
    before = json.loads((OUT/'app-source-before.json').read_text())
    differences = [k for k in sorted(before.keys() | current.keys()) if before.get(k) != current.get(k)]
    result = {'checked_at_utc':datetime.now(timezone.utc).isoformat(),'app_files':len(current),'changed_app_files':differences,'unchanged':not differences}
    (OUT/'app-source-preservation.json').write_text(json.dumps(result,indent=2),encoding='utf8')
    print(json.dumps(result))
    if differences: sys.exit(1)
