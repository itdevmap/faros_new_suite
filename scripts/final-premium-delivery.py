"""Assemble local UI evidence without logging credentials or changing application data."""
from pathlib import Path
from html import escape
from html.parser import HTMLParser
import json, re, os, hashlib, xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'docs/evidence/final-premium/2026-11-18'


def read(path):
    return json.loads(path.read_text(encoding='utf8')) if path.exists() else None


def write(name, data):
    (OUT / name).write_text(json.dumps(data, indent=2), encoding='utf8')


runs = ['dashboard-gate-final-clean', 'statements-gate-final', 'bank-gate-visual-final',
        'bank-workflow-final', 'ar-workflow-final', 'ap-workflow-final', 'wc-workflow',
        'sap-credentials', 'admin-reports-workflow', 'master-bank-workflow',
        'master-status-gate-verified', 'synthetic-final', 'bank-table-wrap-accepted']
browser = {}
for name in runs:
    d = read(OUT / name / 'browser-results.json')
    browser[name] = {'summary': d.get('summary'), 'failure': d.get('failure'),
                     'screenshots': len(d.get('screenshots', [])),
                     'processes_stopped': d.get('processes_stopped'),
                     'accepted': not d.get('failure') and not d.get('summary', {}).get('FAIL', 0)} if d else {'status': 'PENDING'}
actual = read(OUT / 'real-browser-accepted/results.json')
write('accepted-browser-runs.json', browser)

latest = {}
invocations = []
for name in ['regression', 'delta-final', 'impact']:
    p = OUT / (name + '-junit.xml')
    if not p.exists() or not p.stat().st_size:
        invocations.append({'name': name, 'status': 'PENDING'})
        continue
    r = ET.parse(p).getroot()
    local = []
    for case in r.iter('testcase'):
        status = 'FAILED' if any(x.tag in ('failure', 'error') for x in case) else 'SKIPPED' if any(x.tag == 'skipped' for x in case) else 'PASS'
        item = {'class': case.get('class', case.get('classname')), 'name': case.get('name'),
                'status': status, 'assertions': int(case.get('assertions', 0)), 'run': name}
        latest[(item['class'], item['name'])] = item
        local.append(item)
    invocations.append({'name': name, 'cases': len(local), 'counts': {s: sum(x['status'] == s for x in local) for s in ['PASS', 'FAILED', 'SKIPPED']}})
write('latest-test-results.json', list(latest.values()))

proof = read(OUT / 'canonical-code-proof.json')
all_routes = read(OUT / 'routes.json')
routes = {x['name']: x for x in all_routes if x.get('name')}
family = {
    'context': ('GlobalSourceContext', 'Allowed source/company + version/revision + CSRF', 'GlobalSourceTest; synthetic-final; actual224'),
    'bank': ('ReconciliationWorkflow / BankReconciliation', 'bank.match.* + company/source/policy/capacity', 'BankPhase06/Transfer/HTTP; bank-workflow-final'),
    'documents': ('ReconciliationWorkflow / DocumentSettlement', 'ar/ap action rights + company/source/policy', 'AR/AP Phase07/08; ar/ap-workflow-final'),
    'capital': ('CashWorkflowService / CashReportService', 'working_capital per-kind action + company/policy', 'WorkingCapital Phase09; wc-workflow'),
    'holding': ('HoldingReconciliation / ReconciliationWorkflow', 'AP/holding + company/source/policy', 'Holding Phase08; AP workflow'),
    'intake': ('StatementIntake / SapBankGl', 'bank.statement.view/upload or admin.companies; sap.connection.manage for mapped GL', 'Intake/SapBankGl/BankAccountStatus/FinalPremiumInbox; statements/master gates'),
    'parsing': ('StatementParsing / PdfPreview', 'bank.statement.view/upload + immutable clean source', 'Parsing tests; statements gate'),
    'statement': ('StatementWorkflow / StatementParsing', 'bank.statement action + company/policy/source/version', 'Parsing/workflow tests'),
    'gmail': ('GmailOAuth / GmailFetch', 'admin.email or company upload; readonly OAuth state/session', 'Gmail backend tests; live consent NOT TESTED'),
    'sap': ('SapRegistry / SapSync', 'sap.connection.manage or sap.sync.execute + company/version', 'SAP backend tests; sap-credentials; live sync NOT TESTED'),
    'control': ('SecurityAdministration / ApprovalPolicy / AuditTrailService', 'admin.users/roles/companies/access/audit or policy rights', 'RBAC/ApprovalPolicy tests; admin-reports-workflow'),
    'reports': ('ReportCenter / ReportRegistry / ReportExport', 'reports.{kind} action + underlying module/company rights', 'ReportCenter/Export tests; admin-reports-workflow'),
    'management': ('ManagementReports', 'reports.view/export + underlying company rights', 'ManagementReportsPhase10Test; reporting browser'),
    'workspace': ('Canonical page provider + authorized controller', 'Module/company/source GET guards', 'Foundation/source browser; per-module native workflows'),
    'dashboard': ('DashboardPage / OperationalDashboard', 'Authorized scoped data; readonly fixture', 'Dashboard gate; source browser'),
    'logout': ('AuthenticatedSessionController', 'Authenticated CSRF session', 'Authentication tests; normal audit logout'),
}


