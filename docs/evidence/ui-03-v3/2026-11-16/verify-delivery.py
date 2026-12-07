"""Read-only delivery audit, apart from its own evidence JSON. Never prints secret values."""
from pathlib import Path
import hashlib
import json
import re
import struct
import xml.etree.ElementTree as ET

OUT = Path(__file__).resolve().parent
ROOT = OUT.parents[3]
before = json.loads((OUT / 'inventory-before.json').read_text(encoding='utf8'))
session = json.loads((OUT / 'session.json').read_text(encoding='utf8'))
after = {}
for p in ROOT.rglob('*'):
    if not p.is_file():
        continue
    r = p.relative_to(ROOT)
    if any(x in r.parts for x in ['vendor', 'node_modules', '__pycache__', '.phpunit.cache', 'storage']) or OUT in p.parents:
        continue
    if p.name.startswith('.env') and p.name not in ['.env.example', '.env.testing.example']:
        continue
    if 'bootstrap/cache' in r.as_posix() and p.name != '.gitignore':
        continue
    if p.name == '.phpunit.result.cache':
        continue
    after[r.as_posix()] = hashlib.sha256(p.read_bytes()).hexdigest()

changed = [p for p in before if p in after and before[p] != after[p]]
added = [p for p in after if p not in before]
removed = [p for p in before if p not in after]
allowed_new = ['docs/ui/UI_03_V3_PLAN.md', 'docs/ui/UI_03_BANK.md', 'docs/ui/UI_03_VISUAL_COMPARISON.md', 'faros-app/public/css/bank-v3.css', 'faros-app/public/js/bank-v3.js', 'faros-app/tests/Feature/BankV3Test.php', 'scripts/ui03-v3-browser-check.py']
checks = []


def check(name, passed, detail=None):
    checks.append({'name': name, 'status': 'PASS' if passed else 'FAIL', 'detail': detail})


check('only_owned_existing_files_changed', set(changed) <= set(session['owned_existing']), changed)
check('only_scoped_new_sources', set(added) == set(allowed_new), added)
check('no_source_files_removed', not removed, removed)
migrations = [p for p in before if p.startswith('faros-app/database/migrations/')]
check('all_five_actual_migrations_unchanged', len(migrations) == 5 and all(after.get(p) == before[p] for p in migrations))
check('all_old_evidence_and_references_unchanged', all(after.get(p) == h for p, h in before.items() if p.startswith(('docs/evidence/', 'docs/ui-reference/', 'assets/ui/'))))
protected_pages = ['faros-app/resources/views/workspace/premium/dashboard.blade.php', 'faros-app/resources/views/workspace/premium/statements.blade.php', 'faros-app/resources/views/workspace/premium/statements-workspace.blade.php', 'faros-app/public/css/dashboard-v3.css', 'faros-app/public/css/statements-v3.css', 'faros-app/public/js/dashboard-v3.js', 'faros-app/public/js/statements-v3.js', 'faros-app/public/js/v3-shell.js']
check('auth_routes_controller_adapters_fixtures_accepted_page_sources_unchanged', all(after.get(p) == h for p, h in before.items() if p.startswith(('faros-app/routes/', 'faros-app/app/', 'faros-app/resources/data/', 'faros-app/resources/fixtures/')) or p in protected_pages))
for name in ['01-dashboard-preserved-1672x941.png', '02-statements-preserved-1672x941.png']:
    check('approved_png_equal_' + name, hashlib.sha256((OUT / 'before' / name).read_bytes()).digest() == hashlib.sha256((OUT / 'after' / name).read_bytes()).digest())
top = ET.parse(OUT / 'phpunit.xml').getroot().find('testsuite')
check('phpunit_57_tests_612_assertions_no_failure', top.get('tests') == '57' and top.get('assertions') == '612' and top.get('failures') == '0' and top.get('errors') == '0', dict(top.attrib))
browser = json.loads((OUT / 'after/browser-results.json').read_text(encoding='utf8'))
check('browser_62_pass_0_fail_14_screens', browser['summary'] == {'PASS': 62, 'FAIL': 0} and len(browser['screenshots']) == 14 and browser['failure'] is None)
check('qa_own_identity_and_processes_cleaned', browser['synthetic_qa_cleaned'] and browser['processes_stopped'])
check('all_final_screens_no_horizontal_body_overflow', all(not s['overflow'] for s in browser['screenshots']))
check('primary_png_1672x941', struct.unpack('>II', (OUT / 'after/03-bank-1672x941.png').read_bytes()[16:24]) == (1672, 941))

# Generate inventories before checking links pointing to them.
(OUT / 'inventory-after.json').write_text(json.dumps(after, indent=2), encoding='utf8')
(OUT / 'inventory-diff.json').write_text(json.dumps({'changed': changed, 'added': added, 'removed': removed}, indent=2), encoding='utf8')
secret_values = []
for name in ['faros-app/.env', 'faros-app/.env.testing']:
    for line in (ROOT / name).read_text(encoding='utf8').splitlines():
        if line.startswith(('APP_KEY=', 'DB_PASSWORD=')):
            value = line.split('=', 1)[1].strip().strip('"').strip("'")
            if len(value) >= 8:
                secret_values.append(value.encode())
leaks = []
for p in [ROOT / f for f in changed + added] + [p for p in OUT.rglob('*') if p.is_file()]:
    raw = p.read_bytes()
    if any(value in raw for value in secret_values):
        leaks.append(p.relative_to(ROOT).as_posix())
check('actual_private_secrets_not_in_changed_sources_or_evidence', not leaks, leaks)
missing = []
for name in ['docs/ui/UI_03_BANK.md', 'docs/ui/UI_03_VISUAL_COMPARISON.md', 'docs/ui/UI_03_V3_PLAN.md', 'docs/ui/README.md']:
    p = ROOT / name
    source = p.read_text(encoding='utf8')
    check('balanced_fences_' + p.name, source.count('```') % 2 == 0)
    for link in re.findall(r'\]\(([^)]+)\)', source):
        if '://' in link or link.startswith('#'):
            continue
        if not (p.parent / link.split('#')[0]).resolve().exists():
            missing.append(name + ': ' + link)
check('all_current_manual_relative_links_exist', not missing, missing)
result = {'checks': checks, 'summary': {s: sum(c['status'] == s for c in checks) for s in ['PASS', 'FAIL']}}
(OUT / 'delivery-validation.json').write_text(json.dumps(result, ensure_ascii=False, indent=2), encoding='utf8')
print(json.dumps(result, ensure_ascii=False))
if result['summary']['FAIL']:
    raise SystemExit(1)
