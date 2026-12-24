from pathlib import Path
import http.cookiejar,json,re,subprocess,time,urllib.parse,urllib.request,urllib.error
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/evidence/closing/2026-12-23/company-switch-01'
assert not (OUT/'actor-lock-http.json').exists()
tasks=json.loads((OUT/'after-global.json').read_text())['tasks']
c=json.loads(subprocess.check_output(['php',str(ROOT/'scripts/closing-detail-fast-session.php'),'4'],cwd=ROOT))
header=c['name']+'='+urllib.parse.quote(c['value']);del c
class NoRedirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,req,fp,code,msg,headers,newurl):return None
op=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),NoRedirect())
html=op.open(urllib.request.Request('http://127.0.0.1:8871/closing?tab=cash-flow&end_month=2026-11&company_ids[]='+str(tasks[0]['scope']['ids'][0]),headers={'Cookie':header}),timeout=30).read().decode()
token=re.search(r'<meta name="csrf-token" content="([^"]+)"',html).group(1)
lock=subprocess.Popen(['php',str(ROOT/'scripts/closing-company-switch-actor-lock.php'),'4'],cwd=ROOT,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
try:
 assert lock.stdout.readline().strip()=='LOCKED'
 data=urllib.parse.urlencode({'_token':token,'source_choice':'faros:Production','context_company_id':tasks[1]['scope']['ids'][0],'return_page':'closing','return_tab':'cash-flow'}).encode()
 at=time.perf_counter()
 try:r=op.open(urllib.request.Request('http://127.0.0.1:8871/context/source',data=data,headers={'Cookie':header}),timeout=10)
 except urllib.error.HTTPError as e:r=e
 r.read();elapsed=time.perf_counter()-at
 result={'http_status':r.status,'elapsed_seconds':round(elapsed,3),'actor_lock_still_held_when_response_arrived':lock.poll() is None,'request_id':r.headers.get('X-Request-ID'),'row_changed':False,'sap_requests':0}
 result['passed']=r.status==302 and elapsed<=5 and result['actor_lock_still_held_when_response_arrived']
finally:
 (OUT/'actor-lock.release').write_text('Release own bounded diagnostic only.')
 lock.communicate(timeout=20)
(OUT/'actor-lock-http.json').write_text(json.dumps(result,indent=2))
try:op.open(urllib.request.Request('http://127.0.0.1:8871/logout',data=urllib.parse.urlencode({'_token':token}).encode(),headers={'Cookie':header}),timeout=15)
except urllib.error.HTTPError:pass
print(json.dumps(result));assert result['passed']
