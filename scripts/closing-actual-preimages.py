"""Recover preimages by reversing only this task's known hunks; verify prior seals."""
import hashlib, json, pathlib, subprocess

ROOT = pathlib.Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/closing/2026-12-17/actual-validation'
if (OUT / 'preimage-provenance.json').exists():
    raise SystemExit('Preimages already captured; preserve the existing verified baseline.')
prior = {}
for rel in ['delivery-manifest.json', 'provisional/delivery-manifest.json', 'readiness/delivery-manifest.json']:
    d = json.loads((OUT.parent / rel).read_text(encoding='utf8'))
    for item in d.get('files', []):
        if 'path' in item and 'sha256' in item:
            prior[item['path']] = item['sha256']

paths = ['faros-app/app/Services/Closing/ClosingSource.php', 'faros-app/app/Services/Closing/ClosingReport.php',
         'faros-app/app/Services/Closing/ClosingDisplay.php', 'faros-app/tests/Unit/ClosingEngineTest.php',
         'faros-app/tests/Feature/ClosingReportTest.php', 'scripts/closing-browser.py', 'faros-app/app/Services/Sap/SapPolicy.php']
records = []
for rel in paths:
    current = (ROOT / rel).read_bytes()
    s = current.decode('utf8').replace('\r\n', '\n')
    if rel.endswith('SapPolicy.php'):
        original = subprocess.check_output(['git', 'show', 'HEAD:' + rel], cwd=ROOT)
    else:
        if rel.endswith('ClosingSource.php'):
            s = s.replace("            $internalCashTransfer = app(ClosingCashTransfers::class)->internal($journal, $member['profile']['cash_flow']['cash_accounts'] ?? []);\n", '')
            s = s.replace(", 'internal_cash_transfer' => $internalCashTransfer", '')
            s = s.replace("if (! is_string($p['Code'] ?? null) || $p['Code'] === '' || ! array_key_exists('Name', $p)\n                        || $p['Name'] !== null && ! is_string($p['Name']))", "if (! is_string($p['Code'] ?? null) || ! is_string($p['Name'] ?? null))")
            s = s.replace("'name' => $p['Name'] === null || trim($p['Name']) === '' ? $p['Code'] : $p['Name'], 'name_missing' => $p['Name'] === null || trim($p['Name']) === ''", "'name' => $p['Name']")
        elif rel.endswith('ClosingReport.php'):
            s = s.replace("        if (($line['internal_cash_transfer'] ?? false) === true) {\n            return [];\n        }\n", '')
        elif rel.endswith('ClosingDisplay.php'):
            s = s.replace(", 'ClosingCashTransfers'", '')
        elif rel.endswith('closing-browser.py'):
            s = s.replace("OUT=OUT/os.environ['FAROS_CLOSING_EVIDENCE_SUBDIR'] if os.environ.get('FAROS_CLOSING_EVIDENCE_SUBDIR') in ['provisional','actual-validation'] else OUT", "OUT=OUT/'provisional' if os.environ.get('FAROS_CLOSING_EVIDENCE_SUBDIR')=='provisional' else OUT")
        else:
            methods = ['test_internal_cash_transfer_is_excluded_from_activities_and_detail_but_preserves_balances',
                       'test_null_sap_coa_name_uses_its_actual_code_without_changing_mapping',
                       'test_actual_audit_preserves_source_totals_and_flags_without_claiming_official_comparison',
                       'test_actual_audit_does_not_hide_unmapped_postings_that_cancel_to_zero',
                       'test_administration_lists_and_assigns_closing_permissions_to_an_authorized_custom_role']
            for name in methods:
                marker = '\n    public function ' + name + '(): void\n'
                if marker not in s:
                    continue
                start = s.index(marker)
                end = s.find('\n    public function ', start + len(marker))
                if end == -1:
                    end = s.rfind('\n}')
                s = s[:start] + s[end:]
            s = s.replace("(in_array(getenv('FAROS_CLOSING_EVIDENCE_SUBDIR'), ['provisional', 'actual-validation'], true) ? getenv('FAROS_CLOSING_EVIDENCE_SUBDIR').'/' : '')", "(getenv('FAROS_CLOSING_EVIDENCE_SUBDIR') === 'provisional' ? 'provisional/' : '')")
            s = s.replace("'../docs/evidence/closing/2026-12-17/'.(getenv('FAROS_CLOSING_EVIDENCE_SUBDIR') === 'actual-validation' ? 'actual-validation' : 'readiness').'/synthetic-incomplete.html'", "'../docs/evidence/closing/2026-12-17/readiness/synthetic-incomplete.html'")
        candidates = [s, s.replace('\n    }\n\n}\n', '\n    }\n}\n')]
        variants = [v for candidate in candidates for v in [candidate.encode(), candidate.replace('\n', '\r\n').encode()]]
        original = next((v for v in variants if hashlib.sha256(v).hexdigest() == prior.get(rel)), variants[0])
    path = OUT / 'preimages' / rel
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_bytes(original)
    records.append({'path': rel, 'preimage': str(path.relative_to(ROOT)).replace('\\', '/'), 'sha256': hashlib.sha256(original).hexdigest(),
                    'matches_prior_manifest': hashlib.sha256(original).hexdigest() == prior.get(rel) if rel in prior else None,
                    'method': 'git HEAD, file clean at session start' if rel.endswith('SapPolicy.php') else 'reverse this task known hunks; prior manifest hash checked where available'})
(OUT / 'preimage-provenance.json').write_text(json.dumps(records, indent=2), encoding='utf8')
print(json.dumps(records, indent=2))
