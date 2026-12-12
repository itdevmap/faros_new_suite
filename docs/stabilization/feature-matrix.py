"""Compare the existing FAROS audit registry to the recorded QA evidence."""
from collections import Counter
import csv
import json
from pathlib import Path
import re

out = Path(__file__).resolve().parent
root = out.parents[1]
baseline = (root / 'FAROS_NEW_SUITE_FUNCTIONAL_AUDIT.md').read_text(encoding='utf-8-sig').split('## 21.', 1)[1].split('## 22.', 1)[0]
tests = {}
for run in ('regression', 'scanner', 'focused', 'compatibility', 'retest', 'ui', 'snapshot', 'verified'):
    source = out / f'{run}-cases.csv'
    if source.exists():
        for row in csv.DictReader(source.open(encoding='utf-8')):
            case = row['case'].split(' with data set', 1)[0]
            tests[case] = row['status']
            tests[row['class'].split('\\')[-1] + '::' + case] = row['status']

def evidence(name):
    path = out / name
    return json.loads(path.read_text(encoding='utf-8-sig')) if path.exists() else {}

browser = {check['label']: check['pass'] for name in ('browser-regression.json', 'browser-scope.json', 'browser-documents.json')
           for check in evidence(name).get('checks', [])}
workers = evidence('worker-results.json')
scanner = evidence('worker-real-scanner.json')
updates = {}

def confirm(ids, names, note, status='WORKING'):
    if all(tests.get(name) == 'pass' for name in names):
        updates.update({key: (status, note) for key in ids.split()})

confirm('D-05 D-06', ['test_financial_dashboard_defaults_to_source_date_preserves_drillthrough_and_closing_guard',
                     'test_native_balances_due_aging_and_progress_equal_existing_ar_ap_without_approved_reviews'],
        'DashboardDocumentPortfolioTest. Cutoff kosong bukti tetap unknown dan analisis bersumber tampil.')
confirm('DB-19 DB-27', ['test_overlong_source_period_cannot_expand_missing_year_search',
                       'test_combined_db_cr_partial_dates_and_source_metadata_are_mapped_exactly',
                       'test_partial_leap_day_is_resolved_from_a_cross_year_period', 'test_reversed_period_is_a_business_error'],
        'CsvAutoMappingTest. Periode ekstrem/terbalik, lintas tahun, tahun kabisat dan saldo sintetis teruji.')
confirm('DB-17', ['test_actual_windows_scanned_pdf_ocr_preserves_pages_geometry_and_unknown_confidence'],
        'ParserPhase05Test membuktikan Windows OCR pada fixture scan. Kualitas penerbit pada scan fisik masih perlu sampel.', 'PARTIAL')
confirm('M-04 M-13', ['test_master_bank_and_card_filters_keep_status_pagination_and_company_scope'],
        'MasterDataCreditCardTest. Nama/kode atau empat digit, status, filter bank, paging dan isolasi perusahaan.')
confirm('M-09', ['test_catalog_uses_real_service_layer_fields_paginates_and_returns_only_bank_master_fields',
                'test_selected_sap_gl_works_with_actual_acctcurrency_in_bank_reconciliation'],
        'SapBankGlTest. GL terverifikasi melalui mock yang memeriksa source, mata uang, pagination, dan view Master Rekening Bank.')
confirm('M-14', ['test_card_mapping_is_optional_and_checks_gl_currency_when_added'],
        'SapBankGlTest. Tanpa pemetaan, GL valid, mata uang salah dan versi usang teruji dengan mock. SAP live menunggu sandbox.', 'PARTIAL')
confirm('B-08', ['test_payment_and_journal_are_one_economic_candidate_and_day_seven_is_eligible',
                 'test_missing_snapshot_cannot_generate_candidates', 'test_publication_queues_matching_without_opening_the_workbench'],
        'BankCandidateGraphV2Test dan BankWorkbenchAutomationTest. Kandidat, bukti invalid dan publikasi dengan timestamp seri teruji.')
for module, feature in [('Ar', 'A-03'), ('Ap', 'AP-03')]:
    confirm(feature, [f'{module}PortfolioWorkspaceTest::test_snapshot_native_balance_due_and_aging_are_available_without_inventing_historical_open'],
            'Tes portofolio dengan clock ekstraksi WIB dan tes batas bucket. Balance strict yang tidak terbukti tetap null.')
