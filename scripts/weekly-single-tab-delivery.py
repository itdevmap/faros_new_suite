from pathlib import Path
import hashlib,json,difflib,subprocess,xml.etree.ElementTree as ET,re
root=Path(__file__).resolve().parent.parent;out=root/'docs/evidence/weekly-single-tab/2026-12-15'
names=['faros-app/config/faros.php','faros-app/app/Http/Controllers/WorkspaceController.php','faros-app/app/Http/Controllers/WeeklyWorkspaceController.php','faros-app/resources/views/workspace/pages/weekly-workspace.blade.php','faros-app/resources/views/workspace/pages/weekly/editor.blade.php','faros-app/resources/views/workspace/pages/weekly/invoices.blade.php','faros-app/resources/views/workspace/pages/weekly/forecast.blade.php','faros-app/tests/Feature/WeeklySingleTabTest.php']
files={};patch=''
for name in names:
    new=name.endswith('WeeklySingleTabTest.php')
    before=b'' if new else (out/'preimages'/name.replace('/','__')).read_bytes()
    after=(root/name).read_bytes()
    files[name]={'before_sha256':hashlib.sha256(before).hexdigest(),'after_sha256':hashlib.sha256(after).hexdigest()}
    patch+=''.join(difflib.unified_diff(before.decode('utf8').replace('\r\n','\n').splitlines(True),after.decode('utf8').replace('\r\n','\n').splitlines(True),fromfile='/dev/null' if new else 'a/'+name,tofile='b/'+name))
(out/'owned.patch').write_text(patch,encoding='utf8',newline='\n')
subprocess.run(['git','apply','--reverse','--check',str(out/'owned.patch')],cwd=root,check=True)
tests=[]
for name in ['focused-ui-final.xml','preview.xml']:
    r=ET.parse(out/name).getroot();assert not r.findall('.//failure') and not r.findall('.//error');tests+=r.findall('.//testcase')
assert len(tests)==13
browser=json.loads((out/'browser.json').read_text());assert len(browser['checks'])==41 and all(x['passed'] for x in browser['checks'])
manifest={'files':files,'tests':len(tests),'assertions':sum(int(x.attrib.get('assertions',0)) for x in tests),'browser_checks':41,'migration_changes':0,'existing_migrations':38,'provenance':'Changed UI/controller tests isolate catalog/balance/save boundaries in exact guarded Testing DB; existing preview/security suite and native Chrome with mocked draft posts. Original full financial fixture suite interrupted, not counted. No live SAP or business UAT claim.'}
(out/'delivery-manifest.json').write_text(json.dumps(manifest,indent=2),encoding='utf8')
for p in list(out.glob('*.txt'))+list(out.glob('*.xml'))+list(out.glob('*.html')):
    data=p.read_bytes();s=data.decode('utf16') if data.startswith((b'\xff\xfe',b'\xfe\xff')) else data.decode('utf8')
    s=re.sub(r'((?:name="csrf-token" content|name="(?:_token|_source_revision)"[^\n]*?value)=")[^"]+',r'\1REDACTED',s)
    s=re.sub(r'((?:data-source-revision|data-csrf-token)=")[^"]+',r'\1REDACTED',s)
    p.write_text(s,encoding='utf8')
print(json.dumps({'owned_files':len(files),'tests':manifest['tests'],'assertions':manifest['assertions'],'browser_checks':41,'manifest_checksum':hashlib.sha256((out/'delivery-manifest.json').read_bytes()).hexdigest()}))
