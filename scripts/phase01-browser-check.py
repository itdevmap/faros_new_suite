"""Local Chrome QA against the dedicated MySQL testing schema; no third-party Python packages."""
import base64
import hashlib
import http.cookiejar
import json
import os
from pathlib import Path
import re
import secrets
import shutil
import socket
import struct
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parent.parent
APP = ROOT / 'faros-app'
OUT = ROOT / 'docs/evidence/phase-01/2026-11-16'
URL = 'http://127.0.0.1:8872'
PHP = shutil.which('php')
CHROME = Path(os.environ.get('PROGRAMFILES', 'C:/Program Files')) / 'Google/Chrome/Application/chrome.exe'
CHECKS = []
REQUESTS = []
ERRORS = []
SCREENS = []
TIMINGS = []


def check(name, success, detail=''):
    CHECKS.append({'name': name, 'status': 'PASS' if success else 'FAIL', 'detail': detail})


def php(code):
    bootstrap = "<?php putenv('APP_ENV=testing'); require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); "
    run = subprocess.run([PHP], input=bootstrap + code, cwd=APP, text=True, capture_output=True, creationflags=subprocess.CREATE_NO_WINDOW)
    if run.returncode:
        raise RuntimeError('PHP QA setup/check failed; inspect the dedicated testing environment locally.')
    return json.loads(run.stdout) if run.stdout.strip() else None


class CDP:
    def __init__(self, url):
        u = urllib.parse.urlsplit(url)
        self.socket = socket.create_connection((u.hostname, u.port), 10)
        self.socket.settimeout(15)
        self.ident = 0
        key = base64.b64encode(os.urandom(16)).decode()
        self.socket.sendall(f'GET {u.path} HTTP/1.1\r\nHost: {u.netloc}\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Key: {key}\r\nSec-WebSocket-Version: 13\r\n\r\n'.encode())
        header = b''
        while not header.endswith(b'\r\n\r\n'):
            header += self.socket.recv(1)
        if header.split(b' ')[1] != b'101':
            raise RuntimeError('Chrome DevTools handshake failed.')

    def read(self, count):
        data = b''
        while len(data) < count:
            part = self.socket.recv(count - len(data))
            if not part:
                raise RuntimeError('Chrome DevTools disconnected.')
            data += part
        return data

    def call(self, method, params=None):
        self.ident += 1
        ident = self.ident
        payload = json.dumps({'id': ident, 'method': method, 'params': params or {}}).encode()
        size = len(payload)
        head = bytes([129, 128 + size]) if size < 126 else bytes([129, 254]) + struct.pack('!H', size) if size < 65536 else bytes([129, 255]) + struct.pack('!Q', size)
        mask = os.urandom(4)
        self.socket.sendall(head + mask + bytes(b ^ mask[i % 4] for i, b in enumerate(payload)))
        while True:
            first, second = self.read(2)
            length = second & 127
            if length == 126:
                length = struct.unpack('!H', self.read(2))[0]
            elif length == 127:
                length = struct.unpack('!Q', self.read(8))[0]
            frame_mask = self.read(4) if second & 128 else None
            raw = self.read(length)
            if frame_mask:
                raw = bytes(b ^ frame_mask[i % 4] for i, b in enumerate(raw))
            if first & 15 == 8:
                raise RuntimeError('Chrome closed DevTools.')
            message = json.loads(raw)
            if message.get('method') == 'Network.requestWillBeSent':
                # URLs only: no headers, cookies, request bodies or passwords in evidence.
                REQUESTS.append(message['params']['request']['url'])
            if message.get('method') == 'Runtime.exceptionThrown':
                ERRORS.append(message['params']['exceptionDetails'].get('text', 'JavaScript error'))
            if message.get('id') == ident:
                if 'error' in message:
                    raise RuntimeError('Chrome DevTools command failed: ' + method)
                return message.get('result', {})

    def js(self, expression):
        value = self.call('Runtime.evaluate', {'expression': expression, 'returnByValue': True, 'awaitPromise': True})
        if 'exceptionDetails' in value:
            raise RuntimeError('Browser evaluation failed.')
        return value.get('result', {}).get('value')