class Controls(HTMLParser):
    def __init__(self, file):
        super().__init__(convert_charrefs=True)
        self.file, self.forms, self.active, self.items = file, [], [], []

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == 'form':
            self.forms.append(attrs)
        if tag not in ('a', 'button', 'x-ui.button'):
            return
        action = attrs.get('href') if tag == 'a' else self.forms[-1].get('action', '') if self.forms else ''
        names = re.findall(r"route\(['\"]([^'\"]+)['\"]", action or '')
        f = family.get(names[0].split('.')[0], None) if names else None
        item = {'file': self.file, 'line': self.getpos()[0], 'element': tag, 'label_template': '',
                'target_template': action, 'route_names': names,
                'route_mapping': [routes[n] for n in names if n in routes],
                'client_markers': [k for k in attrs if k.startswith('data-')],
                'service': f[0] if f else 'Local client control / fragment; see JS mount and functional mapping',
                'permission': f[1] if f else 'No client-side authority; backend rechecks mutation rights',
                'test_family': f[2] if f else 'Per-module browser workflow / shared-shell tests; not individually inferred PASS',
                'expected': 'Real guarded route or implemented local disclosure/selection/navigation; unavailable controls must remain explicit',
                'execution_status': 'FAMILY_EVIDENCE_ONLY_NOT_INDIVIDUAL_PASS'}
        self.items.append(item)
        self.active.append((tag, item))

    def handle_data(self, data):
        for _, item in self.active:
            item['label_template'] += data

    def handle_endtag(self, tag):
        if tag == 'form' and self.forms:
            self.forms.pop()
        if self.active and self.active[-1][0] == tag:
            self.active.pop()


controls = []
for view in proof['graph'].values():
    p = Controls(view['file'])
    p.feed((ROOT / view['file']).read_text(encoding='utf8'))
    for item in p.items:
        item['label_template'] = re.sub(r'\s+', ' ', item['label_template']).strip()[:320]
        controls.append(item)
write('runtime-controls.json', {'scope': 'Controls declared in42 reachable canonical dependencies; dynamic conditions/permissions are not flattened. Static inventory plus family evidence, not individual runtime success.', 'controls': controls})

