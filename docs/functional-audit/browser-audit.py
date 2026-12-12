"""Run from FAROS repository root after the PHPUnit run. Uses guarded MySQL Testing."""
import ast
import base64
import json
import os
from pathlib import Path
import secrets
import shutil
import socket
import subprocess
import tempfile
import time
import urllib.parse
import urllib.request

ROOT = Path.cwd()
APP = ROOT / 'faros-app'
STABILIZATION = os.environ.get('FAROS_BROWSER_STABILIZATION') == '1'
OUT = ROOT / ('docs/stabilization' if STABILIZATION else 'docs/functional-audit')
if STABILIZATION:
    settings = dict(line.split('=', 1) for line in (APP / '.env.stabilization-e2e').read_text(encoding='utf-8').splitlines()
                    if line and not line.startswith('#') and '=' in line)
    expected = {'APP_ENV': 'testing', 'DB_HOST': '127.0.0.1', 'DB_PORT': '3306',
                'DB_DATABASE': 'faros_stabilization_e2e_testing', 'DB_USERNAME': 'faros_stabilization_e2e'}
    if any(settings.get(name) != value for name, value in expected.items()):
        raise RuntimeError('Stabilization browser requires the dedicated MySQL QA identity.')
    os.environ.update({**expected, 'DB_CONNECTION': 'mysql', 'DB_URL': '', 'DB_SOCKET': '',
                       'APP_KEY': settings['APP_KEY'], 'APP_PREVIOUS_KEYS': '', 'DB_PASSWORD': settings['DB_PASSWORD'],
                       'SESSION_COOKIE': 'faros_stabilization_qa_session', 'APP_DEBUG': 'false',
                       'FAROS_ACCOUNT_HASH_KEY': settings['APP_KEY']})
    (OUT / 'screenshots').mkdir(parents=True, exist_ok=True)
helper = ROOT / 'scripts/phase01-browser-check.py'
source = helper.read_text(encoding='utf-8')
line = next(n.lineno for n in ast.parse(source).body if isinstance(n, ast.Assign) and any(isinstance(t, ast.Name) and t.id == 'server' for t in n.targets))
library = {'__file__': str(helper)}
exec(compile('\n'.join(source.splitlines()[:line-1]), str(helper), 'exec'), library)
if STABILIZATION:
    library['PHP'] = os.environ.get('FAROS_BROWSER_PHP') or library['PHP']
CDP, php, PHP, CHROME = [library[k] for k in ('CDP', 'php', 'PHP', 'CHROME')]
GUARD = r"\App\Services\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());"
FOLLOWUP = bool(os.environ.get('FAROS_AUDIT_FOLLOWUP'))
DOCUMENT_FLOW = STABILIZATION and os.environ.get('FAROS_BROWSER_DOCUMENT_FLOW') == '1'
checks, pages, captures, servers = [], [], [], []
actor = chrome = profile = None
email = 'functional-' + secrets.token_hex(6) + '@example.invalid'
password = 'Qa1!' + secrets.token_hex(18)

def wait(check, limit=14):
    stop = time.monotonic() + limit
    while time.monotonic() < stop:
        try:
            result = check()
            if result:
                return result
        except (RuntimeError, OSError):
            pass
        time.sleep(.12)
    raise RuntimeError('Browser/HTTP wait expired.')

