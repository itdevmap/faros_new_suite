"""Ten concurrent CLI reads of actual cached SMA Testing evidence; ordinary view audit only."""
import json,shutil,subprocess,time
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;APP=ROOT/'faros-app';OUT=ROOT/'docs/faros-v2/ar-reconciliation/evidence/phase-b/concurrent-reads.json';FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0)
code="""<?php require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();try{if(!$app->environment('local')||config('database.connections.mysql.host')!=='127.0.0.1'||config('database.connections.mysql.database')!=='faros_phase01_local'||$app->configurationIsCached()){throw new DomainException('EXACT_TARGET_REQUIRED');}$start=microtime(true);$d=app(App\\Services\\Reconciliation\\ArWorkspace::class)->data(App\\Models\\User::findOrFail(4),['source_id'=>1,'cutoff'=>'2026-11-18','currency'=>'IDR'],'Dashboard AR');echo json_encode(['status'=>'OK','seconds'=>round(microtime(true)-$start,3),'peak_bytes'=>memory_get_peak_usage(true),'invoices'=>$d['summary']['documents'],'unknown'=>$d['summary']['unknown_open'],'visible'=>$d['rows']->count()]);}catch(Throwable $e){echo json_encode(['status'=>'REFUSED','class'=>get_class($e),'file'=>basename($e->getFile()),'line'=>$e->getLine()]);exit(1);} """
processes=[];start=time.monotonic();results=[]
for _ in range(10):
 p=subprocess.Popen([shutil.which('php'),'-d','memory_limit=128M'],stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True,cwd=APP,creationflags=FLAGS);p.stdin.write(code);p.stdin.close();processes.append(p)
for p in processes:
 try:p.wait(timeout=120);results.append(json.loads(p.stdout.read()))
 except Exception as e:results.append({'status':'ERROR','class':type(e).__name__})
 finally:
  if p.poll() is None:p.terminate();p.wait(timeout=10)
out={'scope':'10 independent CLI processes on cached actual SMA Testing; not 10 HTTP browser sessions or 15k-invoice benchmark; ordinary view audit writes, no finance changes','wall_seconds':round(time.monotonic()-start,3),'samples':results,'passed':len(results)==10 and all(r.get('status')=='OK' and r.get('invoices')==926 and r.get('unknown')==925 for r in results)};OUT.write_text(json.dumps(out,indent=2)+'\n',encoding='utf8');print(json.dumps(out));raise SystemExit(0 if out['passed'] else 1)