counts = {s: sum(x['status'] == s for x in latest.values()) for s in ['PASS', 'FAILED', 'SKIPPED']}
summary = {'acceptance': 'PARTIAL', 'canonical_ui_available_sources': 'PASS' if actual and not actual['failure'] and not actual['summary']['FAILED'] else 'PENDING',
           'actual': {'checks': actual['summary'], 'pages_tabs': len(actual['records']), 'context_restored': actual['initial_context_restored'], 'failure': actual['failure']} if actual else None,
           'synthetic_final': browser['synthetic-final'], 'accepted_browser_workflows': browser,
           'phpunit_invocations': invocations, 'latest_unique_tests': len(latest), 'latest_unique_counts': counts,
           'latest_assertions': sum(x['assertions'] for x in latest.values()),
           'route_count': len(all_routes), 'canonical_roots': len(proof['roots']), 'reachable_views': len(proof['graph']),
           'reachable_legacy_roots': proof['interactive_legacy_roots_reachable'], 'declared_controls': len(controls),
           'actual_financial_mutations': False, 'new_migrations': 0,
           'final_bank_css_capture_provenance': 'Full224actual/296synthetic captures precede scoped bank-table wrapping correction. Final bank pixels are covered by separate focused synthetic gate; actual refresh remains outstanding.',
           'blockers': ['Actual134MB encrypted snapshot analysis exceeds128MB web budget; safe error, not financial analysis PASS',
                        'Incremental sync unavailable pending verified historical change contract',
                        'Pre-import Gmail attachment picker absent; live consent/scanner/OCR not proven',
                        'Separate editable AR/AP local monetary allocation proposal engine not added',
                        'SAP Production/Staging/unavailable companies NOT TESTED; no full pixel identity claim']}
write('verification-summary.json', summary)

# The gallery reads only local artifacts. It never contacts FAROS or a provider.
def relative(p):
    return os.path.relpath(p, OUT).replace('\\', '/')


modules = [('UI-01', 'dashboard', 'Dashboard', '01-dashboard-premium.png'),
           ('UI-02', 'statements', 'Rekening Koran', '03-bank-statement-ocr-premium.png'),
           ('UI-03', 'bank', 'Rekonsiliasi Bank', '02-bank-reconciliation-premium.png'),
           ('UI-04', 'ar', 'Rekonsiliasi AR', '04-ar-reconciliation-premium.png'),
           ('UI-05', 'ap', 'Rekonsiliasi AP', '05-ap-reconciliation-premium.png'),
           ('UI-06', 'working-capital', 'Working Capital', '06-working-capital-premium.png'),
           ('UI-07', 'sap', 'SAP', '07-sap-sync-premium.png'),
           ('UI-08', 'administration', 'Otorisasi', '08-authorization-premium.png'),
           ('UI-09', 'reports', 'Laporan', None), ('UI-10', 'bank-master', 'Master Rekening Bank', None)]
sections = []


def tile(title, path, note=''):
    if not path or not path.exists():
        return '<figure><figcaption>'+escape(title)+'</figcaption><p>'+escape(note or 'Tidak ada capture/reference khusus')+'</p></figure>'
    href = escape(relative(path), quote=True)
    return '<figure><figcaption>'+escape(title)+'</figcaption><a href="'+href+'"><img loading="lazy" src="'+href+'" alt="'+escape(title, quote=True)+'"></a><small>'+escape(note)+'</small></figure>'


records = actual['records'] if actual else []
for ident, module, title, ref in modules:
    chosen_module, chosen_tab = ('statements', 1) if module == 'bank-master' else (module, 0)
    before = OUT / ('before-browser/fixture-'+module+'-1672.png')
    note = 'Task baseline before implementation'
    if module == 'bank-master':
        before = ROOT / 'docs/evidence/ui-reverification/2026-11-18/interaction-browser/bank-master-preview.png'
        note = 'Archived previous audit; no fresh paired before capture, viewport differs'
    tiles = [tile('Approved reference', ROOT/'docs/ui-reference'/ref if ref else None, 'No dedicated module reference in supplied set' if not ref else 'Original approved PNG'), tile('Before', before, note)]
    for r in records:
        if r['module'] == chosen_module and r['tab_index'] == chosen_tab:
            note = 'Actual authenticated browser; private contents masked'
            if module == 'bank':
                note += '; captured before final bank-only table wrapping correction, see final focused QA below'
            tiles.append(tile('After: '+r['source']['label'], OUT/'real-browser-accepted'/r['screenshot'], note))
    if module == 'bank':
        tiles.append(tile('Final bank wrapping: guarded synthetic Fixture', OUT/'bank-table-wrap-accepted/fixture-bank-1672.png', 'Final scoped CSS, real existing canonical page, synthetic source only'))
        tiles.append(tile('Final bank long-content stress', OUT/'bank-table-wrap-accepted/bank-1672.png', 'DOM typography stress only, not financial data/UAT'))
    sections.append('<section><h2>'+ident+' '+escape(title)+'</h2><div class="compare">'+''.join(tiles)+'</div></section>')
