from pathlib import Path
import hashlib, json, difflib, subprocess, xml.etree.ElementTree as ET, re
root=Path(__file__).resolve().parent.parent
out=root/'docs/evidence/statement-upload-accounts/2026-12-14'
files={
'faros-app/app/Http/Controllers/IntakeController.php':'IntakeController.php',
'faros-app/resources/views/workspace/pages/statements.blade.php':'statements.blade.php',
'faros-app/resources/views/workspace/operations/statements.blade.php':None,
'faros-app/resources/views/workspace/operations/upload-bank-account.blade.php':None,
'faros-app/tests/Feature/MultiBankAccountAuditTest.php':'MultiBankAccountAuditTest.php',
'faros-app/tests/Feature/StatementUploadAccountsTest.php':None,
}
# Both original views share a basename; their independent git HEAD contents were
# clean at scope capture and therefore supply the unambiguous original preimage.
manifest={}; patch=''
for name,backup in files.items():
    after=(root/name).read_bytes()
    new=name.endswith(('upload-bank-account.blade.php','StatementUploadAccountsTest.php'))
    if new:before=b''
    elif name.endswith('/statements.blade.php'):before=subprocess.check_output(['git','show','HEAD:'+name],cwd=root)
    else:before=(out/'preimages'/backup).read_bytes()
    safe=name.replace('/','__')
    (out/'preimages'/safe).write_bytes(before)
    manifest[name]={'before_sha256':hashlib.sha256(before).hexdigest(),'after_sha256':hashlib.sha256(after).hexdigest()}
    patch+=''.join(difflib.unified_diff(before.decode('utf8').replace('\r\n','\n').splitlines(True),after.decode('utf8').replace('\r\n','\n').splitlines(True),fromfile='/dev/null' if new else 'a/'+name,tofile='b/'+name))
(out/'owned.patch').write_text(patch,encoding='utf8',newline='\n')
subprocess.run(['git','apply','--reverse','--check',str(out/'owned.patch')],cwd=root,check=True)
r=ET.parse(out/'focused-final.xml').getroot()
tests=r.findall('.//testcase');assert len(tests)==21 and not r.findall('.//failure') and not r.findall('.//error')
browser=json.loads((out/'browser-checks.json').read_text());assert len(browser['checks'])==32 and all(x['passed'] for x in browser['checks'])
actual=json.loads((out/'actual-renders.json').read_text());assert actual['non_audit_writes_blocked'] and all(x['audit_authenticated'] for x in actual['renders'])
assert [(x['source_id'],x['visible_accounts'],x['reason']) for x in actual['renders']]==[(4,0,'company_access_missing'),(3,5,'ready'),(2,4,'ready')]
for p in list(out.glob('*.txt'))+list(out.glob('*.xml')):
    data=p.read_bytes();text=data.decode('utf16') if data.startswith((b'\xff\xfe',b'\xfe\xff')) else data.decode('utf8')
    text=re.sub(r'((?:name="csrf-token" content|name="_token"[^\n]*?value)=")[^"]+',r'\1REDACTED',text)
    p.write_text(text,encoding='utf8')
current=json.loads((out/'actual-renders-current.json').read_text());assert current['renders'][0]['visible_accounts']==4 and current['renders'][0]['reason']=='ready'
current_browser=json.loads((out/'browser-checks-current.json').read_text());assert len(current_browser['checks'])==12 and all(x['passed'] for x in current_browser['checks'])
delivery={'files':manifest,'tests':21,'assertions':sum(int(t.attrib.get('assertions',0)) for t in tests),'browser_checks':44,'schema_changes':0,'migrations_existing':38,'provenance':'Initial MAP Production company access missing; independent administrator1 subsequently granted MAP access at17:45:27WIB, signed event retained. Actual current MAP selector has4active options. This maintenance changes presentation/audit only and did not grant access. Actual selector renders omit document-history proof via unmatched search. Not business UAT.'}
(out/'delivery-manifest.json').write_text(json.dumps(delivery,indent=2),encoding='utf8')
print(json.dumps({'owned_files':len(files),'tests':21,'assertions':delivery['assertions'],'browser_checks':44,'manifest_checksum':hashlib.sha256((out/'delivery-manifest.json').read_bytes()).hexdigest()}))
