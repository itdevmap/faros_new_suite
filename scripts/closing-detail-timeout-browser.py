"""Native Closing drawer transport, with labelled timing/status fixtures and actual Blade."""
from pathlib import Path
import ast, base64, functools, http.server, json, os, re, subprocess, sys, tempfile, threading, time, urllib.request
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/closing/2026-12-22/detail-01'
phase=sys.argv[1]
assert phase in ['before','after','capture','capture-final'] and not (OUT/f'browser-{phase}.json').exists()
source_html={s:(ROOT/f'faros-app/storage/app/private/closing-all-companies/source-{s}-controller-final/report.html').read_text(encoding='utf8') for s in [2,3,4]}
fixture=json.loads((ROOT/'docs/evidence/closing/2026-12-17/automatic-01/final-fixtures/synthetic-detail-cash-flow.json').read_text())
class Assets(http.server.SimpleHTTPRequestHandler):
    def do_GET(self):
        if self.path.startswith('/qa-origin'):
            body=b'<!doctype html><title>Closing detail transport</title>';self.send_response(200);self.end_headers();self.wfile.write(body);return
        if phase=='before' and self.path.split('?')[0]=='/js/closing.js':
            body=(OUT/'preimages/faros-app/public/js/closing.js').read_bytes();self.send_response(200);self.send_header('Content-Type','text/javascript');self.end_headers();self.wfile.write(body);return
        if not self.path.split('?')[0].endswith(('.css','.js','.svg','.png','.ico','.woff','.woff2')):self.send_error(403);return
        super().do_GET()
    def log_message(self,*args):pass
    def list_directory(self,path):self.send_error(403)
server=http.server.ThreadingHTTPServer(('127.0.0.1',0),functools.partial(Assets,directory=str(ROOT/'faros-app/public')))
threading.Thread(target=server.serve_forever,daemon=True).start();origin=f'http://127.0.0.1:{server.server_port}'
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<cdp>','exec'),globals())
profile=Path(tempfile.mkdtemp(prefix='faros-closing-detail-'))
browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
checks=[];observed={};REQUESTS=[];ERRORS=[]
def check(n,v):
    checks.append({'name':n,'passed':bool(v)})
    if not v:raise RuntimeError(n)
def wait(e,seconds=15):
    end=time.monotonic()+seconds
    while time.monotonic()<end:
        try:
            if c.js(e):return True
        except RuntimeError:pass
        time.sleep(.025)
    return False
