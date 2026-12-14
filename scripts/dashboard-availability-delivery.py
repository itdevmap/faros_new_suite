from pathlib import Path
import json,hashlib,subprocess,xml.etree.ElementTree as ET
r=Path.cwd();e=r/'docs/evidence/bank-availability/2026-12-13';source=json.loads((e/'source-manifest.json').read_text());cases={}
for name in ['tests-delivery-final.xml', 'tests-native-contract.xml', 'tests-native-final.xml', 'tests-controller-final.xml', 'tests-regression-final.xml', 'tests-integrity-final.xml', 'tests-retention-delivery.xml', 'tests-retention-stable.xml', 'tests-component-midnight-final.xml', 'tests-current-regression.xml', 'tests-cold-final.xml','tests-component-swr-final.xml']:
 for c in ET.parse(e/name).iter('testcase'):
  cases[c.get('classname')+'.'+c.get('name')]={'assertions':int(c.get('assertions','0')),'passed':not any(c.find(k) is not None for k in ['failure','error','skipped']),'evidence':name}
assert cases and all(c['passed'] for c in cases.values())
for n,v in source['files'].items():assert hashlib.sha256((r/n).read_bytes()).hexdigest()==v['after_sha256'],n
browser=json.loads((e/'browser-checks.json').read_text());assert all(c['passed'] for c in browser['checks'])
visual=json.loads((e/'pmi/visual-checks.json').read_text());assert all(c['dashboard'] and c['noOverflow'] and c['kpiCount']==4 for c in visual['checks'])
whitespace=subprocess.run(['git','diff','--check','--',*source['files'].keys()],cwd=r,capture_output=True,text=True)
(e/'whitespace.txt').write_text(whitespace.stdout+whitespace.stderr,encoding='utf8');assert whitespace.returncode==0
node=[]
summary={**source,'tests':len(cases),'assertions':sum(c['assertions'] for c in cases.values()),'test_cases':cases,'browser_checks':len(browser['checks']),'visual_viewports':len(visual['checks']),'node':{'available':False,'reason':'Node CLI unavailable; native Chrome imported and exercised the edited ES module','checks':node},'all_passed':True,'scope':'Dashboard1 and directly related read indices, Bank GL display, managed read workers; no phase/schema/SAP-business-write change','non_audit_or_queue_writes':json.loads((e/'pmi/controller.json').read_text())['non_audit_or_queue_writes']}
(e/'delivery-manifest.json').write_text(json.dumps(summary,indent=2),encoding='utf8');print(json.dumps({k:summary[k] for k in ['tests','assertions','browser_checks','visual_viewports','reverse_patch_checked','non_audit_or_queue_writes']}))