rows = []
for r in records:
    href = 'real-browser-accepted/'+r['screenshot']
    rows.append('<tr data-module="'+escape(r['module'])+'"><td>'+escape(r['source']['label'])+'</td><td>'+escape(r['module'])+'</td><td>'+str(r['tab_index'])+'</td><td><a href="'+escape(href)+'">Screenshot</a></td><td>'+escape(r['path'])+'</td></tr>')
states = [tile(p.stem, p, 'Synthetic state test') for p in sorted((OUT/'synthetic-final').glob('*.png')) if any(w in p.stem for w in ['loading','error','retry','restricted','404'])]
style = 'body{font:15px system-ui;margin:24px;background:#effbf5;color:#123b30}h1,h2{color:#006d43}a{color:#006c49}section{margin:36px 0}.compare{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}figure{margin:0;padding:10px;border:1px solid #a3d6bd;border-radius:10px;background:white}img{width:100%;height:auto}figcaption{font-weight:bold}small{display:block}table{width:100%;border-collapse:collapse;background:white}td,th{padding:8px;text-align:left;border-bottom:1px solid #c7e6d5}button,select{padding:8px} @media(max-width:800px){.compare{grid-template-columns:1fr}}'
html = '<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>FAROS Final Premium evidence</title><style>'+style+'</style><h1>FAROS Final Premium: comparison evidence</h1><p><strong>Acceptance PARTIAL.</strong> Available-source canonical UI PASS; missing functionality and actual financial/runtime blockers remain. Offline evidence gallery, not an application preview.</p><p><a href="verification-summary.json">Summary</a> | <a href="canonical-code-proof.json">Canonical code graph</a> | <a href="routes.json">Routes</a> | <a href="runtime-controls.json">Controls/action mapping</a> | <a href="../../../UI_FUNCTIONAL_TEST_REPORT.md">Functional report</a></p><p>Click an image for original resolution. Amounts and row counts may differ; private actual content is masked. No pixel similarity score is fabricated.</p>'+''.join(sections)+'<section><h2>Loading/error/retry/restricted states</h2><div class="compare">'+''.join(states)+'</div></section><section><h2>All actual source / module / tab captures</h2><label>Module <select id="filter"><option value="">Semua</option>'+''.join('<option>'+escape(x)+'</option>' for x in sorted({r['module'] for r in records}))+'</select></label><table><thead><tr><th>Source</th><th>Module</th><th>Tab index</th><th>Evidence</th><th>GET route</th></tr></thead><tbody>'+''.join(rows)+'</tbody></table></section><script>document.querySelector("#filter").onchange=e=>document.querySelectorAll("tr[data-module]").forEach(r=>r.hidden=!!e.target.value&&r.dataset.module!==e.target.value)</script></html>'
(OUT/'index.html').write_text(html, encoding='utf8')
pngs = [{'file': relative(p), 'sha256': hashlib.sha256(p.read_bytes()).hexdigest(), 'bytes': p.stat().st_size} for p in OUT.rglob('*.png')]
write('screenshot-manifest.json', pngs)
print(json.dumps({'acceptance': summary['acceptance'], 'actual': summary['actual'], 'latest_unique_counts': counts, 'screenshots_all_attempts': len(pngs), 'declared_controls': len(controls)}))
