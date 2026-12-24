"""Native Closing lifecycle on sanitized actual Blade; deterministic GET-only status transport.

No authenticated Laravel browser session, SAP traffic or business action. Own isolated Chrome only.
"""
import ast, base64, functools, http.server, json, os, re, subprocess, sys, tempfile, threading, time, urllib.parse, urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/closing/2026-12-22/all-companies-01'
phase = sys.argv[1]
if phase not in ['before', 'after', 'final'] or (OUT / f'browser-{phase}.json').exists():
    raise RuntimeError('Use an unrecorded before/after phase')
captures = {}
for label, file_label in [('map-initial','source-4-initial'),('map-after-queue','source-4-cf-ready')]:
    meta = json.loads((OUT / f'{file_label}.json').read_text())
    captures[label] = (ROOT / 'faros-app/storage/app/private' / meta['private_html']).read_text(encoding='utf8')
if phase != 'before':
    meta = json.loads((OUT / 'source-4-cf-ready.json').read_text())
    captures['map-initial'] = (ROOT / 'faros-app/storage/app/private' / meta['private_html']).read_text(encoding='utf8')
    captures['map-after-queue'] = captures['map-initial']
    # Keep the real filters, assets and markup; only simulate a delayed worker state.
    if 'data-closing-preparing' not in captures['map-initial']:
        banner = '<section class="closing-warning" role="status" data-closing-preparing><strong>Menyiapkan laporan Closing…</strong><p data-closing-preparing-message>Snapshot sedang diperiksa oleh worker.</p><span class="closing-skeleton"></span></section>'
        captures['map-initial'] = captures['map-initial'].replace('<div class="closing-kpis ', banner + '<div class="closing-kpis ', 1)

class Assets(http.server.SimpleHTTPRequestHandler):
    navigations = []
    asset_requests = []
    def do_GET(self):
        if self.path.startswith('/qa-origin') or self.path.startswith('/closing'):
            self.navigations.append(self.path)
            content = b'<!doctype html><title>Closing lifecycle</title>' if self.path.startswith('/qa-origin') else markup('map-after-queue').encode()
            self.send_response(200); self.send_header('Content-Type', 'text/html; charset=utf-8'); self.end_headers(); self.wfile.write(content); return
        if not self.path.split('?', 1)[0].endswith(('.css','.js','.png','.svg','.woff','.woff2','.ico')):
            self.send_error(403); return
        self.asset_requests.append(self.path)
        if phase != 'before' and '/operations-v3.js' in self.path:
            self.send_error(503); return
        super().do_GET()
    def log_message(self, *args): pass
    def list_directory(self, path): self.send_error(403)

server = http.server.ThreadingHTTPServer(('127.0.0.1',0),functools.partial(Assets,directory=str(ROOT/'faros-app/public')))
threading.Thread(target=server.serve_forever,daemon=True).start()
origin = f'http://127.0.0.1:{server.server_port}'
def markup(label):
    h = re.sub(r'<script\b(?![^>]*type=["\']application/json["\'])[^>]*>.*?</script>','',captures[label], flags=re.S|re.I)
    return h.replace('http://127.0.0.1:8871',origin).replace('http://127.0.0.1:8872',origin)
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<cdp>','exec'),globals())
profile=Path(tempfile.mkdtemp(prefix='faros-closing-display-'))
browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
checks=[]
REQUESTS, ERRORS = [], []
def check(name,value):
    checks.append({'name':name,'passed':bool(value)})
    if not value: raise RuntimeError(name)
def wait(expr,seconds=12):
    end=time.monotonic()+seconds
    while time.monotonic()<end:
        try:
            if c.js(expr): return True
        except RuntimeError: pass
        time.sleep(.03)
    return False