server = browser = cdp = None
created = False
profile = None
error = None
OUT.mkdir(parents=True, exist_ok=True)
password = secrets.token_hex(18) + 'Qa1!'
email = 'phase01-browser@example.invalid'
try:
    with socket.socket() as probe:
        if probe.connect_ex(('127.0.0.1', 8872)) == 0:
            raise RuntimeError('QA port 8872 already occupied; refusing to share another server.')
    if not PHP or not CHROME.exists():
        raise RuntimeError('Local PHP and Chrome are required for this QA helper.')
    php("if(App\\Models\\User::where('email', '" + email + "')->exists()){exit(1);} $u=App\\Models\\User::create(['name'=>'Reviewer Phase 1','email'=>'" + email + "','password'=>" + json.dumps(password) + "]); app(App\\Services\\AuthEventRecorder::class)->record('user.provisioned',$u->id); echo json_encode(['created'=>true]);")
    created = True
    environment = os.environ.copy()
    environment['APP_ENV'] = 'testing'
    environment['APP_URL'] = URL
    server_log = open(OUT / 'browser-server.log', 'w', encoding='utf8')
    server = subprocess.Popen([PHP, '-S', '127.0.0.1:8872', '-t', '.', str(APP / 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], cwd=APP / 'public', env=environment, stdout=server_log, stderr=subprocess.STDOUT, creationflags=subprocess.CREATE_NO_WINDOW)
    for _ in range(100):
        if server.poll() is not None:
            raise RuntimeError('QA server failed to start.')
        try:
            urllib.request.urlopen(URL + '/login', timeout=2).close()
            break
        except Exception:
            time.sleep(.1)
    jar = http.cookiejar.CookieJar()
    client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
    login_html = client.open(URL + '/login').read().decode()
    token = re.search(r'name="_token" value="([^"]+)"', login_html).group(1)
    try:
        client.open(urllib.request.Request(URL + '/login', data=urllib.parse.urlencode({'email': email, 'password': password}).encode()))
        check('csrf_missing_token_rejected', False)
    except urllib.error.HTTPError as failure:
        check('csrf_missing_token_rejected', failure.code == 419, {'status': failure.code})
    session_before = next(c.value for c in jar if c.name == 'faros_testing_session')
    response = client.open(urllib.request.Request(URL + '/login', data=urllib.parse.urlencode({'email': email, 'password': password, '_token': token}).encode()))
    html = response.read().decode()
    check('http_login_redirects_to_dashboard', response.url.endswith('/dashboard') and 'Dashboard keuangan' in html)
    session_after = next(c.value for c in jar if c.name == 'faros_testing_session')
    check('login_session_cookie_rotated', session_before != session_after, 'Cookie values redacted.')
    cookie = next(c for c in jar if c.name == 'faros_testing_session')
    attributes = {key.lower(): value for key, value in cookie._rest.items()}
    check('session_cookie_flags', 'httponly' in attributes and str(attributes.get('samesite', '')).lower() == 'lax', {'http_only': 'httponly' in attributes, 'same_site': attributes.get('samesite'), 'secure': cookie.secure, 'scope': 'secure=false only for loopback HTTP'})
    storage = php("$u=App\\Models\\User::where('email','" + email + "')->first();$s=Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id',$u->id)->first();$raw=$s?base64_decode($s->payload):'';$envelope=json_decode(base64_decode($raw),true);echo json_encode(['session_row_exists'=>(bool)$s,'encrypted_envelope'=>is_array($envelope)&&isset($envelope['iv'],$envelope['value'],$envelope['mac']),'decrypts_to_authenticated_session'=>$s?str_contains(decrypt($raw),'login_web_'):false]);")
    check('mysql_session_payload_encrypted', all(storage.values()), storage)
    logout_token = re.search(r'name="_token" value="([^"]+)"', html).group(1)
    response = client.open(urllib.request.Request(URL + '/logout', data=urllib.parse.urlencode({'_token': logout_token}).encode()))
    check('http_logout_redirects_to_login', response.url.endswith('/login'))
    response = client.open(URL + '/dashboard')
    check('logout_blocks_dashboard', response.url.endswith('/login'))
    profile = Path(tempfile.mkdtemp(prefix='faros-phase01-chrome-'))
    browser = subprocess.Popen([str(CHROME), '--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check', '--disable-background-networking', '--remote-debugging-port=0', '--user-data-dir=' + str(profile), 'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=subprocess.CREATE_NO_WINDOW)
    for _ in range(100):
        if (profile / 'DevToolsActivePort').exists():
            break
        time.sleep(.1)
    port = (profile / 'DevToolsActivePort').read_text().splitlines()[0]
    pages = json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
    cdp = CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type'] == 'page'))
    version = cdp.call('Browser.getVersion')['product']
    for method in ['Page.enable', 'Runtime.enable', 'Network.enable']:
        cdp.call(method)
    cdp.call('Emulation.setDeviceMetricsOverride', {'width': 1512, 'height': 1050, 'deviceScaleFactor': 1, 'mobile': False})

    def navigate(path, selector):
        start = time.monotonic()
        cdp.call('Page.navigate', {'url': URL + path})
        for _ in range(150):
            if cdp.js('location.pathname===' + json.dumps(urllib.parse.urlsplit(path).path) + ' && document.readyState==="complete" && !!document.querySelector(' + json.dumps(selector) + ')'):
                TIMINGS.append(round((time.monotonic() - start) * 1000, 1))
                return
            time.sleep(.05)
        raise RuntimeError('Expected browser page did not render: ' + path)

    def snapshot(name):
        cdp.js('document.fonts.ready.then(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(()=>resolve(true)))))')
        info = cdp.js("({background:getComputedStyle(document.body).backgroundColor,sidebar:document.querySelector('.sidebar')?getComputedStyle(document.querySelector('.sidebar')).backgroundColor:null,overflow:document.documentElement.scrollWidth>innerWidth})")
        data = cdp.call('Page.captureScreenshot', {'format': 'png', 'captureBeyondViewport': True})
        (OUT / (name + '.png')).write_bytes(base64.b64decode(data['data']))
        SCREENS.append({'file': name + '.png', **info})
        check('mint_' + name, info['background'] == 'rgb(241, 250, 244)' and (info['sidebar'] is None or info['sidebar'] == 'rgb(22, 75, 59)'), info)
        check('no_horizontal_overflow_' + name, not info['overflow'])

    navigate('/login', '#email')
    snapshot('01-login')
    check('login_inputs_have_accessible_labels', cdp.js("[...document.querySelectorAll('input:not([type=hidden])')].every(x=>x.labels.length>0)"))
    cdp.js('document.querySelector("#email").value=' + json.dumps(email) + ';document.querySelector("#password").value=' + json.dumps(password) + ';document.querySelector("form").requestSubmit();true')
    for _ in range(150):
        if cdp.js('location.pathname==="/dashboard" && !!document.querySelector(".metric-grid")'):
            break
        time.sleep(.05)
    check('browser_login', cdp.js('location.pathname==="/dashboard"'))
    snapshot('02-dashboard')
    for index, module in enumerate(['statements', 'bank', 'ar', 'ap', 'working-capital', 'sap', 'administration'], 3):
        navigate('/workspace/' + module, '.empty-state')
        snapshot(f'{index:02d}-' + module)
    navigate('/workspace/working-capital', '.module-tabs')
    expected = ['Ringkasan', 'Saldo Cut-off', 'Budget Mingguan', 'Rencana AR', 'Rencana AP', 'Forecast', 'Funding Holding', 'Budget vs Actual', 'Laporan']
    check('all_working_capital_tabs', cdp.js("[...document.querySelectorAll('.module-tabs a')].map(x=>x.innerText)") == expected)
    cdp.js('window.qaSentinel="retained";true')
    for label in expected:
        cdp.js('[...document.querySelectorAll("[data-tab-link]")].find(x=>x.innerText===' + json.dumps(label) + ').click();true')
        for _ in range(150):
            if cdp.js('document.querySelector(".module-tabs [aria-current]")?.innerText===' + json.dumps(label) + ' && !document.querySelector("main").hasAttribute("aria-busy")'):
                break
            time.sleep(.025)
        check('tab_' + label, cdp.js('document.querySelector("#empty-title").innerText===' + json.dumps(label + ' belum tersedia')))
    check('tab_navigation_without_page_reload', cdp.js('window.qaSentinel==="retained"'))
    cdp.call('Emulation.setDeviceMetricsOverride', {'width': 390, 'height': 844, 'deviceScaleFactor': 1, 'mobile': True})
    snapshot('10-working-capital-mobile')
    navigate('/dashboard', '.metric-grid')
    snapshot('11-dashboard-mobile')
    cdp.js("document.querySelector('form').requestSubmit();true")
    for _ in range(150):
        if cdp.js('location.pathname==="/login" && !!document.querySelector("#email")'):
            break
        time.sleep(.05)
    check('browser_logout', cdp.js('location.pathname==="/login"'))
    snapshot('12-login-mobile')
except Exception as failure:
    # Never include evaluated expressions, cookies, form bodies or secrets in errors.
    error = type(failure).__name__ + ': ' + str(failure)
finally:
    if cdp:
        check('no_browser_runtime_errors', not ERRORS, ERRORS)
        check('browser_requests_stay_local', all(u.startswith(URL + '/') for u in REQUESTS), sorted(set(REQUESTS)))
        try:
            cdp.call('Browser.close')
        except Exception:
            pass
    if browser:
        try:
            browser.wait(timeout=10)
        except subprocess.TimeoutExpired:
            browser.terminate()
            browser.wait(timeout=10)
    if server:
        server.terminate()
        server.wait(timeout=10)
        server_log.close()
    if created:
        evidence = php("$u=App\\Models\\User::where('email','" + email + "')->first(); echo json_encode(['actions'=>App\\Models\\AuthEvent::where('user_id',$u->id)->pluck('action')]);")
        check('authentication_audit_actions', all(a in evidence['actions'] for a in ['user.provisioned', 'login.succeeded', 'logout']), evidence)
        # Dedicated synthetic QA account only, never development schema or real user data.
        php("$u=App\\Models\\User::where('email','" + email + "')->first(); if($u){Illuminate\\Support\\Facades\\DB::table('auth_events')->where('user_id',$u->id)->delete(); Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id',$u->id)->delete();$u->delete();} echo json_encode(['qa_account_removed'=>true]);")
    summary = {s: sum(c['status'] == s for c in CHECKS) for s in ['PASS', 'FAIL']}
    result = {'scope': 'Laravel + isolated MySQL testing schema, synthetic QA identity only', 'checks': CHECKS, 'summary': summary, 'screenshots': SCREENS, 'browser_runtime_errors': ERRORS, 'run_error': error, 'navigation_sample_ms': TIMINGS, 'processes_stopped': bool((not browser or browser.poll() is not None) and (not server or server.poll() is not None)), 'qa_account_removed': created}
    (OUT / 'browser-results.json').write_text(json.dumps(result, ensure_ascii=False, indent=2), encoding='utf8')
    print(json.dumps({'summary': summary, 'screenshots': len(SCREENS), 'error': error, 'processes_stopped': result['processes_stopped']}, ensure_ascii=False))
    if error or summary['FAIL']:
        raise SystemExit(1)
