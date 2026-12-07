"""15k synthetic AR invoices /13 sources, ten independent authenticated HTTP sessions.
No live SAP requests or actual financial writes. Own Testing identities retired; history retained.
"""
import sys,concurrent.futures,http.cookiejar,json,os,re,secrets,shutil,socket,subprocess,threading,time,urllib.parse,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent;APP=ROOT/'faros-app';OUT=ROOT/'docs/evidence/pending-continuation/2026-11-20/ar-load';OUT=OUT/('retry-'+sys.argv[sys.argv.index('--attempt')+1]) if '--attempt' in sys.argv else OUT;OUT.mkdir(parents=True,exist_ok=True)
PRIVATE=APP/'storage/app/private/runtime';PHP=shutil.which('php');FLAGS=getattr(subprocess,'CREATE_NO_WINDOW',0);TAG=secrets.token_hex(6);CHECKPOINT=PRIVATE/('qa-ar-load-'+TAG+'.json');PASSWORD=secrets.token_hex(22)+'Qa1!'
BOOT="<?php putenv('APP_ENV=testing');require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();App\\Services\\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"
def php(code,timeout=1800):
    p=subprocess.run([PHP,'-d','memory_limit=256M'],input=BOOT+"try{"+code+"}catch(Throwable $e){fwrite(STDERR,get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());exit(1);}",cwd=APP,text=True,capture_output=True,timeout=timeout,creationflags=FLAGS)
    if p.returncode:raise RuntimeError(p.stderr[-180:])
    return json.loads(p.stdout)
def jsstr(v):return json.dumps(v,separators=(',',':'))
result={'scope':'Synthetic Testing AR only;15k invoices across13 sources;10 simultaneous users each on a separate selected company;all-company view tested separately','requested':{'invoices':15000,'companies':13,'sessions':10},'checks':[],'samples':[],'started_at_utc':time.strftime('%Y-%m-%dT%H:%M:%SZ',time.gmtime()),'financial_actions':0};fixture=None;servers=[];logs=[];openers=[];failure=None
def check(name,value):
    result['checks'].append({'name':name,'passed':bool(value)})
    if not value:raise RuntimeError('Check failed: '+name)
def query(tab,page=1):return '/workspace/ar?'+urllib.parse.urlencode({'mode':'operational','tab':tab,'cutoff':'2026-10-31','currency':'IDR','page':page})
def get(i,path):
    started=time.perf_counter();response=openers[i].open('http://127.0.0.1:'+str(8890+i)+path,timeout=120);body=response.read();return response.status,body,round(time.perf_counter()-started,3)
def context(i,choice):
    status,body,_=get(i,query('Dashboard AR'));token=re.search(rb'<meta name="csrf-token" content="([^"]+)"',body)[1].decode();openers[i].open('http://127.0.0.1:'+str(8890+i)+'/context/source',urllib.parse.urlencode({'_token':token,'source_choice':choice,'context_company_id':''}).encode(),timeout=120).read()
