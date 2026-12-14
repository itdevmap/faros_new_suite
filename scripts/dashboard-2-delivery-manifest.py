from pathlib import Path
import hashlib,json
root=Path.cwd();out=root/'docs/evidence/dashboard-2/2026-12-13'
paths=[root/x['path'] for x in json.loads((out/'runtime-manifest.json').read_text())]
paths+=list((root/'docs/faros-v2/dashboard-2').glob('*.md'))
paths+=[root/'docs'/name for name in ['CURRENT_PHASE.md','DECISION_LOG.md','HANDOVER_LOG.md','guides/DASHBOARD_2_KONSOLIDASI_SALDO_BANK.md','architecture/DASHBOARD_2_BANK_CONSOLIDATION.md']]
paths+=list((root/'scripts').glob('dashboard-2-*'))
paths+=[p for p in out.iterdir() if p.is_file() and p.name not in ['delivery-manifest.json','completion.json']]
paths+=[root/'docs/ui-reference/verification/dashboard-2-actual.png',root/'docs/ui-reference/verification/dashboard-2-mobile-actual.png']
reference=root/'docs/ui-reference/FAROS_Dashboard_2_Reference.png'
manifest={'reference':{'path':str(reference.relative_to(root)).replace('\\','/'),'sha256':hashlib.sha256(reference.read_bytes()).hexdigest()},'files':[{'path':str(p.relative_to(root)).replace('\\','/'),'sha256':hashlib.sha256(p.read_bytes()).hexdigest()} for p in sorted(set(paths))],'scope':'Dashboard 2 owned files/hunks only; shared baseline dirty work retained; no financial source mutations or SAP writes'}
(out/'delivery-manifest.json').write_text(json.dumps(manifest,indent=2),encoding='utf8');print(json.dumps({'manifest_files':len(manifest['files'])}))
