"""Isolated Blade + native Chrome checks. Captures GET submissions; all POST disabled."""
import ast
import base64
import json
from pathlib import Path
import re
import subprocess
import tempfile
import threading
import time
import urllib.request
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer

ROOT = Path(__file__).resolve().parent.parent
FIXTURES = Path(tempfile.gettempdir()) / 'faros-period-ui-visual'
OUT = ROOT / 'docs/evidence/period-filter-ui/2026-12-22'
tree = ast.parse((ROOT / 'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n, (ast.Import, ast.ImportFrom)) or isinstance(n, ast.ClassDef) and n.name == 'CDP'], type_ignores=[]), '<cdp>', 'exec'), globals())
CONTRACTS = '''<section id="qa-period-contracts">
<form method="get" id="qa-audit"><label>Dari<input type="date" name="from" value="2026-11-01"></label><label>Sampai<input type="date" name="to" value="2026-11-03"></label><input name="actor" value="permitted"><button type="submit">Cari</button></form>
<form method="get" id="qa-report"><label>Dari<input type="date" name="period_start" value="2026-11-01" required></label><label>Cut-off<input type="date" name="cutoff" value="2026-11-03" max="2026-12-22" required></label><label>As-of<input type="date" name="as_of" value="2026-11-03"></label><button type="submit">Tampilkan</button></form>
<form method="get" id="qa-due"><label>Jatuh tempo dari<input type="date" name="due_from"></label><label>Sampai<input type="date" name="due_to"></label><button>Terapkan</button></form>
<form method="get" id="qa-actual"><label>Mutasi dari<input type="date" name="actual_from" value="2026-11-01"></label><label>Sampai<input type="date" name="actual_to" value="2026-11-03"></label><button>Terapkan</button></form>
<form method="get" id="qa-payment"><div class="ar-date-filter"><span>Tanggal Payment</span><input type="date" name="payment_from" value="2026-11-01" aria-label="Pembayaran dari"><input type="date" name="payment_to" value="2026-11-03" aria-label="Pembayaran sampai"></div><button>Terapkan</button></form>
<form method="get" id="qa-single"><label>Cut-off<input type="date" name="cutoff" value="2026-11-03" max="2026-12-22" required></label><button>Terapkan</button></form>
<form method="get" id="qa-disabled"><fieldset disabled><label>Tanggal<input type="date" name="cutoff" value="2026-11-03" required></label></fieldset><button>Terapkan</button></form>
<details class="v3-workspace-period" id="qa-dashboard"><summary data-dashboard-period-open><span><strong>1 Nov 2026</strong></span></summary><form method="get" class="v3-period-popover" data-dashboard-period-filter><input type="hidden" name="source_id" value="9"><div class="v3-period-range"><label>Dari<input type="date" name="period_start" value="2026-11-01" required></label><label>Sampai<input type="date" name="cutoff" value="2026-11-03" required></label></div><div class="control-actions"><button type="submit">Terapkan</button></div></form></details>
<form method="post" id="qa-business-date"><label>Tanggal pembayaran<input type="date" name="expected_date" value="2026-11-03" required></label><button>Simpan</button></form>
</section>'''


class Handler(SimpleHTTPRequestHandler):
    def __init__(self, *args, **kwargs):
        super().__init__(*args, directory=str(ROOT / 'faros-app/public'), **kwargs)

    def log_message(self, *args):
        pass

    def handle(self):
        try:
            super().handle()
        except (BrokenPipeError, ConnectionResetError):
            pass

    def do_POST(self):
        self.send_error(405)

    def do_GET(self):
        if self.path.split('?')[0] not in ['/findings', '/matching', '/dashboard']:
            return super().do_GET()
        fixture = 'matching' if self.path.split('?')[0] == '/matching' else 'findings'
        html = (FIXTURES / (fixture + '.html')).read_text(encoding='utf8')
        html = re.sub(r'<script\b(?![^>]*data-sidebar-state)[^>]*>.*?</script>', '', html, flags=re.S)
        html = re.sub(r'https?://(?:127\.0\.0\.1|localhost)(?::\d+)?', '', html)
        html = re.sub(r'(<meta name="csrf-token" content=")[^"]*', r'\1REDACTED', html)
        html = html.replace('</main>', CONTRACTS + '</main>')
        html += '''<script type="module">
        window.submissions=[];window.uiErrors=[];
        if(location.pathname==='/dashboard')document.querySelector('.v3-context').append(document.querySelector('#qa-dashboard'));
        addEventListener('error',e=>window.uiErrors.push(e.message));
        const {mount:mountSource}=await import('/js/global-source.js');mountSource(document.querySelector('#premium-shell'));
        window.fieldRefs=[...document.querySelectorAll('form[method=get] input[type=date]')];window.formRefs=fieldRefs.map(x=>x.form);
        window.originalFields=window.fieldRefs.map(x=>[x.name,x.value,x.required,x.disabled,x.min,x.max]);
        window.beforeForms=[...document.querySelectorAll('form[method=get]')].map(f=>[...new FormData(f)]);
        const {mountShell}=await import('/js/v3-shell.js?v=20261222-shared-period');
        window.periodApi=await import('/js/period-filters.js?v=20261222-shared-period');
        const root=document.querySelector('#premium-shell');mountShell(root);
        root.addEventListener('submit',event=>{event.preventDefault();const f=event.target;const entries=[...new FormData(f)];if(event.submitter?.name)entries.push([event.submitter.name,event.submitter.value]);window.submissions.push(entries);});
        window.periodReady=true;
        </script>'''
        self.send_response(200)
        self.send_header('Content-Type', 'text/html; charset=utf-8')
        self.end_headers()
        self.wfile.write(html.encode())


server = ThreadingHTTPServer(('127.0.0.1', 0), Handler)
threading.Thread(target=server.serve_forever, daemon=True).start()
profile = Path(tempfile.mkdtemp(prefix='faros-period-ui-browser-'))
browser = subprocess.Popen([r'C:/Program Files/Google/Chrome/Application/chrome.exe', '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=subprocess.CREATE_NO_WINDOW)
checks = []
extra_checks = {}
try:
    for _ in range(200):
        try:
            port = (profile / 'DevToolsActivePort').read_text().splitlines()[0]
            break
        except (OSError, IndexError):
            time.sleep(.1)
    else:
        raise RuntimeError('Chrome startup failed')
    c = CDP(next(p['webSocketDebuggerUrl'] for p in json.load(urllib.request.urlopen('http://127.0.0.1:' + port + '/json')) if p['type'] == 'page'))
    c.call('Page.enable')
    c.call('Runtime.enable')
    for width in [1366, 1024, 390]:
        c.call('Emulation.setDeviceMetricsOverride', {'width': width, 'height': 768, 'deviceScaleFactor': 1, 'mobile': False})
        c.call('Page.navigate', {'url': 'http://127.0.0.1:' + str(server.server_port) + '/findings'})
        for _ in range(150):
            if c.js('window.periodReady===true'):
                break
            time.sleep(.1)
        result = c.js('''(()=>({
          originalInputsKept:fieldRefs.every((x,i)=>x.isConnected && x.form===formRefs[i]),
          attributesKept:JSON.stringify(originalFields)===JSON.stringify(fieldRefs.map(x=>[x.name,x.value,x.required,x.disabled,x.min,x.max])),
          parametersKept:JSON.stringify(beforeForms)===JSON.stringify([...document.querySelectorAll('form[method=get]')].map(f=>[...new FormData(f)])),
          rawGetDates:[...document.querySelectorAll('form[method=get] input[type=date]')].filter(x=>!x.closest('[data-date-filter]')).length,
          noNestedPickers:document.querySelectorAll('[data-date-filter] [data-date-filter]').length===0,
          businessDateKept:!document.querySelector('#qa-business-date [data-date-filter]'),
          dashboardSinglePicker:document.querySelectorAll('#qa-dashboard [data-date-filter]').length===0 && !!document.querySelector('#qa-dashboard [data-period-modes]'),
          noOverflow:document.documentElement.scrollWidth<=innerWidth+1,
          leapDay:periodApi.monthRange('2024-02',{},{}).join('/')==='2024-02-01/2024-02-29',
          cappedMonth:periodApi.monthRange('2026-12',{}, {max:'2026-12-18'})[1]==='2026-12-18',
          crossYear:periodApi.periodLabel('2025-12-31','2026-01-02').includes('2025') && periodApi.periodLabel('2025-12-31','2026-01-02').includes('2026')
        }))()''')
        result['width'] = width
        checks.append(result)
        assert all(result[k] for k in ['originalInputsKept','attributesKept','parametersKept','noNestedPickers','businessDateKept','dashboardSinglePicker','noOverflow','leapDay','cappedMonth','crossYear']) and result['rawGetDates'] == 0, result
        c.js('document.querySelector("#qa-period-contracts").hidden=true; window.picker=document.querySelector(".bank-document-filters [data-date-filter]");picker.querySelector("summary").click()')
        time.sleep(.1)
        result['popover'] = c.js('''(()=>{const p=picker.querySelector('[data-date-filter-panel]'),r=p.getBoundingClientRect();return {open:p.matches(':popover-open'),fits:r.left>=0&&r.right<=document.documentElement.clientWidth+1&&r.top>=0&&r.bottom<=innerHeight+1}})()''')
        assert result['popover']['open'] and result['popover']['fits'], result
        (OUT / ('findings-picker-' + str(width) + '.png')).write_bytes(base64.b64decode(c.call('Page.captureScreenshot', {'format': 'png'})['data']))
        c.js('''picker.querySelector('[data-period-mode=month]').click();const month=picker.querySelector('[data-period-month]');month.value='2026-11';month.dispatchEvent(new Event('change',{bubbles:true}));picker.querySelector('[data-date-filter-apply]').click()''')
        result['monthly'] = c.js('Object.fromEntries(submissions.at(-1)||[])')
        assert result['monthly']['period_start'] == '2026-11-01' and result['monthly']['period_end'] == '2026-11-30' and 'account_id' in result['monthly'] and 'invoice_module' in result['monthly'], result
        assert not any(k.startswith('faros-period-filter-') for k in result['monthly']), result
        c.js('''picker.querySelector('summary').click();picker.querySelector('[data-period-mode=range]').click();const f=picker.querySelector('[name=period_start]'),t=picker.querySelector('[name=period_end]');f.value='2026-11-02';t.value='2026-11-03';f.dispatchEvent(new Event('change',{bubbles:true}));picker.querySelector('[data-date-filter-apply]').click()''')
        result['range'] = c.js('Object.fromEntries(submissions.at(-1)||[])')
        assert result['range']['period_start'] == '2026-11-02' and result['range']['period_end'] == '2026-11-03', result
        c.js('''picker.open=true;picker.querySelector('[data-period-mode=month]').click();const m=picker.querySelector('[data-period-month]');m.value='2027-01';m.dispatchEvent(new Event('change',{bubbles:true}));window.submittedBefore=submissions.length;picker.querySelector('[data-date-filter-apply]').click()''')
        result['invalidMonthBlocked'] = c.js('submissions.length===submittedBefore')
        assert result['invalidMonthBlocked'], result
        c.js('document.querySelector(".bank-document-filters [name=document_period]").click()')
        result['latestIntentKept'] = c.js('Object.fromEntries(submissions.at(-1)||[]).document_period==="latest"')
        assert result['latestIntentKept'], result
        c.js('''picker.open=true;picker.querySelector('[data-period-mode=range]').click();picker.querySelector('[name=period_start]').value='';picker.open=false;window.beforeInvalid=submissions.length;document.querySelector('.bank-document-filters button[type=submit]').click()''')
        time.sleep(.1)
        result['requiredDateAccessible'] = c.js('submissions.length===beforeInvalid && picker.open && picker.querySelector("[data-date-filter-panel]").matches(":popover-open") && document.activeElement.name==="period_start"')
        assert result['requiredDateAccessible'], result
        c.call('Input.dispatchKeyEvent', {'type':'keyDown','key':'Escape','code':'Escape','windowsVirtualKeyCode':27})
        c.call('Input.dispatchKeyEvent', {'type':'keyUp','key':'Escape','code':'Escape','windowsVirtualKeyCode':27})
        time.sleep(.1)
        result['escapeRestoresFocus'] = c.js('!picker.open && document.activeElement===picker.querySelector("summary")')
        result['noRuntimeErrors'] = c.js('uiErrors.length===0')
        assert result['escapeRestoresFocus'] and result['noRuntimeErrors'], result
        result['idempotentRemount'] = c.js('(()=>{const root=document.querySelector("#premium-shell"),count=root.querySelectorAll("[data-date-filter]").length;periodApi.mountDateFilters(root);return root.querySelectorAll("[data-date-filter]").length===count && !root.querySelector("[data-date-filter] [data-date-filter]")})()')
        result['singleDateStaysSingle'] = c.js('document.querySelectorAll("#qa-single [data-date-filter] input[type=date]").length===1 && document.querySelectorAll("#qa-single [data-period-modes]").length===0')
        assert result['idempotentRemount'] and result['singleDateStaysSingle'], result
        c.call('Page.navigate', {'url': 'http://127.0.0.1:' + str(server.server_port) + '/matching'})
        for _ in range(150):
            if c.js('window.periodReady===true && !!document.querySelector("header [data-workspace-period]")'):
                break
            time.sleep(.1)
        c.js('window.headerPeriod=document.querySelector("header [data-workspace-period]");headerPeriod.open=true;headerPeriod.querySelector("[name=period_mode][value=month]").click()')
        result['headerContract'] = c.js('(()=>{const f=headerPeriod.querySelector("form"),p=Object.fromEntries(new FormData(f));return {post:f.method==="post",month:p.period_mode==="month"&&!!p.month&&!p.from&&!p.to,scope:p.module==="bank"&&p.tab==="Matching",pin:!!headerPeriod.querySelector("[name=pinned]"),noNested:!headerPeriod.querySelector("[data-date-filter]")}})()')
        assert all(result['headerContract'].values()), result
    c.call('Page.navigate', {'url': 'http://127.0.0.1:' + str(server.server_port) + '/dashboard'})
    for _ in range(150):
        if c.js('window.periodReady===true && !!document.querySelector("header [data-date-filter]")'):
            break
        time.sleep(.1)
    c.js('document.querySelector("[data-page-period]").click()')
    time.sleep(.1)
    extra_checks['dashboardToolbar'] = c.js('document.querySelector("header [data-date-filter]").open && document.querySelector("header [data-date-filter-panel]").matches(":popover-open")')
    assert extra_checks['dashboardToolbar'], extra_checks
    c.js('''Object.defineProperty(HTMLElement.prototype,'showPopover',{value:undefined,configurable:true});window.fallbackForm=document.createElement('form');fallbackForm.method='get';fallbackForm.innerHTML='<label>Dari<input type="date" name="from" value="2026-11-01" required></label><label>Sampai<input type="date" name="to" value="2026-11-03" required></label><button type="submit">Terapkan</button>';document.querySelector('#main-content').append(fallbackForm);periodApi.mountDateFilters(document.querySelector('#premium-shell'));fallbackForm.querySelector('details').open=true''')
    time.sleep(.1)
    extra_checks['fallbackInline'] = c.js('!!fallbackForm.querySelector("[data-period-inline]") && fallbackForm.querySelector("input[type=date]").getBoundingClientRect().width>0 && !fallbackForm.querySelector("[popover]")')
    assert extra_checks['fallbackInline'], extra_checks
    print(json.dumps({'status':'PASS','viewports':len(checks),'nativeInputContract':True,'monthlyAndRange':True}))
finally:
    (OUT / 'browser.json').write_text(json.dumps({'provenance':'Chrome rendering isolated synthetic Blade Findings, with representative GET filter contracts, shared fields and real shell/period assets. Submissions captured locally and POST disabled; no operational writes.', 'checks':checks, 'extraChecks':extra_checks},indent=2),encoding='utf8')
    subprocess.run(['taskkill','/PID',str(browser.pid),'/T','/F'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=subprocess.CREATE_NO_WINDOW)
    server.shutdown()