def load(mode,width=1440):
    url=origin+'/qa-origin?'+mode
    c.call('Page.navigate',{'url':url});wait('location.href==='+json.dumps(url)+' && document.readyState==="complete"')
    c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':1000,'deviceScaleFactor':1,'mobile':False})
    c.call('Page.setDocumentContent',{'frameId':c.call('Page.getFrameTree')['frameTree']['frame']['id'],'html':markup('map-initial')})
    # Accelerate poll boundaries only. Request abort timers stay real and bounded.
    c.js('history.replaceState({},"","/closing");window.qaMode='+json.dumps(mode)+';window.qaReadyHtml='+json.dumps(markup('map-after-queue'))+';'+'''
        window.qaClock=0;window.qaPollingEnabled=false;window.qaRequests=[];const realNow=Date.now();Date.now=()=>realNow+qaClock;
        const nativeTimer=window.setTimeout.bind(window);window.setTimeout=(fn,ms,...args)=>{if(fn.name!=='poll')return nativeTimer(fn,ms,...args);const run=()=>{if(!qaPollingEnabled){nativeTimer(run,20);return;}qaClock+=ms;fn(...args);};return nativeTimer(run,12);};
        window.fetch=async(url,options={})=>{
            qaRequests.push({url:String(url),method:options.method||'GET'});
            if(qaMode==='global-apply' && options.method==='POST' && String(url).endsWith('/context/source')){
                const r=new Response(qaReadyHtml,{headers:{'Content-Type':'text/html'}});Object.defineProperty(r,'url',{value:location.origin+'/closing?tab=cash-flow'});return r;
            }
            if(!String(url).includes('/closing/status?'))throw new Error('Unexpected request');
            if(qaMode==='network')throw new Error('Offline');
            if(qaMode==='context')return new Response('{}',{status:409,headers:{'Content-Type':'application/json'}});
            const status=qaMode==='failed'?'FAILED':((qaMode==='late-ready'&&qaClock>=180000 || qaMode==='progress-late'&&qaClock>=1200000)?'READY':'PREPARING');
            const result={status,code:qaMode==='failed'?'CLOSING_PREPARATION_TIMEOUT':null};if(qaMode.startsWith('progress-'))Object.assign(result,{phase:'SOURCE_PREPARATION',progress:{ready:qaMode==='progress-stalled'?1:Math.floor(qaClock/15000),total:2000}});return new Response(JSON.stringify(result),{headers:{'Content-Type':'application/json'}});
        };const p=document.createElement('script');p.src='/js/premium.js?qa';document.body.append(p);true''')
    check(f'{width}_{mode}_native_mount',wait('document.querySelector("[data-closing]")?.dataset.mounted==="1"'))
    c.js('qaPollingEnabled=true')