def load(mode,source=3,width=1440,actual=False):
    url=origin+'/qa-origin?'+mode+'-'+str(source)+'-'+str(width)+'-'+str(time.monotonic_ns())
    c.call('Page.navigate',{'url':url});assert wait('location.href==='+json.dumps(url)+'&&document.readyState==="complete"&&document.title==="Closing detail transport"')
    c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':1000,'deviceScaleFactor':1,'mobile':False})
    html=re.sub(r'<script\b(?![^>]*type=["\']application/json["\'])[^>]*>.*?</script>','',source_html[source],flags=re.S|re.I).replace('http://127.0.0.1:8871',origin)
    c.call('Page.setDocumentContent',{'frameId':c.call('Page.getFrameTree')['frameTree']['frame']['id'],'html':html})
    data=json.loads((ROOT/f'faros-app/storage/app/private/closing-detail-timeout/source-{source}-actual-detail.json').read_text()) if actual else fixture
    if phase.startswith('capture'):
        for row in data['rows']:
            for key in ['partner','reference','description','account_name','document']:row[key]='[Disamarkan]'
    c.js('window.qaBody='+json.dumps(data)+';window.qaMode='+json.dumps(mode)+';'+'''
        history.replaceState({},'', '/closing');window.qaRequests=[];window.qaAborts=0;window.qaFirst=0;
        const nativeTimer=window.setTimeout.bind(window),nativeNow=Date.now.bind(Date),epoch=nativeNow();
        Date.now=()=>epoch+(nativeNow()-epoch)*500;
        window.setTimeout=(fn,ms,...args)=>nativeTimer(fn,[1000,5000,15000,25000].includes(ms)?Math.max(2,ms/500):ms,...args);
        window.fetch=async(url,options={})=>{
            if((options.method||'GET')!=='GET')throw new Error('No mutations in drawer checks');
            const u=new URL(String(url),location.href);if(!u.pathname.startsWith('/closing/'))throw new Error('Unexpected endpoint');
            const n=qaRequests.length+1;if(!qaFirst)qaFirst=Date.now();
            qaRequests.push({url:u.href,method:options.method||'GET',aborted:false});const row=qaRequests[n-1];
            const pending=['pending','progress','progress-late','stalled'].includes(qaMode);
            const timeout=qaMode==='timeouts'||qaMode==='retry-timeout'&&n===1||qaMode==='switch'&&n===1||qaMode==='close';
            const delay=qaMode==='slow'?18000:timeout?100000:500;
            return await new Promise((resolve,reject)=>{
                const timer=nativeTimer(()=>{
                    options.signal?.removeEventListener('abort',stop);
                    if(qaMode==='offline'||qaMode==='retry-network'&&n===1){reject(new TypeError('Network unavailable'));return;}
                    let status=200,body=qaBody;
                    if(u.pathname.endsWith('/journal'))body={read_only:true,rows:qaBody.rows.slice(0,2)};
                    if(qaMode==='denied')status=403;
                    if(qaMode==='worker'){status=409;body={status:'FAILED',code:'CLOSING_PREPARATION_TIMEOUT'};}
                    if(pending){status=202;body={status:'PREPARING'};if(qaMode.startsWith('progress')||qaMode==='stalled')Object.assign(body,{phase:'SOURCE_PREPARATION',progress:{ready:qaMode==='stalled'?1:n,total:10000}});if(qaMode==='pending'&&n>=3||qaMode==='progress-late'&&Date.now()-qaFirst>=1200000){status=200;body=qaBody;}}
                    if(qaMode==='invalid'){status=202;body={status:'BAD'};}
                    resolve(new Response(JSON.stringify(body),{status,headers:{'Content-Type':'application/json'}}));
                },delay/500);
                const stop=()=>{nativeTimer(()=>{},0);clearTimeout(timer);row.aborted=true;qaAborts++;reject(new DOMException('Aborted','AbortError'));};
                if(options.signal?.aborted)stop();else options.signal?.addEventListener('abort',stop,{once:true});
            });
        };const script=document.createElement('script');script.src='/js/premium.js?detail-qa';document.body.append(script);true''')
    check(f'{mode}_{source}_{width}_native_mount',wait('document.querySelector("[data-closing]")?.dataset.mounted==="1"'))