confirm('A-11', ['test_default_currency_prefers_confirmed_local_currency_and_uses_its_control_accounts'],
        'ArPhase07Test pada QA dengan snapshot lintas mata uang dan verifikasi akun kontrol.')
confirm('WC-06 WC-07', ['test_unmapped_account_shows_scoped_empty_state_on_both_invoice_tabs',
                       'test_invoice_catalog_is_native_open_source_scoped_and_reads_no_sap',
                       'test_smaller_draft_does_not_release_approved_invoice_commitment_to_another_account'],
        'WeeklyWorkspaceTest. Katalog, role, rekening tanpa mapping, kapasitas dan baseline approved.')
if all(browser.get(f'Rencana {module} memberi petunjuk untuk rekening tanpa SAP') for module in ('AR', 'AP')):
    confirm('WC-14', ['test_unmapped_account_shows_scoped_empty_state_on_both_invoice_tabs'],
            'browser-scope.json dan WeeklyWorkspaceTest. Kedua tab HTTP 200 dengan petunjuk, link diizinkan, dan scope dijaga.')
if workers.get('create_denied') and workers.get('audit_valid'):
    updates['AU-13'] = ('PARTIAL', 'worker-results.json. Runtime QA hanya CRUD, DDL ditolak dan audit valid. Grant instalasi lama menunggu cutover definer.')
if workers.get('scheduled_email_status') == 'completed':
    updates['BG-04'] = ('WORKING', 'worker-results.json. Scheduler mengantrekan fetch dan worker database menyelesaikan Gmail mock.')
if workers.get('sap_mock', {}).get('status') == 'completed':
    updates['BG-05'] = ('WORKING', 'worker-results.json. Worker SAP menerbitkan snapshot dari respons mock.')
if tests.get('test_real_clamav_clean_pdf_xlsx_csv') == 'pass' and tests.get('test_real_clamav_process_timeout_is_fail_closed') == 'pass':
    updates['DB-13'] = ('WORKING', 'scanner-summary.json. Full signature, clean PDF/CSV/XLSX dan timeout fail-closed. Tes EICAR bergantung antivirus host.')
elif scanner.get('scanner', {}).get('ready'):
    updates['DB-13'] = ('PARTIAL', 'worker-real-scanner.json. Signature terdeteksi. Hasil clean dan batas waktu perlu dilihat pada bukti scan.')
if browser.get('Detail kartu menampilkan baris hasil parsing worker'):
    updates['C-17'] = ('WORKING', 'browser-documents.json. Upload kartu lewat Chrome, ClamAV dan worker database, hingga detail hasil parsing.')
elif scanner.get('documents', {}).get('card') in ('draft', 'validated', 'needs_review', 'approved'):
    updates['C-17'] = ('PARTIAL', 'worker-real-scanner.json. Intake dan worker sungguhan melalui service. Aksi upload browser sampai detail belum dibuktikan.')
updates['R-06'] = ('BROKEN', 'FA-02 dari baseline. Ekspor PDF ditangguhkan dan tidak diuji ulang sesuai ruang lingkup terbaru.')

statuses = Counter()
rows = []
for line in baseline.splitlines():
    if not re.match(r'^\| [A-Z]+-\d{2} \|', line):
        continue
    feature, label, ui, preview, operational, before, old_evidence, note = [part.strip() for part in line.strip('|').split('|', 7)]
    after, verification = updates.get(feature, (before, note))
    statuses[after] += 1
    rows.append({'id': feature, 'feature': label, 'ui': ui, 'before': before, 'after': after,
                 'verification': verification, 'baseline_evidence': old_evidence})
if len(rows) != 191 or len({row['id'] for row in rows}) != 191:
    raise SystemExit('The audit inventory must retain the original 191 unique IDs.')
with (out / 'feature-matrix.csv').open('w', encoding='utf-8-sig', newline='') as stream:
    writer = csv.DictWriter(stream, fieldnames=rows[0].keys())
    writer.writeheader()
    writer.writerows(rows)
summary = {'features': len(rows), 'counts': dict(statuses), 'working_rate': round(statuses['WORKING'] * 100 / 191, 2),
           'coverage': round((statuses['WORKING'] + statuses['BROKEN'] + statuses['SIMULATION ONLY']) * 100 / 188, 2),
           'changed': {row['id']: row['after'] for row in rows if row['before'] != row['after']}}
(out / 'feature-summary.json').write_text(json.dumps(summary, indent=2) + '\n', encoding='utf-8')
print(json.dumps(summary))
