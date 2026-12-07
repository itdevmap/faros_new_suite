"""Two independent PHP processes compete for the same authenticated Testing source edge."""
import json,os,secrets,shutil,subprocess,time
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;APP=ROOT/'faros-app';OUT=ROOT/'docs/faros-v2/ar-reconciliation/evidence/phase-b/race';OUT.mkdir(parents=True,exist_ok=True)
PHP=shutil.which('php');FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0)
BOOT="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"
def call(code):
 p=subprocess.run([PHP,'-d','memory_limit=512M'],input=BOOT+code,text=True,cwd=APP,capture_output=True,timeout=300,creationflags=FLAGS)
 if p.returncode:raise RuntimeError('Guarded race helper refused: '+p.stderr[-150:])
 return json.loads(p.stdout)
fixture=None;workers=[];result={'scope':'Committed synthetic Testing fixture only; no SAP HTTP or actual finance mutation'}
try:
 fixture=call("$q=require '../scripts/qa-ar-workspace.php';echo json_encode($q->seed("+json.dumps(secrets.token_hex(24)+'Qa1!')+"));")
 gate=OUT/('start-'+secrets.token_hex(6));ready=[]
 for n in range(2):
  ready_file=OUT/('ready-'+gate.name+'-'+str(n));ready.append(ready_file)
  code=BOOT+"config(['v2.ar_workspace'=>true,'sap.local_currencies."+str(fixture['source_ids'][0])+"'=>'IDR']);file_put_contents("+json.dumps(str(ready_file).replace('\\','/'))+",'ready');$deadline=microtime(true)+30;while(!is_file("+json.dumps(str(gate).replace('\\','/'))+")&&microtime(true)<$deadline){usleep(20000);}try{$c=app(App\\Services\\Reconciliation\\ArProposals::class)->create(App\\Models\\User::findOrFail("+str(fixture['users'][0]['id'])+"),['run_id'=>"+json.dumps(fixture['run_id'])+",'mode'=>'SOURCE_ATTRIBUTION','request_key'=>(string)Illuminate\\Support\\Str::uuid(),'lines'=>[['invoice_key'=>'10','payment_key'=>'20','amount'=>'60000']]]);echo json_encode(['status'=>'RESERVED','case_id'=>$c->id]);}catch(DomainException $e){echo json_encode(['status'=>'REFUSED','reason'=>$e->getMessage()]);}catch(Throwable $e){echo json_encode(['status'=>'ERROR','class'=>get_class($e),'line'=>$e->getLine()]);}"
  process=subprocess.Popen([PHP,'-d','memory_limit=512M'],stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True,cwd=APP,creationflags=FLAGS);process.stdin.write(code);process.stdin.close();workers.append(process)
 deadline=time.monotonic()+30
 while not all(p.exists() for p in ready):
  if time.monotonic()>deadline:raise RuntimeError('Race barrier timeout')
  time.sleep(.05)
 result['both_processes_ready']=True;gate.write_text('start');result['outcomes']=[]
 for process in workers:
  process.wait(timeout=180);output=process.stdout.read();stderr=process.stderr.read()
  if process.returncode or stderr:raise RuntimeError('Race process refused')
  result['outcomes'].append(json.loads(output))
 result['claims']=call("echo json_encode(App\\Models\\ArAllocationClaim::where('ar_analysis_run_id',"+json.dumps(fixture['run_id'])+")->get(['amount','state'])->all());")
 result['passed']=sum(x['status']=='RESERVED' for x in result['outcomes'])==1 and sum(x.get('reason')=='AR_ALLOCATION_CAPACITY' for x in result['outcomes'])==1 and len(result['claims'])==1 and result['claims'][0]['amount']=='60000.0000'
except Exception as e:result['failure']=type(e).__name__+': '+str(e);result['passed']=False
finally:
 for process in workers:
  if process.poll() is None:process.terminate();process.wait(timeout=10)
 if fixture:
  try:result['qa_retired']=call("$f=json_decode("+json.dumps(json.dumps(fixture))+",true);$q=require '../scripts/qa-v2-workload.php';echo json_encode($q->retire($f));")
  except Exception:result['qa_retired']=False
 (OUT/'results.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf8');print(json.dumps(result));raise SystemExit(0 if result.get('passed') and result.get('qa_retired') else 1)
