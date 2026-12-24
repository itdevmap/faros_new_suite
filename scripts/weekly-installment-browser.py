"""Native Chrome on isolated Testing Blade. All financial requests mocked; no business UAT claim."""
import urllib.parse
import ast,base64,json,os,re,shutil,subprocess,tempfile,time,urllib.request,uuid
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/weekly-installment-master/2026-12-17'
tree=ast.parse((ROOT/'scripts/phase01-browser-check.py').read_text(encoding='utf8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,(ast.Import,ast.ImportFrom)) or isinstance(n,ast.ClassDef) and n.name=='CDP'],type_ignores=[]),'<cdp>','exec'),globals())
profile=Path(tempfile.mkdtemp(prefix='faros-loan-qa-'));checks=[]
browser=subprocess.Popen([str(Path(os.environ.get('PROGRAMFILES','C:/Program Files'))/'Google/Chrome/Application/chrome.exe'),'--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--remote-debugging-port=0','--user-data-dir='+str(profile),'about:blank'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
def check(name,value):
    checks.append({'name':name,'passed':bool(value)})
    if not value:raise RuntimeError(name)
def wait(expression):
    for _ in range(200):
        if c.js(expression):return
        time.sleep(.05)
    raise RuntimeError(expression)
def capture(name):
    (OUT/name).write_bytes(base64.b64decode(c.call('Page.captureScreenshot',{'format':'png','captureBeyondViewport':False})['data']))
try:
    for _ in range(100):
        try:port=(profile/'DevToolsActivePort').read_text().splitlines()[0];break
        except (OSError,IndexError):time.sleep(.1)
    pages=json.load(urllib.request.urlopen(f'http://127.0.0.1:{port}/json'))
    c=CDP(next(p['webSocketDebuggerUrl'] for p in pages if p['type']=='page'));c.call('Page.enable');c.call('Runtime.enable');c.call('Page.navigate',{'url':'http://127.0.0.1:8871/login'});time.sleep(.4)
    c.call('Emulation.setDeviceMetricsOverride',{'width':1672,'height':941,'deviceScaleFactor':1,'mobile':False})
    source=(OUT/'budget-testing.html').read_text(encoding='utf8');source=re.sub(r'<script\b(?![^>]*(?:data-weekly-state|data-budget-data))[^>]*>.*?</script>','',source,flags=re.S|re.I).replace('http://localhost/','http://127.0.0.1:8871/').replace('http://127.0.0.1:8872/','http://127.0.0.1:8871/')
    c.call('Page.setDocumentContent',{'frameId':c.call('Page.getFrameTree')['frameTree']['frame']['id'],'html':source});wait('[...document.querySelectorAll("link[rel=stylesheet]")].every(x=>!!x.sheet)')
    fixture=json.loads((OUT/'register-testing.json').read_text());ap={'id':str(uuid.uuid4()),'run_id':str(uuid.uuid4()),'doc_num':'QA-AP-LOAN','partner':'Synthetic vendor','outstanding':'1000.0000'}
    c.js('window.fixture='+json.dumps(fixture)+';window.qaAp='+json.dumps(ap)+';window.qaPosts=[];window.qaGets=[];window.qaReady=false;true')
    c.js('''window.fetch=async(url,options={})=>{url=String(url);let data;if(options.method==='POST'){const body=options.body instanceof FormData?Object.fromEntries(options.body):JSON.parse(options.body);qaPosts.push({url,body});if(url==='/capital/installments'){fixture.items[0].status='draft';fixture.items[0].version=1;data={id:fixture.items[0].id,version:1,revision:2,status:'draft'};}else if(url.endsWith('/submit')){fixture.items[0].status='submitted';fixture.items[0].version=2;data={id:fixture.items[0].id,version:2,status:'submitted'};}else if(url.includes('/capital/weekly/save/')){data={id:crypto.randomUUID(),version:1,revision:1,status:'draft',url:location.href};}else throw Error('Unmocked financial command');}else{qaGets.push(url);if(url.includes('/capital/installments/ap?'))data={items:[qaAp],page:1,last_page:1};else if(url.endsWith('/history'))data={versions:[{revision:1,status:'approved',as_of:'2026-12-10',amount:'220.2500',approved_at:'2026-12-17'}]};else if(url.startsWith('/capital/installments?'))data=structuredClone(fixture);else throw Error('Unmocked network request');}return new Response(JSON.stringify(data),{status:200,headers:{'Content-Type':'application/json'}});};(async()=>{const m=await import('/js/weekly-workspace.js?loan-qa=1');m.mountWeeklyWorkspace(document);window.qaReady=true;})()''')
    wait('qaReady');c.js('document.querySelector("[data-budget-company-row] [data-budget-open=receipt]").click();document.querySelector("[data-budget-edit]").click();true');wait('!document.querySelector("[data-budget-edit-panel]").hidden');check('native_right_editor_visible',c.js('!document.querySelector("[data-budget-drawer]").hidden'));check('six_tabs_retained',c.js('document.querySelectorAll(`nav[aria-label="Working Capital"] a`).length===6'))
    check('register_lazy_no_get_on_open',c.js('qaGets.length===0'))
    c.js('document.querySelector("[data-loan-load]").click();true');wait('document.querySelector("[data-loan-list]").textContent.includes("SYNTHETIC-LEASE-001")')
    check('full_remaining_amount_visible',c.js('document.querySelector("[data-loan-list]").textContent.includes("220,25")'))
    check('approved_source_selectable',c.js('[...document.querySelectorAll("[data-loan-list] button")].filter(b=>b.textContent==="Tambah ke Budget").length===2'))
    c.js('document.querySelector("[data-loan-register]").scrollIntoView();true');capture('installments-approved-1672-testing.png')
    c.js('document.querySelector("[data-loan-list] input[data-wc-amount]").value="50,1250";[...document.querySelectorAll("[data-loan-list] button")].find(b=>b.textContent==="Tambah ke Budget").click();true')
    wait('qaPosts.some(p=>p.url.includes("/capital/weekly/save/"))');payload=c.js('JSON.parse(qaPosts.findLast(p=>p.url.includes("/capital/weekly/save/")).body.plan_payload)')
    check('partial_amount_persisted',payload['expenses'][0]['amount']=='50.1250')
    check('frozen_schedule_identity_persisted',payload['expenses'][0]['schedule_snapshot_id']==fixture['items'][0]['snapshot_id'])
    check('installment_identity_persisted',payload['expenses'][0]['installment_id']==fixture['items'][0]['approved_installments'][0]['id'])
    c.js('[...document.querySelectorAll("[data-loan-list] button")].find(b=>b.textContent==="Tambah ke Budget").click();true');wait('document.querySelector("[data-loan-feedback]").textContent.includes("sudah dipilih")');check('duplicate_client_selection_refused',True)
    c.js('[...document.querySelectorAll("[data-weekly-expense-rows] button")].find(b=>b.textContent==="Edit").click();true');check('expense_edit_dialog_opens',c.js('document.querySelector("[data-weekly-expense-dialog]").open'))
    c.js('document.querySelector("[data-weekly-expense-form] [name=amount]").value="40";document.querySelector("[data-weekly-expense-form]").requestSubmit();true');time.sleep(1)
    payload=c.js('JSON.parse(qaPosts.findLast(p=>p.url.includes("/capital/weekly/save/")).body.plan_payload)');check('expense_edit_preserves_frozen_reference',payload['expenses'][0]['schedule_snapshot_id']==fixture['items'][0]['snapshot_id'] and payload['expenses'][0]['amount']=='40.0000')
    c.js('[...document.querySelectorAll("[data-loan-list] button")].find(b=>b.textContent==="Riwayat").click();true');wait('document.querySelector("[data-loan-history]").textContent.includes("approved")');check('version_history_loaded',True)
    c.js('document.querySelector("[data-loan-new]").click();true');check('new_master_form_opens',c.js('document.querySelector("[data-loan-editor]").open'))
    check('missing_components_and_due_date_are_not_zero_or_guessed',c.js('[...document.querySelectorAll("[data-loan-input-rows] tr input")].every(i=>i.value==="")'))
    c.js('''window.lf=document.querySelector('[data-loan-form]');for(const [key,value] of Object.entries({reference:'SYNTHETIC-NEW-LOAN',payee:'Synthetic lender',evidence_reference:'Testing schedule only',reason:'Testing remaining schedule'}))lf.elements[key].value=value;lf.elements.remaining_confirmed.checked=true;const row=document.querySelector('[data-loan-input-rows] tr');for(const [i,value] of ['First','2026-12-16','123,4567','1,2000','0,0001'].entries()){const input=row.querySelectorAll('input')[i];input.value=value;input.dispatchEvent(new Event('change',{bubbles:true}));}true''')
    check('exact_full_remaining_preview',c.js('document.querySelector("[data-loan-total]").textContent.includes("124,66")'))
    c.js('[...document.querySelectorAll("[data-loan-input-rows] button")].find(b=>b.textContent==="Pilih AP").click();true');wait('document.querySelector("[data-loan-ap-results]").textContent.includes("QA-AP-LOAN")');check('friendly_ap_picker_loaded',True)
    c.js('document.querySelector("[data-loan-ap-results] button").click();true');check('ap_document_label_selected',c.js('document.querySelector("[data-loan-input-rows]").textContent.includes("QA-AP-LOAN")'))
    c.js('document.querySelector("[data-loan-form]").scrollIntoView();true');capture('installments-form-1672-testing.png')
    c.js('document.querySelector("[data-loan-form]").requestSubmit();true');wait('qaPosts.some(p=>p.url==="/capital/installments")')
    saved=c.js('qaPosts.findLast(p=>p.url==="/capital/installments").body');check('full_remaining_schedule_saved',saved['installments'][0]['principal']=='123.4567' and saved['installments'][0]['interest']=='1.2000' and saved['installments'][0]['fees']=='0.0001')
    check('verified_ap_identity_sent',saved['installments'][0]['ap_id']==ap['id'] and saved['installments'][0]['ap_run_id']==ap['run_id'])
    wait('[...document.querySelectorAll("[data-loan-list] button")].some(b=>b.textContent==="Ajukan Review")');check('submit_only_for_draft',not c.js('[...document.querySelectorAll("[data-loan-list] button")].some(b=>b.textContent==="Approve Data Jadwal")'))
    c.js('[...document.querySelectorAll("[data-loan-list] button")].find(b=>b.textContent==="Ajukan Review").click();true');wait('document.querySelector("[data-loan-list]").textContent.includes("submitted")');check('review_submission_operational',True)
    check('reviewer_can_inspect_full_schedule_without_editing',c.js('document.querySelector("[data-loan-list] details").open&&document.querySelector("[data-loan-list] details table").textContent.includes("Pokok")&&document.querySelector("[data-loan-list] details table").querySelectorAll("tr").length===3'))
    check('submitted_has_no_submit_or_approve_for_maker',c.js('![...document.querySelectorAll("[data-loan-list] button")].some(b=>["Ajukan Review","Approve Data Jadwal"].includes(b.textContent))'))
    for width in [1672,768,390]:
        c.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':941,'deviceScaleFactor':1,'mobile':False});c.js('document.querySelector("[data-loan-register]").scrollIntoView();true');time.sleep(.2);check(str(width)+'_no_page_overflow',c.js('document.documentElement.scrollWidth<=innerWidth+1'));capture(f'installments-{width}-testing.png')
    check('only_mocked_financial_commands',all(urllib.parse.urlparse(p['url']).path.startswith('/capital/') for p in c.js('qaPosts')))
finally:
    (OUT/'browser.json').write_text(json.dumps({'provenance':'Native Testing Blade; mocked draft/master/transition POST and AP/list responses. Not business UAT or real SAP/finance commands.','checks':checks},indent=2),encoding='utf8')
    browser.terminate()
    try:browser.wait(timeout=10)
    except subprocess.TimeoutExpired:browser.kill()
    resolved=profile.resolve()
    if resolved.parent!=Path(tempfile.gettempdir()).resolve() or not resolved.name.startswith('faros-loan-qa-'):raise RuntimeError('Unexpected browser cleanup path')
    shutil.rmtree(resolved,ignore_errors=True)
print(json.dumps({'checks':len(checks),'passed':sum(c['passed'] for c in checks)}))