try:
    for _ in range(100):
        try: port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
        except (OSError,IndexError):time.sleep(.1)
    pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
    c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'));raw=c.js;c.js=lambda e:raw('(()=>eval('+json.dumps(e)+'))()')
    c.call('Page.enable');c.call('Runtime.enable');c.call('Network.enable')
    if phase=='before':
        load('late-ready')
        check('reproduced_polling_stops_before_late_worker_ready',wait('document.querySelector("[data-closing-preparing]")?.dataset.closingPreparationStopped==="WAIT_EXCEEDED"'))
        check('reproduced_no_automatic_ready_navigation',not any(p.startswith('/closing?') for p in Assets.navigations))
        observed=c.js('({polls:qaRequests.length,elapsed_simulated_ms:qaClock,stop:document.querySelector("[data-closing-preparing]").dataset.closingPreparationStopped})')
    else:
        observed={}
        for width in [1440,390]:
            load('late-ready',width)
            check(f'{width}_late_ready_automatically_navigates',wait('document.readyState==="complete" && location.search.includes("end_month=2026-11") && !!document.querySelector("[data-closing-state]") && !document.querySelector("[data-closing-preparing]")'))
            check(f'{width}_exact_scope_preserved',c.js('new URLSearchParams(location.search).getAll("company_ids[]").join()==="4" && new URLSearchParams(location.search).get("tab")==="cash-flow"'))
            check(f'{width}_actual_cash_balances_visible',c.js('document.querySelector("[data-closing-state]").textContent.includes("2026-11") && [...document.querySelectorAll(".closing-kpi strong")].every(e=>e.textContent!=="N/A")'))
            check(f'{width}_no_horizontal_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'))
            (OUT/f'map-nov-{width}.png').write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']))
        for mode,expected in [('pending','WAIT_EXCEEDED'),('failed','FAILED'),('context','CONTEXT_CHANGED'),('network','STATUS_UNAVAILABLE')]:
            load(mode)
            check(mode+'_bounded_terminal_state',wait('document.querySelector("[data-closing-preparing]")?.dataset.closingPreparationStopped==='+json.dumps(expected)))
            check(mode+'_no_mutations',c.js('qaRequests.every(r=>r.method==="GET")'))
            if mode=='pending':check('wait_budget_covers_worker_envelope',c.js('qaClock>=600000 && qaClock<=620000'))
            if mode=='failed':check('failure_reason_is_actionable',c.js('document.querySelector("[data-closing-preparing-message]").textContent.includes("batas waktu")'))
            if mode=='network':check('network_is_bounded_to_three_failures',c.js('qaRequests.length===3'))
        load('progress-late')
        check('progress_keeps_observing_past_ten_minutes_until_ready',wait('document.readyState==="complete" && location.search.includes("end_month=2026-11") && !!document.querySelector("[data-closing-state]") && !document.querySelector("[data-closing-preparing]")'))
        load('progress-bounded')
        check('progress_never_spins_beyond_absolute_limit',wait('document.querySelector("[data-closing-preparing]")?.dataset.closingPreparationStopped==="WAIT_EXCEEDED"'))
        check('progress_total_budget_is_thirty_minutes',c.js('qaClock>=1800000 && qaClock<=1815000'))
        load('progress-stalled')
        check('stalled_progress_stops_with_explicit_message',wait('document.querySelector("[data-closing-preparing]")?.dataset.closingPreparationStopped==="WAIT_EXCEEDED"'))
        check('stalled_progress_has_ten_minute_idle_limit',c.js('qaClock>=600000 && qaClock<=630000'))
        check('closing_uses_versioned_module_asset',any('/js/closing.js?v=' in p for p in Assets.asset_requests))
        check('closing_does_not_import_unrelated_operations_modules',not any('/operations-v3.js' in p for p in Assets.asset_requests))
        if phase=='final':
            load('global-apply')
            c.js('document.querySelector("[data-global-source]").requestSubmit();true')
            check('global_apply_replaces_pending_with_actual_ready_markup',wait('!document.querySelector("[data-closing-preparing]") && document.querySelector("[data-closing]")?.dataset.mounted==="1"'))
            check('global_apply_keeps_closing_route_and_map_filter',c.js('location.pathname==="/closing" && JSON.parse(document.querySelector("[data-closing-state]").textContent).input.company_ids.join()==="4"'))
            check('global_apply_performs_one_context_post_only',c.js('qaRequests.filter(r=>r.method==="POST").length===1 && qaRequests.filter(r=>r.method==="POST").every(r=>r.url.endsWith("/context/source"))'))
    result={'at':time.strftime('%Y-%m-%dT%H:%M:%SZ',time.gmtime()),'provenance':'Native premium/control/Closing modules; actual sanitized MAP Blade; simulated GET status/time, no authenticated HTTP login or Finance UAT','phase':phase,'observed':observed,'checks':checks}
    (OUT/f'browser-{phase}.json').write_text(json.dumps(result,indent=2),encoding='utf8');print(json.dumps(result))
except Exception:
    attempt = next(i for i in range(1,100) if not (OUT/f'browser-{phase}-attempt-{i}.json').exists())
    try: state = c.js('({ready:document.querySelector("[data-control-v3]")?.dataset.ready,module:document.querySelector("[data-closing]")?.dataset.closingModule,mounted:document.querySelector("[data-closing]")?.dataset.mounted,message:document.querySelector("[data-request-status]")?.textContent})')
    except Exception: state = None
    (OUT/f'browser-{phase}-attempt-{attempt}.json').write_text(json.dumps({'checks':checks,'requests':REQUESTS,'errors':ERRORS,'assets':Assets.asset_requests,'state':state},indent=2),encoding='utf8')
    print(json.dumps({'state':state,'errors':ERRORS,'assets':Assets.asset_requests[-12:]}))
    raise
finally:
    try:c.call('Browser.close')
    except Exception:pass
    browser.wait(timeout=15);server.shutdown();server.server_close()