def click_reported():c.js('document.querySelector(\'[data-closing-target="item:3:109:out"]\').click();true')
def ready():return wait('!!document.querySelector("[data-closing-detail-results] tbody tr")&&document.querySelector("[data-closing-detail-loading]").hidden')
def error():return wait('!document.querySelector("[data-closing-detail-error]").hidden')
try:
    for _ in range(100):
        try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
        except (OSError,IndexError):time.sleep(.1)
    pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'));c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'));raw=c.js;c.js=lambda e:raw('(()=>eval('+json.dumps(e)+'))()')
    c.call('Page.enable');c.call('Runtime.enable')
    if phase=='before':
        load('slow');click_reported();check('reproduced_15second_request_aborts_entire_detail',error());check('reproduced_no_retry',c.js('qaRequests.length===1&&qaAborts===1'))
        observed=c.js('({requests:qaRequests.length,message:document.querySelector("[data-closing-detail-error]").textContent})')
    else:
        for mode in ([] if phase.startswith('capture') else ['slow','retry-timeout','retry-network','pending','progress-late']):
            load(mode);click_reported();check(mode+'_eventually_renders_detail',ready());check(mode+'_keeps_exact_target_and_period',c.js('qaRequests.every(r=>{const p=new URL(r.url).searchParams;return p.get("target")==="item:3:109:out"&&p.get("end_month")==="2026-11"&&p.getAll("company_ids[]").join()==="3"})'))
            if mode.startswith('retry-'):check(mode+'_bounded_successful_retry',c.js('qaRequests.length===2'))
        for mode,needle,count in ([] if phase.startswith('capture') else [('timeouts','tiga percobaan',3),('offline','tiga percobaan',3),('denied','Akses rincian ditolak',1),('worker','CLOSING_PREPARATION_TIMEOUT',1),('invalid','tidak valid',1),('progress','kemajuannya berhenti',None),('stalled','kemajuannya berhenti',None)]):
            load(mode);click_reported();check(mode+'_bounded_actionable_failure',error() and c.js('document.querySelector("[data-closing-detail-error]").textContent.includes('+json.dumps(needle)+')'));check(mode+'_no_stale_total_or_rows',c.js('document.querySelector("[data-closing-detail-total]").textContent.charCodeAt(0)===8212&&!document.querySelector("[data-closing-detail-results] tbody tr")'))
            if count:check(mode+'_request_limit',c.js('qaRequests.length==='+str(count)))
        if not phase.startswith('capture'):
            load('switch');click_reported();c.js('''[...document.querySelectorAll('[data-closing-target^="item:"]')].find(b=>b.dataset.closingTarget!=="item:3:109:out").click();true''');check('switch_cancels_old_and_renders_new',ready() and c.js('qaRequests[0].aborted&&qaRequests.length===2&&document.querySelector("[data-closing-detail-error]").hidden'))
            load('close');click_reported();c.js('document.querySelector("[data-closing-close]").click();true');check('close_cancels_pending',wait('qaAborts===1') and c.js('document.querySelector("[data-closing-detail]").hidden'))
        deadline=time.monotonic()+900
        while not (OUT/'actual.json').exists() and time.monotonic()<deadline:time.sleep(.5)
        assert (OUT/'actual.json').exists(), 'Wait for all-company actual observation before replaying its private rows'
        for source in [2,3,4]:
            for width in ([1440,390] if source==3 else [1440]):
                load('actual',source=source,width=width,actual=True)
                actual=json.loads((OUT/'actual.json').read_text());task=next(t for t in actual['tasks'] if t['source_id']==source and t['kind']=='detail' and 'variant' not in t)
                target=task['filter']['target'];c.js('document.querySelector('+json.dumps('[data-closing-target="'+target+'"]')+').click();true');check(f'actual_{source}_detail_visible',ready());check(f'actual_{source}_report_total_visible',c.js('document.querySelector("[data-closing-detail-total]").textContent.includes("IDR")'))
                c.js('document.querySelector("[data-journal]").click();true');check(f'actual_{source}_journal_visible',wait('!!document.querySelector("[data-closing-journal] table")'))
                check(f'actual_{source}_only_get',c.js('qaRequests.every(r=>r.method==="GET")'))
                if source==3:
                    c.js('document.querySelector("[data-closing-journal]").hidden=true;document.querySelector("[data-closing-detail]").scrollIntoView({behavior:"instant",block:"start"});true')
                    time.sleep(.15)
                    check(f'actual_pmi_{width}_no_page_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
                    (OUT/f'pmi-detail-{width}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']))
    result={'at':time.strftime('%Y-%m-%dT%H:%M:%SZ',time.gmtime()),'phase':phase,'provenance':'Native premium/control/Closing on actual sanitized Blade. Accelerated transport/timing/error fixtures; final actual source bodies replayed locally. No authenticated browser login or live HTTP timing/Finance UAT claim.','observed':observed,'checks':checks};(OUT/f'browser-{phase}.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
except Exception:
    n=next(n for n in range(1,100) if not (OUT/f'browser-{phase}-attempt-{n}.json').exists());(OUT/f'browser-{phase}-attempt-{n}.json').write_text(json.dumps({'checks':checks,'requests':c.js('window.qaRequests||[]'),'errors':ERRORS,'message':c.js('document.querySelector("[data-closing-detail-error]")?.textContent')},indent=2));raise
finally:
    try:c.call('Browser.close')
    except Exception:pass
    browser.wait(timeout=15);server.shutdown();server.server_close()
