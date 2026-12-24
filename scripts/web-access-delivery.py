from pathlib import Path
import difflib,hashlib,json,subprocess
root=Path(__file__).resolve().parent.parent;out=root/'docs/evidence/web-access-recovery/2026-12-18'
files={};patch=''
for name in ['START_FAROS_APP.ps1','scripts/repair-faros-web.ps1','scripts/web-access-worker-reload.php','scripts/test-faros-web-startup.ps1','scripts/web-access-verification.py','scripts/web-access-delivery.py','scripts/web-access-completion.php','scripts/web-access-handover.py']:
    new=name!='START_FAROS_APP.ps1';before=b'' if new else (out/'preimages/START_FAROS_APP.ps1').read_bytes();after=(root/name).read_bytes()
    files[name]={'before_sha256':hashlib.sha256(before).hexdigest(),'after_sha256':hashlib.sha256(after).hexdigest()}
    patch+=''.join(difflib.unified_diff(before.decode('utf8-sig').replace('\r\n','\n').splitlines(True),after.decode('utf8-sig').replace('\r\n','\n').splitlines(True),fromfile='/dev/null' if new else 'a/'+name,tofile='b/'+name))
(out/'owned.patch').write_text(patch,encoding='utf8',newline='\n');subprocess.run(['git','apply','--reverse','--check',str(out/'owned.patch')],cwd=root,check=True)
startup=json.loads((out/'startup-tests.json').read_text(encoding='utf8-sig'));http=json.loads((out/'http-checks.json').read_text())['checks'];browser=json.loads((out/'browser-checks.json').read_text())['checks']
assert len(startup)==8 and len(http)==15 and len(browser)==8 and all(x['passed'] for x in startup+http+browser)
workers=json.loads((out/'worker-status.json').read_text());assert all(x['worker']['running'] and x['supervisor']['running'] and x['supervisor']['failures']==0 for x in workers['workers'].values())
manifest={'files':files,'startup_contracts':8,'actual_http_checks':15,'browser_checks':8,'total_checks':31,'migration_changes':0,'existing_migrations':41,'provenance':'Existing web listener outage, database READY; workers cooperatively drained/restarted with no forced kill or job deletion. Actual anonymous HTTP/Chrome and mocked startup boundaries. Financial source backfill remains independent.'}
(out/'delivery-manifest.json').write_text(json.dumps(manifest,indent=2),encoding='utf8');print(json.dumps({'owned_files':len(files),'checks':31,'manifest_checksum':hashlib.sha256((out/'delivery-manifest.json').read_bytes()).hexdigest()}))
