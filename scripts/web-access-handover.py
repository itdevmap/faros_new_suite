from pathlib import Path
import json
root=Path(__file__).resolve().parent.parent;out=root/'docs/evidence/web-access-recovery/2026-12-18';c=json.loads((out/'completion.json').read_text());assert c['authenticated']
text=f'''18December2026: user-reported FAROS access outage recovered. Database MySQL8/3307 READY, but8871HTTP login/up each8second0byte timeout. Confirmed nonresponsive web pair18052/23220 replaced during initial diagnosis; Windows retained listener under nonexistent4628. Temporary8872restored access. Existing dashboard/display/SAP workers cooperatively completed jobs and restarted via CLI with owned markers; stale8871listener disappeared. Shared/inherited process-family handle is supported by observed release, exact originating handle/trigger untraced. No forced worker kill, job deletion/retry, finance/source reset, approval, cache/session purge or manual SAP sync request.

Canonical http://127.0.0.1:8871/login READY17:27WIB on detached web25496. Three workers/supervisors healthy0failures/no stop markers; original Closing/SAP history backfill remains independent, not falsely completed. Secondary8872left during user handoff. Local launcher now validates FAROS HTTP200/form marker and starts hidden detached web on free port; healthy PID retained, occupied unresponsive port refused without automatic termination. Testing branch preserved.8mocked startup+15real HTTP+8native Chrome=31focused checks PASS; auth redirects preserved, no financial POST/businessUAT/SAP claim. Actual login screenshot reviewed. Initial harness path binding corrected.

Current41migrations Ran/no schema or ERD relation change. Owned START launcher hunk and7new operations/evidence helper files hashed in docs/evidence/web-access-recovery/2026-12-18/delivery-manifest.json with reverse-checked patch. Audit{c['audit_id']} authenticated, manifest{c['manifest_checksum']}. Guide docs/guides/WEB_ACCESS_RECOVERY.md; review/causal limits/rollback docs/reviews/WEB_ACCESS_RECOVERY_20261218.md. Preserve all other dirty Closing/KMK/Weekly work and user PTI deferral. Rollback only owned source deltas, retain existing financial/queue/audit state. This is authorized access maintenance, no new business phase or repeated implementation approval; local detached development server has no boot-service/SLA claim.
'''
marker=b'<!-- WEB_ACCESS_RECOVERY_20261218 -->'
for name in ['docs/CURRENT_PHASE.md','docs/DECISION_LOG.md','docs/HANDOVER_LOG.md']:
    p=root/name
    if marker not in p.read_bytes():
        with p.open('ab') as f:f.write(b'\n\n'+marker+b'\n'+text.encode('utf8')+b'<!-- /WEB_ACCESS_RECOVERY_20261218 -->\n')
p=root/'docs/reviews/WEB_ACCESS_RECOVERY_20261218.md'
if b'## Signed completion' not in p.read_bytes():
    with p.open('ab') as f:f.write(('\n## Signed completion\n\nEngineering audit '+c['audit_id']+' authenticated; manifest '+c['manifest_checksum']+'. Source ownership and checked reverse patch retained with evidence.\n').encode('utf8'))
print('Recovery handover appended without overwriting existing work.')
