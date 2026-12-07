import json,os,subprocess,shutil
from pathlib import Path
root=Path.cwd();app=root/'faros-app';out=root/'docs/evidence/dashboard-operational-verification/2026-11-18'
result={}
for environment in ['local','testing']:
 env=os.environ.copy();env['APP_ENV']=environment
 code="<?php require 'vendor/autoload.php';$a=require 'bootstrap/app.php';$a->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();"
 if environment=='testing':code+="App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"
 code+="echo json_encode(['environment'=>app()->environment(),'migrations'=>Illuminate\\Support\\Facades\\DB::table('migrations')->count(),'audit_valid'=>app(App\\Services\\AuditTrailService::class)->verify()]);"
 p=subprocess.run([shutil.which('php')],input=code,text=True,capture_output=True,cwd=app,env=env)
 if p.returncode:raise RuntimeError('Read-only health check failed: '+environment)
 result[environment]=json.loads(p.stdout)
(out/'after-health.json').write_text(json.dumps(result,indent=2))
print(json.dumps(result))
