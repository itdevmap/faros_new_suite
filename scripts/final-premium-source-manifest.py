"""Rebuild owned source diff/hashes, preserving existing parallel files."""
from pathlib import Path
import json, hashlib, difflib, zipfile

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT/'docs/evidence/final-premium/2026-11-18'
baseline = json.loads((OUT/'source-before.json').read_text())
archive = zipfile.ZipFile(OUT/'source-before.zip')
new = ['public/js/allocation-editor.js',
       'resources/views/workspace/pages/bank-filters.blade.php',
       'resources/views/workspace/pages/document-filters.blade.php',
       'resources/views/workspace/pages/document-payment.blade.php',
       'resources/views/workspace/pages/sap-source-picker.blade.php',
       'tests/Feature/FinalPremiumInboxTest.php', 'tests/Feature/FinalPremiumChartTest.php',
       'tests/Feature/BankAccountStatusTest.php', 'tests/Feature/SnapshotReadBudgetTest.php']
changed, diff = [], []
for file in list(baseline)+['faros-app/'+p for p in new]:
    p = ROOT/file
    old_hash = baseline.get(file)
    new_hash = hashlib.sha256(p.read_bytes()).hexdigest()
    if old_hash == new_hash:
        continue
    changed.append({'file': file, 'before_sha256': old_hash, 'after_sha256': new_hash,
                    'kind': 'modified' if old_hash else 'new'})
    old = archive.read(file).decode('utf8').splitlines(True) if old_hash else []
    diff.extend(difflib.unified_diff(old, p.read_text(encoding='utf8').splitlines(True),
                                     fromfile='before/'+file if old_hash else '/dev/null', tofile='after/'+file))
(OUT/'changed-source.json').write_text(json.dumps(changed, indent=2), encoding='utf8')
(OUT/'owned-source.diff').write_text(''.join(diff), encoding='utf8')
proof = json.loads((OUT/'canonical-code-proof.json').read_text())
for node in proof['graph'].values():
    node['sha256'] = hashlib.sha256((ROOT/node['file']).read_bytes()).hexdigest()
for file, node in proof['mapping_evidence'].items():
    node['sha256'] = hashlib.sha256((ROOT/file).read_bytes()).hexdigest()
(OUT/'canonical-code-proof.json').write_text(json.dumps(proof, indent=2), encoding='utf8')
rows = ['# Final Premium changed files - 18 November 2026', '',
        'Source-only owned changes. Preserve parallel SAP memory work and persistent UAT history.', '',
        '| File | Kind |', '|---|---|']
rows += ['| ['+x['file']+'](../../'+x['file']+') | '+x['kind']+' |' for x in changed]
rows += ['', 'Full owned hunks and before/after SHA256: [diff](../evidence/final-premium/2026-11-18/owned-source.diff), [manifest](../evidence/final-premium/2026-11-18/changed-source.json).', '',
         'New supporting audit scripts: scripts/final-premium-*.py and scripts/final_premium_transport.py. They drive the existing app/guarded Testing schema; they are not replacement application pages.', '',
         'Documentation: UI_IMPLEMENTATION_MATRIX, UI_FUNCTIONAL_TEST_REPORT, UI_VISUAL_COMPARISON_REPORT, FINAL_PREMIUM_DELIVERY/PLAN, this list, user guide, preserved-history additions to CURRENT_PHASE/DECISION_LOG/HANDOVER_LOG/UI_GLOBAL_STANDARD and architecture relationship notes. Evidence includes references/before/after/source/state captures, routes, dependency/control graphs, JUnit logs and gallery.', '',
         'No new migration or schema. Rollback only owned hunks after checking current hashes; never reset databases/roles/source history or overwrite shared files wholesale. operational-dashboard.js and DashboardPage.php match their captured baseline and are excluded.']
(ROOT/'docs/reviews/FINAL_PREMIUM_CHANGED_FILES.md').write_text('\n'.join(rows)+'\n', encoding='utf8')
print(json.dumps({'owned_source_files': len(changed), 'modified': sum(x['kind']=='modified' for x in changed), 'new': sum(x['kind']=='new' for x in changed)}))