try:
    for port in range(8890,8900):
        with socket.socket() as s:
            if s.connect_ex(('127.0.0.1',port))==0:raise RuntimeError('Owned QA port occupied; existing runtime retained')
    print('Seeding isolated AR workload:15k invoices /13 companies...',flush=True)
    if '--reuse' in sys.argv:
        saved=Path(sys.argv[sys.argv.index('--reuse')+1]).resolve()
        if saved.parent!=PRIVATE.resolve() or not saved.name.startswith('qa-ar-load-'):raise RuntimeError('Exact owned AR load checkpoint required')
        fixture=json.loads(saved.read_text());fixture['reviewer']={'id':fixture['actor_ids'][1]};fixture['approver']={'id':fixture['actor_ids'][2]}
        php('$f=json_decode('+jsstr(json.dumps(fixture))+",true);$q=require '../scripts/qa-v2-workload.php';echo json_encode($q->reactivate($f,"+jsstr(PASSWORD)+"));")
        if '--repair-root' in sys.argv:fixture=php('$f=json_decode('+jsstr(json.dumps(fixture))+",true);$q=require '../scripts/pending-ar-load-fixture.php';echo json_encode($q->repairRoot($f));")
        CHECKPOINT.write_text(json.dumps(fixture),encoding='utf8')
        result['fixture_provenance']='Reactivated own retired synthetic dataset; root snapshot republished with period covering baseline fixture, no application change'
    else:
        fixture=php("$qa=require '../scripts/pending-ar-load-fixture.php';echo json_encode($qa->seed("+jsstr(PASSWORD)+','+jsstr(str(CHECKPOINT).replace('\\','/'))+','+jsstr(str(OUT/'seed-progress.json').replace('\\','/'))+'));')
    result['seed_seconds']=fixture['seed_seconds'];result['payments']=fixture['payments'];check('exact_15000_invoices_and_13_analysis_runs',fixture['invoices']==15000 and len(fixture['run_ids'])==13)
    env=os.environ.copy();env.update(APP_ENV='testing',FAROS_AR_WORKSPACE='true',FAROS_BANK_AUTOMATIC_APPROVAL='false',FAROS_SAP_LOCAL_CURRENCIES_JSON=json.dumps(fixture['currencies']))
    for port in range(8890,8900):
        log=(PRIVATE/f'ar-load-{TAG}-{port}.log').open('w',encoding='utf8');logs.append(log);servers.append(subprocess.Popen([PHP,'-d','memory_limit=128M','-d','opcache.enable_cli=1','-S',f'127.0.0.1:{port}','-t','.',str(APP/'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],cwd=APP/'public',env=env,stdout=log,stderr=subprocess.STDOUT,creationflags=FLAGS))
    for i,user in enumerate(fixture['users']):
        base=f'http://127.0.0.1:{8890+i}'
        opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()));openers.append(opener)
        for _ in range(60):
            try:html=opener.open(base+'/login',timeout=3).read();break
            except Exception:time.sleep(.2)
        token=re.search(rb'name="_token" value="([^"]+)"',html)[1].decode();html=opener.open(base+'/login',urllib.parse.urlencode({'_token':token,'email':user['email'],'password':PASSWORD}).encode(),timeout=120).read();token=re.search(rb'<meta name="csrf-token" content="([^"]+)"',html)[1].decode()
        opener.open(base+'/context/source',urllib.parse.urlencode({'_token':token,'source_choice':'sap:'+str(fixture['source_ids'][i])}).encode(),timeout=120).read()
        status,body,elapsed=get(i,query('Dashboard AR'));check('authenticated_source_'+str(i+1),status==200 and b'data-ar-workspace' in body and ('data-source-id="'+str(fixture['source_ids'][i])+'"').encode() in body);result.setdefault('warmup',[]).append({'user':i+1,'seconds':elapsed})
    barrier=threading.Barrier(10)
    def work(i):
        samples=[];barrier.wait(timeout=30)
        for repeat in range(2):
            for tab,page in [('Dashboard AR',1),('Daftar Invoice',2),('AR Aging',1)]:
                status,body,elapsed=get(i,query(tab,page));samples.append({'user':i+1,'tab':tab,'round':repeat+1,'status':status,'seconds':elapsed,'bytes':len(body),'source_preserved':('data-source-id="'+str(fixture['source_ids'][i])+'"').encode() in body,'compiled_ar':b'data-ar-workspace' in body and b'@include(' not in body})
        return samples
    print('Measuring 10 simultaneous authenticated HTTP sessions...',flush=True);started=time.perf_counter()
    with concurrent.futures.ThreadPoolExecutor(max_workers=10) as pool:
        for samples in pool.map(work,range(10)):result['samples'].extend(samples)
    result['concurrent_wall_seconds']=round(time.perf_counter()-started,3);vals=sorted(s['seconds'] for s in result['samples']);result['latency_seconds']={'p50':vals[int((len(vals)-1)*.5)],'p95':vals[int((len(vals)-1)*.95)],'max':max(vals)};check('60_http_responses_source_isolated',len(result['samples'])==60 and all(s['status']==200 and s['compiled_ar'] and s['source_preserved'] for s in result['samples']))
    # All13 aggregated sources, single management session after load, not ten global sessions.
    context(0,'faros:Testing');status,body,elapsed=get(0,query('Dashboard AR'));result['aggregate_probe']={'status':status,'compiled_ar':b'data-ar-workspace' in body,'all_scope':b'data-source-id=""' in body,'contains_15000':b'15000' in body};check('all_company_15000_invoice_view',status==200 and b'data-ar-workspace' in body and re.search(rb'Daftar Invoice AR.*?15[\.,]?000',body,re.S) is not None);result['aggregate_seconds']=elapsed
    vals=sorted(s['seconds'] for s in result['samples']);result['latency_seconds']={'p50':vals[int((len(vals)-1)*.5)],'p95':vals[int((len(vals)-1)*.95)],'max':max(vals)};result['p95_under_2_seconds']=result['latency_seconds']['p95']<2;result['runtime']={'processes':10,'independent_authenticated_users':10,'memory_limit':'128M per HTTP process','php_builtin_servers':'Ten processes to avoid a single development-server serialization artifact; not a Production deployment benchmark'}
except Exception as e:failure=type(e).__name__+': '+str(e)
finally:
    for server in servers:
        server.terminate()
        try:server.wait(timeout=15)
        except subprocess.TimeoutExpired:server.kill();server.wait(timeout=5)
    for log in logs:log.close()
    if fixture is None and CHECKPOINT.exists():fixture=json.loads(CHECKPOINT.read_text())
    if fixture:
        try:result['qa_retired']=php('$f=json_decode('+jsstr(json.dumps(fixture))+",true);$q=require '../scripts/qa-v2-workload.php';echo json_encode($q->retire($f));",timeout=120)
        except Exception as e:result['qa_retired']=False;result['retirement_failure']=type(e).__name__+': '+str(e)
    result['failure']=failure;result['processes_stopped']=all(p.poll() is not None for p in servers);(OUT/'results.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf8');print(json.dumps({'failure':failure,'checks_passed':sum(c['passed'] for c in result['checks']),'latency':result.get('latency_seconds'),'aggregate_seconds':result.get('aggregate_seconds'),'qa_retired':result.get('qa_retired'),'processes_stopped':result['processes_stopped']}),flush=True)
    if failure or not result.get('qa_retired'):raise SystemExit(1)
