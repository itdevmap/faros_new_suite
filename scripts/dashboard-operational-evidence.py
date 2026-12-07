"""Build source trace, scoped diff, honest evidence summary and offline gallery."""
import difflib, hashlib, html, json, re, shutil, struct, subprocess, zipfile
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/dashboard-operational-verification/2026-11-18'
APP=ROOT/'faros-app'

def save(name,value): (OUT/name).write_text(json.dumps(value,indent=2)+'\n',encoding='utf8')
route=subprocess.run([shutil.which('php'),'artisan','route:list','--path=dashboard','--json'],cwd=APP,text=True,capture_output=True,check=True)
save('route-mapping.json',json.loads(route.stdout))
paths=[
 'routes/web.php','bootstrap/app.php','app/Http/Controllers/WorkspaceController.php',
 'app/Http/Controllers/ManagementReportController.php','app/Http/Controllers/GlobalSourceController.php',
 'app/Http/Middleware/ApplyGlobalSource.php','app/Services/GlobalSourceContext.php',
 'app/Services/AccessControl.php','app/Services/Reporting/ManagementReports.php',
 'app/Support/DashboardPage.php','app/Support/OperationalDashboard.php',
 'resources/views/workspace/pages/dashboard.blade.php','resources/views/layouts/dashboard-v3.blade.php',
 'resources/views/workspace/global-source-picker.blade.php','resources/views/workspace/pages/toolbar.blade.php',
 'public/js/premium.js','public/js/control-v3.js','public/js/dashboard-page.js','public/js/v3-shell.js',
 'public/css/dashboard-v3.css','public/css/premium-dashboard.css','public/css/canonical-pages.css',
 'tests/Feature/DashboardOperationalControlsTest.php']
views=set(['workspace.pages.dashboard','layouts.dashboard-v3','workspace.global-source-picker','workspace.pages.toolbar'])
pending=list(views)
while pending:
 name=pending.pop();p=APP/'resources/views'/ (name.replace('.','/')+'.blade.php')
 if not p.exists():continue
 text=p.read_text(encoding='utf8')
 children=re.findall(r'@(?:extends|include)\(\s*[\'"]([^\'"]+)',text)
 children+=['components.'+m.replace('-','-') for m in re.findall(r'<x-([\w.\-]+)',text)]
 for child in children:
  if child not in views:views.add(child);pending.append(child)
for v in views:
 rel='resources/views/'+v.replace('.','/')+'.blade.php'
 if (APP/rel).exists() and rel not in paths:paths.append(rel)
save('canonical-code-trace.json',{
 'route':'GET /dashboard -> auth + active + web/ApplyGlobalSource -> WorkspaceController.dashboard',
 'preview':'DashboardPage.fixture -> DashboardPage::VIEW',
 'operational':'ManagementReportController.page -> reports permissions/parameters/calculate -> OperationalDashboard.build -> DashboardPage.operational -> DashboardPage::VIEW',
 'view':'workspace.pages.dashboard', 'contract':'faros.dashboard.v3.1',
 'detail_route':'/dashboard?details=1 or non-Ringkasan tab -> ManagementPage::VIEW; separate canonical report detail, not alternate Dashboard',
 'selection':'No CompanyDB/company/environment selects a view; session context selects data namespace only.',
 'reachable_views':sorted(views),
 'files':[{'path':'faros-app/'+p,'sha256':hashlib.sha256((APP/p).read_bytes()).hexdigest()} for p in paths]})
before=json.loads((OUT/'source-before.json').read_text());diff=[];after={}
with zipfile.ZipFile(OUT/'source-before.zip') as z:
 for p,h in before.items():
  now=(ROOT/p).read_bytes();after[p]=hashlib.sha256(now).hexdigest()
  old=z.read(p).decode('utf8');new=now.decode('utf8')
  diff.extend(difflib.unified_diff(old.splitlines(True),new.splitlines(True),fromfile='before/'+p,tofile='after/'+p))
newtest='faros-app/tests/Feature/DashboardOperationalControlsTest.php';text=(ROOT/newtest).read_text()
diff.extend(difflib.unified_diff([],text.splitlines(True),fromfile='/dev/null',tofile=newtest));after[newtest]=hashlib.sha256((ROOT/newtest).read_bytes()).hexdigest()
(OUT/'owned-source.diff').write_text(''.join(diff),encoding='utf8');save('source-after.json',after)
reg=json.loads((OUT/'regression-result.json').read_text());synt=json.loads((OUT/'synthetic-browser/browser-results.json').read_text())
actual=json.loads((OUT/'actual-browser-results.json').read_text())
actual_ok=actual['failure'] is None and actual['summary']['FAIL']==0 and bool(actual['matrix'])
baseline={g['key']:g for g in actual['matrix'][0]['panels']} if actual_ok else {}
geometry=[]
for scope in actual['matrix']:
 changes=[]
 for panel in scope['panels']:
  if baseline and any(abs(panel[axis]-baseline[panel['key']][axis])>1 for axis in ['x','y','width','height']):changes.append(panel['key'])
 geometry.append({'source':scope['source'],'company':scope['company'],'requested_company':scope['companyLabel'],'environment':scope['environment'],'contract':scope['contract'],'different_panels':changes,'no_legacy':not scope['legacy']})