def start(port, flags):
    with socket.socket() as sock:
        if sock.connect_ex(('127.0.0.1', port)) == 0:
            raise RuntimeError('QA loopback port is occupied.')
    base = 'http://127.0.0.1:' + str(port)
    env = {**os.environ, **flags, 'APP_ENV':'testing', 'APP_URL':base, 'QUEUE_CONNECTION':'database'}
    p = subprocess.Popen([PHP, '-S', '127.0.0.1:' + str(port), '-t', '.', str(APP / 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], cwd=APP / 'public', env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=subprocess.CREATE_NO_WINDOW)
    servers.append(p)
    wait(lambda: urllib.request.urlopen(base + '/login', timeout=3).status == 200, 60 if STABILIZATION else 14)
    return base

try:
    modules = php(GUARD + "echo json_encode(array_map(fn($m)=>$m['tabs'],config('faros.modules')));")
    actor = php(GUARD + r"""
       echo json_encode(\Illuminate\Support\Facades\DB::transaction(function () {
           $catalog = app(\App\Services\SecurityCatalog::class);
           if (\App\Models\Role::whereIn('code', ['system_admin','finance_staff','finance_accounting_manager'])->count() !== 3) { $catalog->install(); }
           $member = \App\Models\User::create(['name' => 'Synthetic Functional QA', 'email' => '__EMAIL__', 'password' => '__PASS__']);
           $company = \App\Models\Company::create(['company_code' => 'AUDIT___CODE__', 'company_name' => 'Synthetic Functional QA', 'is_active' => true]);
           $roles = ['system_admin','finance_staff','finance_accounting_manager'];
           if (__STABILIZATION__) {
               $admin = \App\Models\Role::where('code', 'system_admin')->sole();
               $temporary = \App\Models\Role::create(['code' => 'stabilization___CODE__', 'label' => 'Synthetic QA configuration', 'is_active' => true]);
               $temporary->permissions()->attach($admin->permissions()->pluck('permissions.id'));
               $roles = [$temporary->code, 'finance_staff', 'finance_accounting_manager'];
           }
           $member->roles()->attach(\App\Models\Role::whereIn('code', $roles)->pluck('id'));
           \Illuminate\Support\Facades\DB::table('user_company_access')->insert(['user_id' => $member->id, 'company_id' => $company->id, 'can_view' => true, 'can_approve' => false]);
           $bank = \App\Models\Bank::create(['code' => 'AUD___CODE__', 'name' => 'Synthetic bank', 'is_active' => true]);
           $account = \App\Models\BankAccount::create(['company_id' => $company->id, 'bank_id' => $bank->id, 'bank_code' => $bank->code, 'environment' => 'Testing', 'account_number' => '00003201', 'account_hash' => hash('sha256', $bank->code), 'last_four' => '3201', 'currency_code' => 'IDR', 'is_active' => true]);
           $card = \App\Models\CreditCardAccount::create(['company_id' => $company->id, 'bank_id' => $bank->id, 'environment' => 'Testing', 'last_four' => '0073', 'name' => 'Synthetic card', 'currency_code' => 'IDR', 'is_active' => true]);
           app(\App\Services\AuditTrailService::class)->append('qa', 'qa.functional_setup', 'user', $member->id, $member->id, $company->id);
           return ['user'=>$member->id, 'company'=>$company->id, 'bank'=>$bank->id, 'bank_code'=>$bank->code, 'account'=>$account->id, 'card'=>$card->id, 'configuration_role'=>$temporary->id ?? null];
       }));
    """.replace('__EMAIL__',email).replace('__PASS__',password).replace('__CODE__',secrets.token_hex(5).upper())
       .replace('__STABILIZATION__', 'true' if STABILIZATION else 'false'))
    base = start(8896,{})
    external_profile = os.environ.get('FAROS_AUDIT_CHROME_PROFILE')
    profile = Path(external_profile) if external_profile else Path(tempfile.mkdtemp(prefix='faros-functional-audit-'))
    if not external_profile:
        chrome = subprocess.Popen([str(CHROME), '--headless=new','--disable-gpu','--no-first-run','--disable-background-networking','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=subprocess.CREATE_NO_WINDOW)
    wait((profile/'DevToolsActivePort').exists,45)
    port = (profile/'DevToolsActivePort').read_text().splitlines()[0]
    cdp = CDP(next(t['webSocketDebuggerUrl'] for t in json.load(urllib.request.urlopen('http://127.0.0.1:'+port+'/json')) if t['type']=='page'))
    for domain in ('Page','Runtime','Network'):
        cdp.call(domain+'.enable')
    chrome_version = cdp.call('Browser.getVersion')['product']

    def viewport(w,h):
        cdp.call('Emulation.setDeviceMetricsOverride',{'width':w,'height':h,'deviceScaleFactor':1,'mobile':w<600})

    def go(base, path, tag=None, tab=None):
        before = len(library['ERRORS'])
        cdp.js('window.__farosAuditOldPage = true')
        cdp.call('Page.navigate',{'url':base+path})
        wait(lambda: cdp.js('document.readyState === "complete" && !window.__farosAuditOldPage && location.href.startsWith('+json.dumps(base)+')'))
        data = cdp.js("""(() => {const entry=performance.getEntriesByType('navigation')[0]; return {
            status:entry?.responseStatus || null, path:location.pathname,
            active:[...document.querySelectorAll('main [aria-current="page"], main [aria-selected="true"]')].map(e=>e.textContent.trim()).slice(0,6),
            overflow:document.documentElement.scrollWidth > innerWidth+2,
            error_code:document.querySelector('[data-state-code]')?.dataset.stateCode || null
        }})()""")
        if tag:
            pages.append({'profile':tag,'page':path,'tab':tab,'unexpected_path':data['path']!=urllib.parse.urlsplit(path).path,
                          'js_errors':len(library['ERRORS'])-before, **data})
            if len(pages)%12 == 0:
                print('Browser pages checked',len(pages),flush=True)
        return data

    def check(label, ok):
        checks.append({'label':label,'pass':bool(ok)})
        print(label, 'PASS' if ok else 'FAIL',flush=True)

    def screenshot(name, viewport_label):
        cdp.js('document.fonts.ready.then(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))))')
        encoded = cdp.call('Page.captureScreenshot',{'format':'png'})['data']
        (OUT/'screenshots'/name).write_bytes(base64.b64decode(encoded))
        captures.append({'file':name,'viewport':viewport_label})

    viewport(1366,768)
    go(base,'/login')
    cdp.js("document.querySelector('#email').value="+json.dumps(email)+";document.querySelector('#password').value="+json.dumps(password)+";document.querySelector('form').requestSubmit();true")
    wait(lambda: cdp.js('location.pathname === "/dashboard" && !!document.querySelector("#premium-shell")'))
    check('Login native dan dashboard',True)
    if DOCUMENT_FLOW:
        uploads = {}
        data = {
            'bank_statement': (APP/'resources/fixtures/parsing/statement-valid.csv').read_text().replace('QA00001234','00003201'),
            'credit_card_statement': f'issuer,{actor["bank_code"]}\ncard_last_four,0073\ncurrency,IDR\nperiod_start,2026-11-01\nperiod_end,2026-11-02\nprevious_balance,0\nstatement_balance,10\ntransaction_date,posting_date,description,reference,type,amount,currency\n2026-11-01,2026-11-01,Synthetic browser purchase,REF1,purchase,10,IDR\n',
        }
        for kind, contents in data.items():
            with tempfile.NamedTemporaryFile(mode='w', suffix='.csv', encoding='utf-8', delete=False) as fixture:
                path = Path(fixture.name)
                fixture.write(contents)
            try:
                go(base, '/workspace/statements?tab=Upload+Manual&mode=operational', kind, 'Upload Manual')
                wait(lambda: cdp.js('document.querySelector("#premium-shell").dataset.ready === "true"'))
                cdp.js('''(() => {const form=document.querySelector('[data-statement-upload]');
                    form.elements.document_type.value='''+json.dumps(kind)+''';
                    form.elements.document_type.dispatchEvent(new Event('change',{bubbles:true}));
                    form.elements['''+json.dumps('card_id' if kind=='credit_card_statement' else 'bank_account_id')+'''].value='''+json.dumps(str(actor['card'] if kind=='credit_card_statement' else actor['account']))+''';})()''')
                node = cdp.call('DOM.getDocument')['root']['nodeId']
                field = cdp.call('DOM.querySelector', {'nodeId':node, 'selector':'#statement-upload-file'})['nodeId']
                cdp.call('DOM.setFileInputFiles', {'nodeId':field, 'files':[str(path)]})
                cdp.js('document.querySelector("[data-statement-upload]").requestSubmit()')
                wait(lambda: cdp.js('!!document.querySelector("[data-upload-feedback]").textContent.trim()'), 205)
                url = cdp.js('document.querySelector("[data-upload-feedback] a")?.href || null')
                check(kind+' mengunggah fixture melalui form native', bool(url and url.startswith(base+'/')))
                if url and url.startswith(base+'/'):
                    uploads[kind] = url[len(base):]
                else:
                    checks[-1]['feedback'] = cdp.js('document.querySelector("[data-upload-feedback]").textContent.trim().slice(0,220)')
            finally:
                path.unlink(missing_ok=True)
        result = subprocess.run([PHP,'artisan','faros:intake:work','--stop-when-empty'], cwd=APP,
                                env={**os.environ, 'QUEUE_CONNECTION':'database'},
                                creationflags=subprocess.CREATE_NO_WINDOW, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=240)
        check('Worker database menuntaskan antrean unggah browser', result.returncode==0)
        state = php(GUARD+r"""
            $ids=json_decode('__IDS__',true);
            $bank=\App\Models\StatementImport::where('bank_account_id',$ids['account'])->latest()->first();
            $parse=$bank ? \App\Models\StatementParseRun::where('statement_import_id',$bank->id)->latest()->first() : null;
            $card=\App\Models\CreditCardStatement::where('credit_card_account_id',$ids['card'])->latest()->first();
            echo json_encode(['bank'=>$bank?->scan_status,'parse'=>$parse?->status,'card'=>$card?->status,
                'bank_transactions'=>\App\Models\BankTransaction::where('company_id',$ids['company'])->count()]);
        """.replace('__IDS__',json.dumps(actor)))
        check('Bank clean dan parsing selesai tanpa publikasi otomatis bank transaction', state['bank']=='clean' and state['parse']=='completed' and state['bank_transactions']==0)
        checks[-1]['document_state'] = state
        if 'bank_statement' in uploads:
            go(base, uploads['bank_statement'], 'setelah worker','Riwayat')
            check('Status bersih tampil di layar bank', cdp.js('document.body.innerText.includes("Bersih")'))
        if 'credit_card_statement' in uploads:
            go(base, uploads['credit_card_statement'], 'setelah worker','Kartu Kredit')
            check('Detail kartu menampilkan baris hasil parsing worker', state['card']=='draft' and cdp.js('document.body.innerText.includes("Synthetic browser purchase")'))
            screenshot('upload-kartu-detail-1366.png','1366 × 768')
        raise SystemExit(0 if all(check['pass'] for check in checks) else 1)
    if FOLLOWUP:
        tabs = ('Rencana AR','Rencana AP')
        for tab in tabs:
            path = '/workspace/working-capital?'+urllib.parse.urlencode({'tab':tab,'mode':'operational','company':actor['company'],'bank_account_id':actor['account']})
            page = go(base, path, 'tanpa SAP', tab)
            if STABILIZATION:
                check(tab+' memberi petunjuk untuk rekening tanpa SAP', page['status']==200 and cdp.js(
                    'document.body.innerText.includes("Rekening belum terhubung ke sumber SAP.") && [...document.querySelectorAll("main a")].some(a => a.textContent.trim() === "Master Rekening Bank")'))
                check(tab+' menjaga label tab di dalam batas tautan', cdp.js('''[...document.querySelectorAll('.wcw>.ops-tabs a')].every(a=>{
                    const link=a.getBoundingClientRect(),label=a.querySelector('span').getBoundingClientRect();
                    return label.left>=link.left && label.right<=link.right;
                })'''))
                check(tab+' menahan perubahan ketika rekening belum dipetakan', cdp.js('![...document.querySelectorAll(".wcw button[type=submit]")].some(b=>!b.disabled && ["Simpan Draft","Ajukan Review"].includes(b.textContent.trim()))'))
                cdp.js('[...document.querySelectorAll("main .control-error")].find(p=>p.textContent.includes("Rekening belum terhubung ke sumber SAP."))?.scrollIntoView({block:"center"})')
                screenshot('working-capital-'+tab.lower().replace(' ', '-')+'-1366.png','1366 × 768')
            else:
                check(tab+' rekening tanpa SAP menghasilkan 404',page['status']==404)
        check('Report Center menolak akses tanpa izin kategori',go(base,'/reports','tanpa izin laporan')['status']==403)
        actor.update(php(GUARD+r"""
            $ids=json_decode('__IDS__',true);
            echo json_encode(\Illuminate\Support\Facades\DB::transaction(function () use ($ids) {
                $code='AUD_SRC_'.$ids['company'];
                $source=\App\Models\SapDataSource::create(['company_id'=>$ids['company'],'environment'=>'Testing','company_db'=>$code,'base_url'=>'https://audit.example.invalid/b1s/v2','credential_reference'=>$code,'is_active'=>true]);
                \App\Models\BankAccount::whereKey($ids['account'])->update(['sap_data_source_id'=>$source->id]);
                $role=\App\Models\Role::create(['code'=>'audit_reports_'.$ids['company'],'label'=>'Synthetic Audit Reports','is_active'=>true,'is_system'=>false]);
                $codes=array_map(fn($kind)=>'reports.'.$kind.'.view',array_keys(\App\Services\Reporting\ReportRegistry::KINDS));
                $role->permissions()->attach(\App\Models\Permission::whereIn('code',$codes)->pluck('id'));
                $role->users()->attach($ids['user']);
                app(\App\Services\AuditTrailService::class)->append('qa','qa.functional_source_and_report_access','user',$ids['user'],$ids['user'],$ids['company']);
                return ['source'=>$source->id,'role'=>$role->id];
            }));
        """.replace('__IDS__',json.dumps(actor))))
        for tab in tabs:
            path='/workspace/working-capital?'+urllib.parse.urlencode({'tab':tab,'mode':'operational','company':actor['company'],'bank_account_id':actor['account']})
            page=go(base,path,'SAP sintetis tanpa snapshot',tab)
            check(tab+' rekening terpetakan menampilkan empty state',page['status']==200 and cdp.js('document.body.innerText.includes("Analisis invoice terbaru belum tersedia")'))
        for kind in ('bank','ar','ap','working_capital','consolidated','audit_closing'):
            check('Report Center dengan grant '+kind,go(base,'/reports?kind='+kind,'izin laporan',kind)['status']==200)
        raise SystemExit(0)
    financial = {'statements','bank','ar','ap','working-capital'}
    for mode in ('preview','operational'):
        go(base,'/dashboard?mode='+mode, mode)
        for module,tabs in modules.items():
            if mode == 'operational' or module in financial:
                for tab in tabs:
                    args = {'tab':tab}
                    if module in financial:
                        args['mode']=mode
                    go(base,'/workspace/'+module+'?'+urllib.parse.urlencode(args),mode,tab)
        if mode == 'operational':
            for module in ('context','reports'):
                go(base,'/'+module,mode)
    view = '/workspace/statements?mode=operational&tab=Upload+Manual'
    go(base,view)
    wait(lambda: cdp.js('document.querySelector("#premium-shell").dataset.ready === "true"'))
    expected = modules['statements']
    check('Tujuh tab Dokumen Bank dalam urutan registry',cdp.js('[...document.querySelectorAll(".statements-workspace-tabs a")].map(e=>e.textContent.trim())') == expected)
    check('Form tunggal, selektor bank dan tautan master',cdp.js("""document.querySelectorAll('[data-statement-upload]').length===1 &&
        !document.querySelector('[data-upload-kind="bank_statement"]').hidden &&
        document.querySelector('[name=card_id]').disabled"""))
    cdp.js("""(() => {const type=document.querySelector('#statement-document-type');type.value='credit_card_statement';type.dispatchEvent(new Event('change',{bubbles:true}));})()""")
    check('Pergantian tipe menyembunyikan rekening dan mengaktifkan kartu', cdp.js('document.querySelector("[name=bank_account_id]").disabled && !document.querySelector("[name=card_id]").disabled'))
    screenshot('upload-kartu-operasional-1366.png','1366 × 768')
    viewport(390,844)
    wait(lambda: cdp.js('document.querySelector("#v3-sidebar").getBoundingClientRect().right <= 1'))
    cdp.js('document.querySelector(".statement-upload-panel").scrollIntoView({block:"center"})')
    check('Upload Manual mobile tanpa overflow halaman',cdp.js('document.documentElement.scrollWidth <= innerWidth+2'))
    screenshot('upload-kartu-operasional-390.png','390 × 844')
    viewport(1920,1080)
    go(base,'/workspace/master-data?tab=Bank&'+urllib.parse.urlencode({'q':'Synthetic bank'}))
    screenshot('master-bank-1920.png','1920 × 1080')
    if STABILIZATION:
        check('Pencarian bank memuat baris yang cocok', cdp.js('document.querySelector("main tbody").innerText.includes("Synthetic bank")'))
        go(base,'/workspace/master-data?tab=Bank&'+urllib.parse.urlencode({'q':'Synthetic bank','status':'inactive'}), 'bank filter','Bank')
        check('Filter status mengecualikan bank aktif',cdp.js('document.querySelector("main tbody").innerText.includes("Belum ada data yang sesuai.")'))
        cdp.js('history.back()')
        wait(lambda: cdp.js('document.readyState === "complete" && !new URLSearchParams(location.search).has("status")'))
        check('Kembali dari filter memulihkan hasil bank',cdp.js('document.querySelector("main tbody").innerText.includes("Synthetic bank")'))
    go(base,'/workspace/statements?mode=preview&tab=Upload+Manual')
    check('Simulasi memuat navigasi kartu dan tombol unggah terkunci',cdp.js('document.querySelectorAll(".statements-workspace-tabs a").length === 7 && document.querySelector("[data-statement-upload] button[type=submit]").disabled'))
    screenshot('upload-preview-1920.png','1920 × 1080')
    flagged=start(8897,{'FAROS_AR_WORKSPACE':'true','FAROS_AP_WORKSPACE':'true','FAROS_V2_MATCHING':'true','FAROS_V2_COMMAND_CENTER':'true','FAROS_V2_BATCH_ACTIONS':'true','FAROS_BANK_WORKBENCH':'true'})
    extra=php(GUARD+r"echo json_encode(['ar'=>\App\Services\Reconciliation\ArWorkspace::TABS,'ap'=>\App\Services\Reconciliation\ApWorkspace::TABS]);")
    extra['bank']=modules['bank']
    for module,tabs in extra.items():
        for tab in tabs:
            go(flagged,'/workspace/'+module+'?'+urllib.parse.urlencode({'mode':'operational','tab':tab}),'v2 flags',tab)
    go(flagged,'/dashboard?mode=operational','v2 flags')
    print('Pages checked:',len(pages),flush=True)
finally:
    for server in servers:
        server.terminate()
        server.wait(timeout=10)
    if chrome:
        chrome.terminate()
        chrome.wait(timeout=10)
    if chrome and profile and profile.resolve().parent == Path(tempfile.gettempdir()).resolve() and profile.name.startswith('faros-functional-audit-'):
        shutil.rmtree(profile, ignore_errors=True)
    retired = False
    if actor:
        retired = php(GUARD+r"""
        $ids=json_decode('__IDS__',true);
        \Illuminate\Support\Facades\DB::transaction(function()use($ids){
            \App\Models\CreditCardAccount::whereKey($ids['card'])->update(['is_active'=>false]);
            \App\Models\BankAccount::whereKey($ids['account'])->update(['is_active'=>false]);
            \App\Models\Bank::whereKey($ids['bank'])->update(['is_active'=>false]);
            \App\Models\Company::whereKey($ids['company'])->update(['is_active'=>false]);
            \App\Models\User::whereKey($ids['user'])->update(['is_active'=>false]);
            if (isset($ids['source'])) { \App\Models\SapDataSource::whereKey($ids['source'])->update(['is_active'=>false]); }
            if (isset($ids['role'])) { \App\Models\Role::whereKey($ids['role'])->update(['is_active'=>false]); }
            if (isset($ids['configuration_role'])) { \App\Models\Role::whereKey($ids['configuration_role'])->update(['is_active'=>false]); }
            \Illuminate\Support\Facades\DB::table('sessions')->where('user_id',$ids['user'])->delete();
            app(\App\Services\AuditTrailService::class)->append('qa','qa.functional_retired','user',$ids['user'],$ids['user'],$ids['company']);
        });
        echo json_encode(true);
        """.replace('__IDS__',json.dumps(actor)))
    evidence_name = ('browser-scope.json' if FOLLOWUP else 'browser-regression.json') if STABILIZATION else ('browser-followup.json' if FOLLOWUP else 'browser-results.json')
    if DOCUMENT_FLOW:
        evidence_name = 'browser-documents.json'
    (OUT/evidence_name).write_text(json.dumps({'browser':globals().get('chrome_version'),'pages':pages,'checks':checks,'screenshots':captures,'qa_retired':retired},ensure_ascii=False,indent=2),encoding='utf8')
