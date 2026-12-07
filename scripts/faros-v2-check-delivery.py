"""Verify final source hashes, document links and evidence without financial mutations."""
import hashlib, json, re
from datetime import datetime, timezone
from pathlib import Path
from urllib.parse import unquote

ROOT=Path(__file__).resolve().parent.parent
DOC=ROOT/'docs/faros-v2'
OUT=DOC/'evidence/phase-b'
files=[DOC/n for n in ['DELIVERY_V2.md','USER_GUIDE_V2.md','IMPLEMENTED_DATA_MODEL.md','WORKFLOW_STATE_CONTRACT.md','MONITORING_PROJECTION_CONTRACT.md','README.md']]+sorted(DOC.glob('[0-1][0-9]-*.md'))
missing=[]
for p in files:
    for target in re.findall(r'\[[^\]\n]*\]\(([^)\n]+)\)',p.read_text(encoding='utf-8-sig')):
        target=target.strip().strip('<>')
        if target.startswith(('http:','https:','#','mailto:')):continue
        path=unquote(target.split('#',1)[0])
        if path and not (p.parent/path).exists():missing.append({'from':str(p.relative_to(ROOT)),'target':target})
source=json.loads((OUT/'source-final.json').read_text())
different=[f['path'] for f in source['files'] if not (ROOT/f['path']).is_file() or hashlib.sha256((ROOT/f['path']).read_bytes()).hexdigest()!=f['sha256']]
summary=json.loads((OUT/'delivery-summary.json').read_text())
runtime=json.loads((OUT/'runtime-health.json').read_text(encoding='utf-8-sig'))
schema=json.loads((OUT/'schema-final.json').read_text(encoding='utf-8-sig'))
checks=[
    {'name':'owned_document_links_resolve','passed':not missing,'missing':missing},
    {'name':'source_manifest_matches_final_workspace','passed':not different,'different':different},
    {'name':'latest_unique_cases_no_failure','passed':summary['tests']['FAIL']==0,'results':summary['tests']},
    {'name':'all_thirty_topics_have_technical_evidence','passed':len(summary['topics'])==30 and all(t['technical_status'] in ['PASS','PASS_WITH_SKIPS'] for t in summary['topics'])},
    {'name':'local_workers_scanner_web_healthy','passed':runtime['web_up_status']==200 and runtime['intake']['worker']['running'] and runtime['intake']['scanner']['ready'] and runtime['reconciliation']['worker']['running']},
    {'name':'both_guarded_schemas_have_26_migrations_64_tables','passed':all(schema[e]['migrations']==26 and schema[e]['tables']==64 for e in ['local','testing'])},
]
result={'captured_at_utc':datetime.now(timezone.utc).isoformat(),'checks':checks,'scope':'Technical artifacts only; external SAP/business acceptance remains partial','earlier_checker_attempt':'artifact-check-attempt01.json used a literal percent-encoded filename; URL decoding fixed the checker, reference link unchanged','performance_targets':summary['performance_targets'],'sap_live_metadata':summary['sap_live_metadata']}
(OUT/'final-artifact-checks.json').write_text(json.dumps(result,indent=2)+'\n')
print(json.dumps({'passed':sum(c['passed'] for c in checks),'failed':sum(not c['passed'] for c in checks),'missing':missing,'different':different}))
raise SystemExit(1 if any(not c['passed'] for c in checks) else 0)
