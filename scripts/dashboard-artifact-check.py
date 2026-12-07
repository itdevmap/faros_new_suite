from pathlib import Path
import re,json,struct,urllib.request
out=Path('docs/evidence/dashboard-operational-verification/2026-11-18')
counts={}
# Sanitize both raw HTML and escaped PHPUnit diagnostic HTML, without printing matches.
for p in [*out.glob('*junit.xml'),*out.glob('regression*.txt')]:
 s=p.read_text(encoding='utf8')
 s,n=re.subn(r'(name=(?:\\?"|&quot;)(?:_token|csrf-token)(?:\\?"|&quot;)[^<>\r\n]*?(?:value|content)=(?:\\?"|&quot;))([A-Za-z0-9_+\-/=]{20,})',r'\1[REDACTED]',s)
 if n:p.write_text(s,encoding='utf8')
 counts[p.name]=n
links=[]
for p in [out/'index.html']:
 for link in re.findall(r'(?:src|href)="([^"]+)"',p.read_text(encoding='utf8')):
  if not link.startswith(('http','#')) and not (p.parent/link).exists():links.append(link)
images=[]
for p in [out/'before-operational-dashboard-1672.png',out/'synthetic-browser/02-operational-dashboard-1672.png',out/'actual-sap-sma-october-final-1672.png',out/'actual-faros-Testing-company-1-1672.png',out/'actual-faros-Production-company-1-1672.png']:
 width,height=struct.unpack('>II',p.read_bytes()[16:24]);images.append({'file':p.name,'width':width,'height':height})
health=urllib.request.urlopen('http://127.0.0.1:8871/login',timeout=10).status
result={'gallery_missing_links':links,'image_dimensions':images,'web8871_http':health,'artifact_redaction_checked':True}
(out/'artifact-validation.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
