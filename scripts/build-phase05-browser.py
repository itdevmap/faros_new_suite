"""Build scoped Phase05 QA from retained Phase04 CDP/process lifecycle; no production data."""
from pathlib import Path
p=Path(__file__).parent
if (p/'phase05-parsing-browser-check.py').exists():raise SystemExit('Historical generator retained; reviewed browser helper already exists and must not be overwritten')
s=(p/'phase04-intake-browser-check.py').read_text()
s=s.replace('phase-04/2026-11-17/browser','phase-05/2026-11-17/browser').replace('phase04-','phase05-').replace('QA4_','QA5_').replace('123456789012','QA00001234').replace("'Phase04/Intake'","'Phase05/Parsing'")
needle="    env = os.environ.copy()"
extra=r'''
    actors=[]
    for role in ['accounting_supervisor','finance_accounting_manager']:
        actor_email='phase05-'+secrets.token_hex(5)+'@example.invalid'
        php("$u=App\\Models\\User::create(['name'=>'QA independent reviewer','email'=>'"+actor_email+"','password'=>"+json.dumps(password)+"]);Illuminate\\Support\\Facades\\DB::table('user_roles')->insert(['user_id'=>$u->id,'role_id'=>App\\Models\\Role::where('code','"+role+"')->value('id')]);$admin=App\\Models\\User::where('email','"+email+"')->sole();app(App\\Services\\SecurityAdministration::class)->grantCompany($admin,$u->id,"+str(fixture['company_id'])+",true,"+('true' if role=='finance_accounting_manager' else 'false')+");app(App\\Services\\AuditTrailService::class)->append('qa','qa.identity_created','user',$u->id,after:['role_codes'=>['"+role+"']]);echo json_encode(true);")
        actors.append(actor_email)
'''
s=s.replace(needle,extra+'\n'+needle)
a=s.index("    stage='operational upload'")
b=s.index('except Exception as error:',a)
s=s[:a]+r'''
    stage='actual scanned PDF upload'
    cdp.call('Page.navigate',{'url':URL+'/workspace/statements?mode=operational&tab=Upload%20Manual'})
    wait('!!document.querySelector("[data-operations-v3][data-ready=true]")')
    value('[data-ops-upload] select[name=bank_account_id]',str(fixture['account_id']))
    node=cdp.call('DOM.getDocument')['root']['nodeId'];fileNode=cdp.call('DOM.querySelector',{'nodeId':node,'selector':'[data-ops-upload] input[type=file]'})['nodeId']
    cdp.call('DOM.setFileInputFiles',{'nodeId':fileNode,'files':[str(APP/'tests/Fixtures/bank-documents/parsing/statement-scan.pdf')]})
    click('[data-ops-upload] button[type=submit]')
    wait('!!document.querySelector("[data-upload-feedback] a") && !document.querySelector("[data-ops-upload] button").disabled')
    info=php("$i=App\\Models\\StatementImport::where('bank_account_id',"+str(fixture['account_id'])+")->sole();echo json_encode(['id'=>$i->id,'status'=>$i->status]);")
    check('actual_upload_quarantined',info['status']=='quarantined')
    # This binding exists only in this isolated QA CLI, checks exact known fixture bytes,
    # records its synthetic contract, and never changes runtime scanner configuration.
    stage='explicit isolated scanner contract fixture'
    php("if(!app()->environment('testing')||config('database.connections.mysql.database')!=='faros_phase01_testing')exit(1);$i=App\\Models\\StatementImport::findOrFail('"+info['id']+"');if($i->checksum!==hash_file('sha256',base_path('tests/Fixtures/bank-documents/parsing/statement-scan.pdf')))exit(2);app()->instance(App\\Services\\Intake\\MalwareScanner::class,new class extends App\\Services\\Intake\\MalwareScanner {public function scan(string $path):string{if(hash_file('sha256',$path)!==hash_file('sha256',base_path('tests/Fixtures/bank-documents/parsing/statement-scan.pdf')))throw new DomainException('QA_FIXTURE_MISMATCH');return 'clean';}});app(App\\Services\\AuditTrailService::class)->append('qa','qa.scanner_contract','statement_import',$i->id,$i->actor_id,$i->company_id,after:['reason_code'=>'SYNTHETIC_TEST_ONLY','checksum'=>$i->checksum]);app(App\\Services\\Intake\\StatementIntake::class)->scan($i->id);echo json_encode(true);")
    source_url=URL+'/workspace/statements?mode=operational&tab=PDF%20OCR%20Review&environment=Testing&import_id='+info['id']
    cdp.call('Page.navigate',{'url':source_url})
    wait('!!document.querySelector("[data-operations-v3][data-ready=true]") && document.querySelector("[data-private-pdf-image]")?.naturalWidth>0')
    snapshot('07-original-private-pdf')
    check('real_source_image',cdp.js('document.querySelector("[data-private-pdf-image]").naturalWidth>100'))
    cdp.js("document.querySelector('form[action$=\"/request\"]').requestSubmit();true")
    wait('document.body.innerText.includes("Parsing telah mengantre") && !!document.querySelector("[data-operations-v3][data-ready=true]")')
    snapshot('08-parser-queued')
    stage='native Windows OCR execution'
    parsed=php("$r=App\\Models\\StatementParseRun::where('statement_import_id','"+info['id']+"')->sole();app(App\\Services\\Parsing\\StatementParsing::class)->execute($r->id);$r->refresh();$s=App\\Models\\BankStatement::where('statement_parse_run_id',$r->id)->first();echo json_encode(['run_status'=>$r->status,'error_code'=>$r->error_code,'engine'=>$r->engine,'id'=>$s?->id,'rows'=>$s?count($s->normalized_rows):0]);")
    check('actual_native_ocr_completed',parsed['run_status']=='completed' and parsed['engine']=='windows_ocr' and parsed['rows']==2,parsed)
    if not parsed['id']:raise RuntimeError('Native OCR did not create statement')
    review_url=URL+'/workspace/statements?mode=operational&tab=Review%20%26%20Approval&environment=Testing&statement_id='+parsed['id']
    cdp.call('Page.navigate',{'url':review_url})
    wait('!!document.querySelector("[data-operations-v3][data-ready=true]") && document.querySelector("[data-private-pdf-image]")?.naturalWidth>0')
    check('synthetic_warning_present',cdp.js('document.body.innerText.includes("SKENARIO SINTETIS TESTING")'))
    check('confidence_not_invented',cdp.js('document.body.innerText.includes("Tidak tersedia · review independen wajib")'))
    snapshot('09-ocr-review-source-checks',True)
    stage='correction of actual OCR reference ambiguity'
    # Reading source image shows REF01; native OCR commonly reads REFOI. Correct transcription only.
    cdp.js("document.querySelector('form[action$=\"/correct\"]').closest('details').open=true;true")
    value('form[action$="/correct"] input[name="changes[0][reference]"]','REF01','input')
    cdp.js("document.querySelector('form[action$=\"/correct\"]').requestSubmit();true")
    wait('document.body.innerText.includes("Tindakan tersimpan") && !!document.querySelector("[data-operations-v3][data-ready=true]")')
    check('maker_cannot_review_or_approve',cdp.js("document.querySelector('form[action$=\"/review\"] button').disabled && document.querySelector('form[action$=\"/approve\"] button').disabled"))
    snapshot('10-correction-saved')
    cdp.js("document.querySelector('form[action$=\"/submit\"]').requestSubmit();true")
    wait('document.body.innerText.includes("Tindakan tersimpan") && !!document.querySelector("[data-operations-v3][data-ready=true]") && document.querySelector("form[action$=\"/submit\"] button").disabled')
    snapshot('11-submitted-independent-review')
    for actor_email,action,name in [(actors[0],'review','12-independent-review'),(actors[1],'approve','13-independent-approval')]:
        stage=action
        cdp.js("document.querySelector('form[action$=\"/logout\"]').requestSubmit();true")
        wait('location.pathname==="/login" && !!document.querySelector("#email")')
        value('#email',actor_email,'input');value('#password',password,'input');cdp.js("document.querySelector('form').requestSubmit();true")
        wait('location.pathname==="/dashboard"')
        cdp.call('Page.navigate',{'url':review_url})
        wait('!!document.querySelector("[data-operations-v3][data-ready=true]")')
        check(action+'_enabled_only_for_independent_actor',not cdp.js('document.querySelector('+json.dumps('form[action$="/'+action+'"] button')+').disabled'))
        snapshot(name+'-before')
        cdp.js('document.querySelector('+json.dumps('form[action$="/'+action+'"]')+').requestSubmit();true')
        wait('document.body.innerText.includes("Tindakan tersimpan") && !!document.querySelector("[data-operations-v3][data-ready=true]")')
        snapshot(name+'-saved')
    result=php("$s=App\\Models\\BankStatement::findOrFail('"+parsed['id']+"');echo json_encode(['status'=>$s->status,'snapshots'=>App\\Models\\ApprovedStatementSnapshot::where('bank_statement_id',$s->id)->count(),'transactions'=>App\\Models\\BankTransaction::where('bank_account_id',$s->bank_account_id)->count(),'corrections'=>App\\Models\\StatementCorrection::where('bank_statement_id',$s->id)->count(),'distinct_actors'=>count(array_unique([$s->maker_id,$s->reviewer_id,$s->approver_id]))]);")
    check('real_mysql_approval_snapshot',result=={'status':'approved','snapshots':1,'transactions':2,'corrections':1,'distinct_actors':3},result)
    for width,height in [(1440,900),(1024,900),(390,844)]:
        cdp.call('Emulation.setDeviceMetricsOverride',{'width':width,'height':height,'deviceScaleFactor':1,'mobile':False});snapshot('14-review-'+str(width),True)
    check('audit_valid',php("echo json_encode(app(App\\Services\\AuditTrailService::class)->verify());"))
''' + s[b:]
start=s.index("        check('no_remote_or_business_requests'")
end=s.index('\n',start)
s=s[:start]+"        check('no_external_requests', all(u.startswith(URL + '/') or u.startswith('blob:'+URL+'/') or u.startswith('chrome-extension:') or u.startswith('data:image/svg+xml;base64,') or u=='about:blank' for u in REQUESTS))"+s[end:]
s=s.replace('    if created:\n        cleaned = php(','''    if created:
        for actor_email in locals().get('actors',[]):
            php("$u=App\\\\Models\\\\User::where('email','"+actor_email+"')->sole();Illuminate\\\\Support\\\\Facades\\\\DB::table('user_company_access')->where('user_id',$u->id)->update(['can_view'=>false,'can_approve'=>false]);Illuminate\\\\Support\\\\Facades\\\\DB::table('user_roles')->where('user_id',$u->id)->delete();Illuminate\\\\Support\\\\Facades\\\\DB::table('sessions')->where('user_id',$u->id)->delete();$u->update(['is_active'=>false]);app(App\\\\Services\\\\AuditTrailService::class)->append('qa','qa.identity_retired','user',$u->id,$u->id,after:['is_active'=>false]);echo json_encode(true);")
        cleaned = php(''')
(p/'phase05-parsing-browser-check.py').write_text(s,encoding='utf8')
print('Created isolated Phase05 browser QA; explicit scanner contract only, no app bypass')