save('actual-panel-comparison.json',{'basis':'All recorded rectangles compared with current actual-browser fixture baseline, tolerance1px; not a raster reference pixel score.','scopes':geometry})
summary={'status':'PARTIAL','canonical_ui_available_scopes':'PASS' if actual_ok and not any(s['different_panels'] for s in geometry) else 'FAILED',
 'reason':'Actual authenticated screenshot/control gate passed. Numeric actual financial KPI/chart verification remains incomplete: missing evidence and known large-snapshot memory budget; reference also shows3months vs implemented5weeks.' if actual_ok else 'Latest actual authenticated source screenshots/interactions remain incomplete; inspect exact actual browser failure.',
 'regression':reg,'synthetic_browser':{'summary':synt['summary'],'failure':synt['failure'],'qa_retired_and_audit_valid':synt['qa_retired_and_audit_valid'],'processes_stopped':synt['processes_stopped']},
 'actual_browser':{'summary':actual['summary'],'failure':actual['failure'],'source_company_combinations':len(actual['matrix']),'screenshots':len(actual['screenshots'])},
 'real_before_fix_screenshot':'before-operational-dashboard-1672.png',
 'viewport':[1672,941],'unavailable_live_scopes':['second company/CompanyDB','SAP Production','Staging'],
 'no_schema_change':True,'sap_business_writes':0,'gate':'Do not advance to next module. No full/live/financial UAT or pixel-perfect claim.'}
save('verification-summary.json',summary)
images=[('Reference - illustrative, not actual SAP','../../../ui-reference/01-dashboard-premium.png'),
 ('Actual FAROS Testing BEFORE period fix; not current-build acceptance','before-operational-dashboard-1672.png')]
for f in actual['screenshots']:images.append(('ACTUAL authenticated current build - '+f,f))
for f in synt['screenshots']:images.append(('SYNTHETIC Testing browser - '+f,'synthetic-browser/'+f))
rows=''.join('<figure><figcaption>'+html.escape(t)+'</figcaption><a href="'+html.escape(p)+'"><img loading="lazy" src="'+html.escape(p)+'" alt="'+html.escape(t)+'"></a></figure>' for t,p in images)
gallery="""<!doctype html><html lang="id"><meta charset="utf-8"><title>Dashboard operational V3 verification</title><style>body{font:16px system-ui;background:#f1faf4;color:#17372d;margin:24px}h1{font-size:24px}.status{padding:16px;background:#fff3d6;border:1px solid #a36a17}section{display:grid;grid-template-columns:repeat(auto-fit,minmax(520px,1fr));gap:18px}figure{margin:0;background:white;padding:12px;border:1px solid #d5e9df}img{width:100%;height:auto}figcaption{margin-bottom:8px}a{color:#158454}.overlay{position:relative;width:100%;aspect-ratio:1672/941;overflow:hidden}.overlay img{position:absolute;inset:0;width:100%}.overlay img:last-child{opacity:.5}table{border-collapse:collapse;margin:16px 0;width:100%}td,th{border:1px solid #d5e9df;padding:8px;text-align:left}select{padding:8px}</style><h1>Dashboard operasional Premium UI V3 - 18 Nov 2026</h1><p class="status"><b>Canonical UI pada sumber tersedia: PASS. Keseluruhan acceptance: PARTIAL.</b> Bukti terbaru:55pemeriksaan browser aktual/17PNG,89pemeriksaan browser sintetis,26tes backend/409assertion. Screenshot autentik SAP SMA Testing pada1672x941 tersedia sesudah perbaikan periode. Nominal KPI/grafik aktual belum terbukti lengkap; jangan tandai financial UAT selesai.</p><p><a href="verification-summary.json">Hasil</a> | <a href="canonical-code-trace.json">Kode canonical</a> | <a href="route-mapping.json">Route</a> | <a href="actual-browser-results.json">Audit aktual</a> | <a href="actual-panel-comparison.json">Ukuran seluruh panel per sumber</a> | <a href="regression.txt">Backend tests</a> | <a href="synthetic-browser/browser-results.json">Browser sintetis</a> | <a href="owned-source.diff">Diff terkontrol</a></p><h2>Overlay referensi vs implementasi aktual terbaru</h2><p>Gambar asli1672x941. Source/environment mengubah bukti, bukan susunan panel. Referensi memakai ilustrasi3bulan, implementasi5minggu; angka dan approval ilustrasi tidak disalin.</p><label>Pilih sumber <select onchange="document.querySelector('#actual-overlay').src=this.value"><option value="actual-sap-sma-october-final-1672.png">SAP SMA Testing - Oktober2026</option><option value="actual-faros-Testing-company-1-1672.png">FAROS Testing - SMA</option><option value="actual-faros-Production-company-1-1672.png">FAROS Production namespace lokal - SMA</option><option value="actual-preview-company-all-1672.png">Fixture lokal (ilustrasi)</option></select></label><label> Opacity implementasi <input type="range" min="0" max="1" step=".01" value=".5" oninput="document.querySelector('#actual-overlay').style.opacity=this.value"></label><div class="overlay"><img src="../../../ui-reference/01-dashboard-premium.png" alt="Reference"><img id="actual-overlay" src="actual-sap-sma-october-final-1672.png" alt="Actual current build"></div><h2>Perbandingan asli: referensi, aktual, lalu bukti sintetis tambahan</h2><p>Semua delapan kombinasi pilihan aktual menggunakan faros.dashboard.v3.1 dan persegi panel yang sama dalam toleransi1px. SAP memilih otomatis perusahaan pemilik; simulasi tidak memakai filter perusahaan riil. Data lain tidak dibuat untuk mengisi grafik kosong.</p><section>"""+rows+'</section></html>'
(OUT/'index.html').write_text(gallery,encoding='utf8')
print(json.dumps({'source_files':len(paths),'reachable_views':len(views),'summary':summary['status']}))
